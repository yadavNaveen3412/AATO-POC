<?php

namespace App\Services\Scorm;

use App\Models\ContentPackageScormEvent;
use App\Models\ContentPackageScormValue;
use App\Models\ContentPackageSession;
use App\Services\Content\AttemptVerdict;
use Illuminate\Support\Facades\DB;

/**
 * The SCORM runtime: what the content writes, and what the record makes of it.
 *
 * SCORM reports by writing into a flat data model rather than by sending
 * events, so there is no statement to store and nothing that describes itself.
 * `cmi.core.lesson_status` is a word in a box; whether it means the learner is
 * competent is entirely the LMS's problem.
 *
 * Which is why the projection here reaches the same verdict, through the same
 * AttemptVerdict, as the cmi5 side: the content's claim is kept and the pass
 * mark decides. SCORM makes that more necessary rather than less — a 1.2
 * course can report `passed` with no score at all, and many do.
 */
class ScormRuntime
{
    public function __construct(private AttemptVerdict $verdict) {}

    /** The whole data model, for GetValue and for resuming. */
    public function values(ContentPackageSession $session): array
    {
        return ContentPackageScormValue::query()
            ->where('content_package_session_id', $session->id)
            ->pluck('value', 'element')
            ->all();
    }

    public function initialize(ContentPackageSession $session): void
    {
        $this->record($session, 'initialize');

        if ($session->initialized_at === null) {
            $session->fill(['initialized_at' => now()])->save();
        }

        $session->markActive();
    }

    /**
     * Apply a batch of data model writes.
     *
     * Batched because that is how SCORM content behaves: a course sets a dozen
     * elements and then calls Commit, and sending each one over the wire
     * separately would multiply the traffic for no gain. Each is still recorded
     * individually, in order, because the order carries meaning.
     *
     * @param  array<string, string|null>  $values
     */
    public function set(ContentPackageSession $session, array $values): void
    {
        if ($values === []) {
            return;
        }

        DB::transaction(function () use ($session, $values) {
            foreach ($values as $element => $value) {
                $element = (string) $element;

                if ($element === '') {
                    continue;
                }

                $value = is_scalar($value) ? (string) $value : null;

                $this->record($session, 'set', $element, $value);

                ContentPackageScormValue::updateOrCreate(
                    [
                        'content_package_session_id' => $session->id,
                        'element' => $element,
                    ],
                    ['value' => $value],
                );
            }
        });

        $session->markActive();

        $this->project($session);
    }

    public function commit(ContentPackageSession $session): void
    {
        $this->record($session, 'commit');
        $session->markActive();
    }

    public function terminate(ContentPackageSession $session): void
    {
        $this->record($session, 'terminate');

        $session->fill(['terminated_at' => now()])->save();

        $this->project($session);
    }

    /**
     * Rebuild the attempt from the data model.
     *
     * Derived on every write rather than stored as it arrives, so the record
     * always agrees with the values behind it — and so a projection bug is
     * repaired by replaying the journal rather than by asking a learner to sit
     * the course again.
     */
    public function project(ContentPackageSession $session): void
    {
        $values = $this->values($session);
        $session->loadMissing('package');
        $is2004 = ($session->package?->scorm_version ?? '1.2') === '2004';

        $changes = ['last_activity_at' => now()];

        $completion = $this->completion($values, $is2004);

        if ($completion !== null) {
            $changes['completion'] = $completion;
        }

        $claimed = $this->claimedSuccess($values, $is2004);

        if ($claimed !== null) {
            $changes['au_success'] = $claimed;
        }

        $score = $this->score($values, $is2004);

        if ($score !== []) {
            $changes = array_merge($changes, $score, ['score_source' => 'reported']);
        }

        $progress = $values['cmi.progress_measure'] ?? null;

        if (is_numeric($progress)) {
            $changes['progress_percent'] = (int) round(((float) $progress) * 100);
        }

        /*
        | Largest, never the sum — the same rule as cmi5.
        |
        | session_time is the time in THIS attempt and total_time is the time
        | across all of them, so a course that reports both would double itself
        | if they were added. The larger is the honest figure for the record.
        */
        $seconds = max(
            $this->seconds($values[$is2004 ? 'cmi.session_time' : 'cmi.core.session_time'] ?? null),
            $this->seconds($values[$is2004 ? 'cmi.total_time' : 'cmi.core.total_time'] ?? null),
        );

        if ($seconds > (int) $session->duration_seconds) {
            $changes['duration_seconds'] = $seconds;
        }

        $session->fill($changes)->save();

        // One rule, shared with cmi5: the content claims, the pass mark decides.
        $this->verdict->apply($session);

        $this->evaluateSatisfied($session);
    }

    /**
     * SCORM has no moveOn, so satisfaction is the plain reading: the material
     * was finished and, where a standard applies, it was met.
     */
    private function evaluateSatisfied(ContentPackageSession $session): void
    {
        if ($session->satisfied) {
            return;
        }

        $completed = $session->completion === 'completed';
        $required = $session->loadMissing('package')->package?->effectiveMasteryScore();

        $satisfied = $required === null
            ? $completed
            : $completed && $session->success === 'passed';

        if ($satisfied) {
            $session->fill(['satisfied' => true, 'satisfied_at' => now()])->save();
        }
    }

