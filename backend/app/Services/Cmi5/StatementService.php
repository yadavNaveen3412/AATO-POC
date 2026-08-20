<?php

namespace App\Services\Cmi5;

use App\Models\ContentPackageSession;
use App\Models\ContentPackageStatement;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Receives xAPI statements and projects them onto the attempt record.
 *
 * The journal is the evidence; content_package_sessions is a projection of it.
 * That separation is the point — every completion, score and pass/fail on a
 * session row can be re-derived from the raw statements that produced it, so
 * an auditor asking "why does this say passed" has an answer that does not
 * depend on trusting our code. It is also what makes `cmi5:reproject` possible:
 * a projection bug is repaired by replaying the journal, not by asking learners
 * to sit the course again.
 *
 * Nothing here ever edits or deletes a stored statement.
 */
class StatementService
{
    public function __construct(private QuizInteractions $interactions) {}

    /**
     * Store one statement and update the attempt it belongs to.
     *
     * Idempotent: the statement's own id is the primary key, so a retried
     * delivery is the same row rather than a duplicate. xAPI clients do retry.
     */
    public function record(array $statement, ?ContentPackageSession $session = null): ContentPackageStatement
    {
        $statement['id'] ??= (string) Str::uuid();
        $statement['timestamp'] ??= now()->toIso8601String();
        $statement['stored'] = now()->toIso8601String();

        $session ??= $this->resolveSession($statement);

        $stored = ContentPackageStatement::firstOrCreate(
            ['id' => $statement['id']],
            [
                'content_package_session_id' => $session?->id,
                'verb_id' => (string) Arr::get($statement, 'verb.id', ''),
                'raw' => $statement,
                'received_at' => now(),
            ]
        );

        if ($session && $stored->wasRecentlyCreated) {
            $this->project($session, $statement);
        }

        return $stored;
    }

    /**
     * Rebuild an attempt from its statements.
     *
     * Everything derived is cleared and the journal is replayed in arrival
     * order. Only projected columns are touched: launched_at, the registration
     * and the launch context were written by the LMS, not derived from
     * anything, and replaying must not disturb them.
     */
    public function reproject(ContentPackageSession $session): ContentPackageSession
    {
        $session->fill([
            'initialized_at' => null,
            'terminated_at' => null,
            'completion' => 'unknown',
            'success' => 'unknown',
            'au_success' => 'unknown',
            'success_source' => 'au',
            'success_note' => null,
            'score_scaled' => null,
            'score_raw' => null,
            'score_min' => null,
            'score_max' => null,
            'score_source' => null,
            'progress_percent' => null,
            'last_activity_at' => null,
            'duration_seconds' => 0,
            'satisfied' => false,
            'satisfied_at' => null,
        ])->save();

        $session->statements()
            ->orderBy('received_at')
            ->orderBy('id')
            ->get()
            ->each(fn (ContentPackageStatement $statement) => $this->project(
                $session,
                is_array($statement->raw) ? $statement->raw : [],
                $statement->received_at?->copy(),
            ));

        return $session->refresh();
    }

    /**
     * Find the attempt a statement belongs to.
     *
     * cmi5 requires every AU statement to carry the session id we handed it in
     * LMS.LaunchData, so this is a lookup rather than a guess. A statement
     * without one is stored unattached rather than attributed to the wrong
     * attempt.
     */
    private function resolveSession(array $statement): ?ContentPackageSession
    {
        // Indexed directly rather than through Arr::get: xAPI extension keys are
        // IRIs, and every one of them contains dots (w3id.org). Arr::get would
        // read those as path separators and never find the key, which silently
        // leaves every statement unattached to any attempt.
        $extensions = $statement['context']['extensions'] ?? null;

        if (! is_array($extensions)) {
            return null;
        }

        $sessionId = $extensions[config('cmi5.iri.session_id')] ?? null;

        if (! is_string($sessionId) || $sessionId === '') {
            return null;
        }

        return ContentPackageSession::find($sessionId);
    }

    /**
     * Apply one statement's meaning to the attempt.
     *
     * $at is the moment the statement arrived. It defaults to now() for live
     * traffic and is supplied from the journal on a replay, so a reprojection
     * reconstructs the original timestamps instead of stamping every attempt
     * in the database with the time the repair ran.
     */
    private function project(ContentPackageSession $session, array $statement, ?\DateTimeInterface $at = null): void
    {
        $at ??= now();
        $verbs = config('cmi5.verbs');
        $verb = (string) Arr::get($statement, 'verb.id', '');

        // A quiz question is not the course. Its score is one question's mark
        // and its duration is one answer's latency; both belong to the question
        // and neither belongs in the session totals. Counting them is what
        // turned a three-minute session into six minutes and forty-two seconds.
        if ($this->isInteraction($statement)) {
            $session->fill(['last_activity_at' => $at])->save();

            return;
        }

        $changes = ['last_activity_at' => $at];

        match ($verb) {
            $verbs['initialized'] => $changes['initialized_at'] = $at,
            $verbs['completed'] => $changes['completion'] = 'completed',
            $verbs['passed'] => $changes['au_success'] = 'passed',
            $verbs['failed'] => $changes['au_success'] = 'failed',
            $verbs['terminated'], $verbs['abandoned'] => $changes['terminated_at'] = $at,
            default => null,
        };

        // Held separately from completion on purpose: cmi5 splits them so that
        // "finished the material but failed the assessment" is expressible.
        if (in_array($verb, [$verbs['satisfied'], $verbs['waived']], true)) {
            $changes['satisfied'] = true;
            $changes['satisfied_at'] = $at;
        }

        $reported = $this->score($statement);

        if ($reported !== []) {
            $changes = array_merge($changes, $reported, ['score_source' => 'reported']);
        }

        /*
        | A package can be told to work a mark out of its question statements
        | when the content never sends one. Strictly a fallback: a score the
        | assessment engine graded always wins, and once one has arrived this
        | never runs again for the attempt.
        |
        | Derived only at an AU-level statement, not as each answer lands. A
        | mark recomputed after every question would read as a pass the moment
        | the learner got the first one right.
        */
        if (
            ! isset($changes['score_source'])
            && $session->score_source !== 'reported'
            && $session->loadMissing('package')->package?->gradesFromQuestions()
        ) {
            $derived = $this->interactions->derivedScore($session);

            if ($derived !== null) {
                $changes = array_merge($changes, $derived, ['score_source' => 'derived']);
            }
        }

        /*
        | cmi5 has every one of completed, passed, failed and terminated carry
        | the duration since the AU initialised — each is a running total, not
        | an increment. Adding them up multiplies the session by however many
        | the content happened to send. The largest one is the session.
        */
        $duration = $this->seconds(Arr::get($statement, 'result.duration'));

        if ($duration > (int) $session->duration_seconds) {
            $changes['duration_seconds'] = $duration;
        }

        $progress = $this->progress($statement);

        if ($progress !== null) {
            $changes['progress_percent'] = $progress;
        }

        $session->fill($changes)->save();

        $this->evaluateSuccess($session);
        $this->evaluateMoveOn($session);
    }

    /** Is this statement about one quiz question rather than about the course? */
    private function isInteraction(array $statement): bool
    {
        $type = Arr::get($statement, 'object.definition.type');

        return is_string($type) && $type === config('cmi5.interaction_activity_type');
    }

    /**
     * Decide pass or fail, and record who decided.
     *
     * The content's verdict is kept in au_success and is never overwritten.
     * `success` is the training record's own finding, and where a pass mark
     * exists it is reached by comparing the reported score against it rather
     * than by believing the verb.
     *
     * That distinction is not pedantic. A Rise package published to track
     * course completion sends `passed` when the last page is viewed, sends no
     * score at all, and — with Passed/Incomplete reporting — has no way to send
     * `failed` under any circumstances. Its `passed` says the learner reached
     * the end. It says nothing about whether they can do the job.
     */
    private function evaluateSuccess(ContentPackageSession $session): void
    {
        $session->loadMissing('package');

        $required = $session->package?->effectiveMasteryScore();
        $claimed = $session->au_success;

        if ($required === null) {
            $session->fill([
                'success' => $claimed,
                'success_source' => 'au',
                'success_note' => null,
            ])->save();

            return;
        }

        $mark = round($required * 100);

        // Nothing has been claimed and nothing has been finished, so there is
        // no verdict to reach yet. Saying so beats stamping every attempt with
        // a complaint about a missing score the moment it is launched.
        if ($claimed === 'unknown' && $session->completion !== 'completed') {
            $session->fill([
                'success' => 'unknown',
                'success_source' => 'au',
                'success_note' => null,
            ])->save();

            return;
        }

        if ($session->score_scaled === null) {
            /*
            | A pass mark applies and nothing scored against it. An unevidenced
            | pass is not recorded as a pass: putting one in the training record
            | asserts something the journal cannot support, and the record is
            | the artifact that gets audited.
            */
            $session->fill([
                'success' => $claimed === 'failed' ? 'failed' : 'unknown',
                'success_source' => 'lms',
                'success_note' => $claimed === 'passed'
                    ? "The content reported a pass but sent no score, so the {$mark}% pass mark could not be applied. Not recorded as a pass."
                    : "No score was reported, so the {$mark}% pass mark could not be applied.",
            ])->save();

            return;
        }

        $scored = round($session->score_scaled * 100);
        $passed = $session->score_scaled >= $required;

        // Where the number came from belongs in the sentence. A mark this LMS
        // reconstructed from question statements is not the same evidence as
        // one the assessment engine graded and sent, and a reader must not have
        // to go looking to find out which they are being shown.
        $origin = $session->score_source === 'derived'
            ? ' (worked out from the recorded answers, not reported by the content)'
            : '';

        $note = match (true) {
            $passed && $claimed === 'failed' => "Scored {$scored}%{$origin}, at or above the {$mark}% pass mark, although the content reported a failure.",
            ! $passed && $claimed === 'passed' => "Scored {$scored}%{$origin}, below the {$mark}% pass mark. The content reported a pass; the pass mark decides.",
            default => "Scored {$scored}%{$origin} against a {$mark}% pass mark.",
        };

        $session->fill([
            'success' => $passed ? 'passed' : 'failed',
            'success_source' => 'lms',
            'success_note' => $note,
        ])->save();
    }