    /**
     * Did they get through the material?
     *
     * 1.2 folds completion and success into one element, which is the single
     * biggest reason a SCORM record is harder to evidence than a cmi5 one: a
     * course that reports `failed` has said nothing about whether the learner
     * saw the content, and there is no other element to ask.
     */
    private function completion(array $values, bool $is2004): ?string
    {
        if ($is2004) {
            return match ($values['cmi.completion_status'] ?? null) {
                'completed' => 'completed',
                'incomplete', 'not attempted', 'unknown' => 'unknown',
                default => null,
            };
        }

        return match ($values['cmi.core.lesson_status'] ?? null) {
            'completed', 'passed' => 'completed',
            'incomplete', 'browsed', 'not attempted' => 'unknown',
            default => null,
        };
    }

    /** What the content claims about pass or fail — kept, never obeyed. */
    private function claimedSuccess(array $values, bool $is2004): ?string
    {
        $status = $is2004
            ? ($values['cmi.success_status'] ?? null)
            : ($values['cmi.core.lesson_status'] ?? null);

        return match ($status) {
            'passed' => 'passed',
            'failed' => 'failed',
            default => null,
        };
    }

    /** @return array<string, float|null> */
    private function score(array $values, bool $is2004): array
    {
        $prefix = $is2004 ? 'cmi.score' : 'cmi.core.score';

        $raw = $values["{$prefix}.raw"] ?? null;
        $min = $values["{$prefix}.min"] ?? null;
        $max = $values["{$prefix}.max"] ?? null;
        $scaled = $is2004 ? ($values['cmi.score.scaled'] ?? null) : null;

        if (! is_numeric($raw) && ! is_numeric($scaled)) {
            return [];
        }

        $score = [
            'score_raw' => is_numeric($raw) ? (float) $raw : null,
            'score_min' => is_numeric($min) ? (float) $min : null,
            'score_max' => is_numeric($max) ? (float) $max : null,
        ];

        if (is_numeric($scaled)) {
            $score['score_scaled'] = max(-1.0, min(1.0, (float) $scaled));

            return $score;
        }

        /*
        | 1.2 sends no scaled score, so it has to be worked out — and the range
        | has to come from the content rather than be assumed. A course marking
        | out of 20 that reports raw 15 has scored 75%, and treating raw as a
        | percentage would record it as a failure against any sane pass mark.
        |
        | 0..100 only where the content declared no range at all, which is what
        | the specification says to assume.
        */
        $low = is_numeric($min) ? (float) $min : 0.0;
        $high = is_numeric($max) ? (float) $max : 100.0;

        $score['score_scaled'] = $high > $low
            ? max(0.0, min(1.0, ((float) $raw - $low) / ($high - $low)))
            : null;

        return $score;
    }

    /**
     * A SCORM time as seconds.
     *
     * The two versions disagree entirely. 1.2 writes HHHH:MM:SS.SS; 2004 writes
     * an ISO 8601 duration. Both are accepted regardless of which version the
     * package declared, because content does not always do what its manifest
     * says.
     */
    private function seconds(mixed $time): int
    {
        if (! is_string($time) || trim($time) === '') {
            return 0;
        }

        $time = trim($time);

        if (preg_match('/^(\d+):(\d{1,2}):(\d{1,2}(?:\.\d+)?)$/', $time, $m)) {
            return (int) round(((int) $m[1]) * 3600 + ((int) $m[2]) * 60 + (float) $m[3]);
        }

        if (preg_match(
            '/^P(?:(\d+(?:\.\d+)?)Y)?(?:(\d+(?:\.\d+)?)M)?(?:(\d+(?:\.\d+)?)W)?(?:(\d+(?:\.\d+)?)D)?'
            .'(?:T(?:(\d+(?:\.\d+)?)H)?(?:(\d+(?:\.\d+)?)M)?(?:(\d+(?:\.\d+)?)S)?)?$/',
            $time,
            $m
        )) {
            $part = fn (int $i): float => isset($m[$i]) && $m[$i] !== '' ? (float) $m[$i] : 0.0;

            return (int) round(
                $part(1) * 31556952 + $part(2) * 2629746 + $part(3) * 604800 + $part(4) * 86400
                + $part(5) * 3600 + $part(6) * 60 + $part(7)
            );
        }

        return 0;
    }

    private function record(
        ContentPackageSession $session,
        string $action,
        ?string $element = null,
        ?string $value = null,
        ?string $error = null,
    ): void {
        ContentPackageScormEvent::create([
            'content_package_session_id' => $session->id,
            'action' => $action,
            'element' => $element,
            'value' => $value,
            'result' => $error === null ? 'true' : 'false',
            'error_code' => $error,
            'at' => now(),
        ]);
    }
}