    /**
     * Decide whether the attempt now satisfies the package's moveOn criterion.
     *
     * The criterion comes from cmi5.xml — the author declared it at publish
     * time. We evaluate it; we do not choose it. That is what keeps the
     * completion rule auditable, and it is the specific thing SCORM gets wrong:
     * Storyline reports whichever of several SCORM completion criteria the
     * learner satisfies first, so a course can record a completion before the
     * assessment is even attempted.
     *
     * It reads `success`, not `au_success`, so a pass the pass mark rejected
     * cannot carry the learner through the criterion either.
     */
    private function evaluateMoveOn(ContentPackageSession $session): void
    {
        if ($session->satisfied) {
            return;
        }

        $session->loadMissing('package');

        $completed = $session->completion === 'completed';
        $passed = $session->success === 'passed';

        $satisfied = match ($session->package?->move_on) {
            'passed' => $passed,
            'completed' => $completed,
            'completed_and_passed' => $completed && $passed,
            'completed_or_passed' => $completed || $passed,
            'not_applicable' => $session->terminated_at !== null,
            default => false,
        };

        if ($satisfied) {
            $session->fill(['satisfied' => true, 'satisfied_at' => now()])->save();
        }
    }

    /**
     * The reported mark, in every form the statement carried it.
     *
     * xAPI makes all four score properties optional, and Articulate reports a
     * quiz as raw out of 100 with no scaled value. Reading only `scaled` loses
     * the mark entirely — which is why a session that had a score showed none.
     *
     * @return array<string, float>
     */
    private function score(array $statement): array
    {
        $score = Arr::get($statement, 'result.score');

        if (! is_array($score)) {
            return [];
        }

        $number = fn (string $key): ?float => is_numeric($score[$key] ?? null) ? (float) $score[$key] : null;

        $raw = $number('raw');
        $min = $number('min');
        $max = $number('max');
        $scaled = $number('scaled');

        if ($scaled === null && $raw !== null && $max !== null) {
            $floor = $min ?? 0.0;

            if ($max > $floor) {
                $scaled = ($raw - $floor) / ($max - $floor);
            }
        }

        // Only what was actually reported. Writing nulls would erase a score
        // recorded earlier in the session by a statement that carried one.
        return array_filter([
            'score_scaled' => $scaled === null ? null : round(max(-1.0, min(1.0, $scaled)), 3),
            'score_raw' => $raw,
            'score_min' => $min,
            'score_max' => $max,
        ], fn ($value) => $value !== null);
    }

    /** cmi5's progress extension, 0..100, when the AU sends one. */
    private function progress(array $statement): ?int
    {
        $extensions = $statement['result']['extensions'] ?? null;

        if (! is_array($extensions)) {
            return null;
        }

        $progress = $extensions[config('cmi5.iri.progress')] ?? null;

        if (! is_numeric($progress)) {
            return null;
        }

        return (int) max(0, min(100, round((float) $progress)));
    }

    /**
     * ISO 8601 duration -> whole seconds.
     *
     * Hand-rolled because DateInterval rejects the fractional seconds xAPI
     * requires ("PT1H2M3.45S"), and silently dropping those durations would
     * understate every recorded session.
     */
    private function seconds(mixed $duration): int
    {
        if (! is_string($duration) || $duration === '') {
            return 0;
        }

        $pattern = '/^P(?:(\d+(?:\.\d+)?)Y)?(?:(\d+(?:\.\d+)?)M)?(?:(\d+(?:\.\d+)?)W)?(?:(\d+(?:\.\d+)?)D)?'
            .'(?:T(?:(\d+(?:\.\d+)?)H)?(?:(\d+(?:\.\d+)?)M)?(?:(\d+(?:\.\d+)?)S)?)?$/';

        if (! preg_match($pattern, $duration, $m)) {
            return 0;
        }

        $part = fn (int $i): float => isset($m[$i]) && $m[$i] !== '' ? (float) $m[$i] : 0.0;

        $seconds = $part(1) * 31556952   // years, average Gregorian
            + $part(2) * 2629746          // months, average
            + $part(3) * 604800
            + $part(4) * 86400
            + $part(5) * 3600
            + $part(6) * 60
            + $part(7);

        return (int) round($seconds);
    }
}
