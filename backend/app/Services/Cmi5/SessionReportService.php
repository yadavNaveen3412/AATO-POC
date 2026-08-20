<?php

namespace App\Services\Cmi5;

use App\Models\ContentPackage;
use App\Models\ContentPackageAgentProfile;
use App\Models\ContentPackageSession;
use App\Models\ContentPackageState;
use App\Models\ContentPackageStatement;
use App\Models\ContentPackageTraffic;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * Builds the readable account of one attempt out of the raw journal.
 *
 * Nothing here is stored. Every number is derived on read from
 * content_package_statements and content_package_states, which is deliberate:
 * a second copy of a derived figure is a second thing that can be wrong, and
 * an attempt record that disagrees with its own evidence is worse than one
 * that is merely thin.
 */
class SessionReportService
{
    public function __construct(private QuizInteractions $interactions) {}

    public function report(ContentPackageSession $session): array
    {
        $session->loadMissing('user:id,name', 'package');

        $statements = $session->statements()
            ->orderBy('received_at')
            ->orderBy('id')
            ->get();

        $package = $session->package;

        return [
            'session' => [
                'id' => $session->id,
                'registration' => $session->registration,
                'launch_mode' => $session->launch_mode,
                'user' => $session->user?->only('id', 'name'),
                'launch_ip' => $session->launch_ip,
                'user_agent' => $session->user_agent,
            ],
            'package' => $package === null ? null : [
                'id' => $package->id,
                'version_number' => $package->version_number,
                'title' => $package->title,
                'authoring_tool' => $package->authoring_tool,
                'move_on' => $package->move_on,
                'mastery_score' => $package->mastery_score,
                'required_score' => $package->required_score,
                'effective_mastery_score' => $package->effectiveMasteryScore(),
            ],
            'timing' => $this->timing($session),
            'result' => [
                'completion' => $session->completion,
                'success' => $session->success,
                'au_success' => $session->au_success,
                'success_source' => $session->success_source,
                'success_note' => $session->success_note,
                'score_scaled' => $session->score_scaled,
                'score_raw' => $session->score_raw,
                'score_min' => $session->score_min,
                'score_max' => $session->score_max,
                'score_source' => $session->score_source,
                'satisfied' => (bool) $session->satisfied,
                'satisfied_at' => $session->satisfied_at,
            ],
            'questions' => $this->questions($statements),
            'progress' => $this->progress($session, $package),
            'timeline' => $this->timeline($statements),
            'evidence' => [
                'statement_count' => $statements->count(),
                'verbs' => $statements->countBy(fn ($s) => $this->shortVerb($s->verb_id))->all(),
            ],
        ];
    }

    /**
     * Everything the package sent during this attempt, unsummarised.
     *
     * The report above answers what the attempt amounts to. This answers the
     * separate question of what Articulate actually did — which is not the same
     * thing and cannot be recovered from the first, because a summary keeps
     * only what it knew to look for.
     *
     * Four sources, none of them derived:
     *
     *  - statements, exactly as received, including any this LMS makes no use of
     *  - state documents, raw and (where the format is Articulate's own) decoded
     *  - agent profile documents — the learner preferences cmi5 keeps per person
     *  - the HTTP trace, which alone records the calls that reached no endpoint
     *
     * The trace is the one that answers "is the package trying to do something
     * we are ignoring". Nothing else can: a call we answer with a 404 leaves no
     * statement, no state and no record of having been made.
     */
    public function raw(ContentPackageSession $session): array
    {
        $session->loadMissing('user:id,name', 'package');

        $statements = $session->statements()
            ->orderBy('received_at')
            ->orderBy('id')
            ->get();

        $states = ContentPackageState::query()
            ->where('content_package_id', $session->content_package_id)
            ->where('user_id', $session->user_id)
            ->where('registration', $session->registration)
            ->orderBy('state_id')
            ->get();

        $traffic = ContentPackageTraffic::query()
            ->where('content_package_session_id', $session->id)
            ->orderBy('received_at')
            ->get();

        $profiles = ContentPackageAgentProfile::query()
            ->where('user_id', $session->user_id)
            ->orderBy('profile_id')
            ->get();

        return [
            'session' => [
                'id' => $session->id,
                'registration' => $session->registration,
                'user' => $session->user?->only('id', 'name'),
                'package' => $session->package?->only('id', 'version_number', 'title', 'authoring_tool'),
                'launched_at' => $session->launched_at,
            ],

            'statements' => $statements->map(fn (ContentPackageStatement $statement) => [
                'id' => $statement->id,
                'verb' => $this->shortVerb($statement->verb_id),
                'verb_id' => $statement->verb_id,
                'received_at' => $statement->received_at,
                'statement' => $statement->raw,
            ])->all(),

            'states' => $states->map(fn (ContentPackageState $state) => [
                'state_id' => $state->state_id,
                'content_type' => $state->content_type,
                'bytes' => strlen((string) $state->document),
                'updated_at' => $state->updated_at,
                'document' => $state->document,

                // Articulate compresses its resume blob into a private format.
                // Both are shown: the decoded view is a convenience, the raw
                // document is what was actually sent.
                'decoded' => ArticulateSuspendData::decode($state->document),
            ])->all(),

            'agent_profiles' => $profiles->map(fn (ContentPackageAgentProfile $profile) => [
                'profile_id' => $profile->profile_id,
                'content_type' => $profile->content_type,
                'updated_at' => $profile->updated_at,
                'document' => $profile->document,
            ])->all(),

            'traffic' => $traffic->map(fn (ContentPackageTraffic $call) => [
                'id' => $call->id,
                'at' => $call->received_at,
                'method' => $call->method,
                'path' => $call->path,
                'query' => $call->query,
                'status' => $call->response_status,
                'handled' => $call->handled,
                'duration_ms' => $call->duration_ms,
                'request_headers' => $call->request_headers,
                'request_body' => $call->request_body,
                'request_bytes' => $call->request_bytes,
                'response_body' => $call->response_body,
                'response_bytes' => $call->response_bytes,
            ])->all(),

            'summary' => [
                'statements' => $statements->count(),
                'state_documents' => $states->count(),
                'agent_profiles' => $profiles->count(),
                'calls' => $traffic->count(),
                'unhandled_calls' => $traffic->where('handled', false)->count(),
                'bytes_received' => (int) $traffic->sum('request_bytes'),

                // Anything the package asked for that this LMS does not serve,
                // as a plain list. An empty one is the answer worth having.
                'unimplemented' => $traffic->where('handled', false)
                    ->map(fn (ContentPackageTraffic $call) => $call->method.' '.$call->path)
                    ->unique()->values()->all(),

                'trace_enabled' => (bool) config('cmi5.trace'),
            ],
        ];
    }

    /**
     * Question counts for a list of attempts, in one query.
     *
     * @return array<string, array{answered: int, correct: int}>
     */
    public function questionCounts(Collection $sessions): array
    {
        $ids = $sessions->pluck('id')->filter()->all();

        if ($ids === []) {
            return [];
        }

        return ContentPackageStatement::whereIn('content_package_session_id', $ids)
            ->where('verb_id', config('cmi5.verbs.answered'))
            ->orderBy('received_at')
            ->orderBy('id')
            ->get()
            ->groupBy('content_package_session_id')
            ->map(function (Collection $statements) {
                $summary = $this->questions($statements);

                return ['answered' => $summary['answered'], 'correct' => $summary['correct']];
            })
            ->all();
    }

    private function timing(ContentPackageSession $session): array
    {
        return [
            'launched_at' => $session->launched_at,
            'initialized_at' => $session->initialized_at,
            'terminated_at' => $session->terminated_at,
            'last_activity_at' => $session->last_activity_at,

            // What the content's own timer reported. Kept because it is what
            // the content said, not because it can be checked.
            'reported_seconds' => (int) $session->duration_seconds,

            // Launch to last sign of life, from timestamps this LMS wrote. It
            // bounds the reported figure without pretending to measure
            // attention either: a browser tab left open still elapses.
            'elapsed_seconds' => $session->elapsedSeconds(),

            /*
            | What to actually put in front of a person, and where it came
            | from. cmi5 carries a duration only on completed, passed, failed
            | and terminated, so an attempt the learner walked away from
            | reports none — and showing that as `0s` next to a course they are
            | a third of the way through states something untrue.
            */
            'duration' => $session->displayDuration(),
        ];
    }

    /**
     * Every quiz question the learner answered.
     *
     * @param  Collection<int, ContentPackageStatement>  $statements
     */
    private function questions(Collection $statements): array
    {
        return $this->interactions->summarise($statements);
    }

    /**
     * How far through the course the learner is, and where they stopped.
     *
     * Read out of the AU's own resume documents rather than out of statements.
     * Articulate does not send progress statements in cmi5 mode, so the resume
     * document is the only record of it — see ArticulateSuspendData.
     *
     * Lessons are matched by ORDINAL. Articulate stores progress against a
     * lesson's index in the course and never against its id, and the order of
     * <objectives> in cmi5.xml is the order of the lessons, so position is the
     * only thing the two sides share. Where a key turns out to be an id after
     * all it is honoured, because relying on an inference without checking the
     * alternative is how this went wrong the first time.
     */
    private function progress(ContentPackageSession $session, ?ContentPackage $package): array
    {
        $states = ContentPackageState::query()
            ->where('content_package_id', $session->content_package_id)
            ->where('user_id', $session->user_id)
            ->where('registration', $session->registration)
            ->get()
            ->keyBy('state_id');

        $document = $states->get('generic_data')?->document;
        $resume = ArticulateSuspendData::progress($document);

        $source = match (true) {
            ! $states->has('generic_data') => 'absent',
            $resume === null => 'unreadable',
            default => 'read',
        };

        $stored = $resume['lessons'] ?? [];
        $titles = $package?->lessonTitles() ?? [];
        $currentId = $this->bookmarkLesson($states->get('bookmark')?->document);

        $lessons = [];

        foreach (array_values($package?->lessons ?? []) as $index => $lesson) {
            $shortId = $lesson['short_id'] ?? null;

            $entry = $stored[(string) $index]
                ?? (is_string($shortId) ? ($stored[$shortId] ?? null) : null)
                ?? $stored[$lesson['id'] ?? ''] ?? null;

            $items = is_array($entry['items'] ?? null) ? $entry['items'] : [];

            $lessons[] = [
                'id' => $shortId ?? ($lesson['id'] ?? null),
                'title' => $lesson['title'] ?? null,

                // How far through the lesson, and how much of it was on screen.
                // Articulate keeps both and they are not the same number.
                'percent' => $entry['percent'] ?? null,
                'percent_viewed' => $entry['percent_viewed'] ?? null,

                // A quiz lesson carries its own mark and pass mark here, even
                // when the package never reports either as a statement.
                'score' => $entry['score'] ?? null,
                'passed' => $entry['passed'] ?? null,
                'passing_score' => $entry['passing_score'] ?? null,
                'correctly_answered' => $entry['correctly_answered'] ?? null,

                // Seconds into a video, where the lesson has one.
                'video_position' => $entry['video_position'] ?? null,

                /*
                | Blocks within the lesson. Only those the learner touched are
                | recorded, so this is a count of activity and not a
                | denominator — the total number of blocks lives in Rise's own
                | runtime data and not in anything cmi5 gives us.
                */
                'blocks_recorded' => count($items),
                'blocks_viewed' => count(array_filter($items, fn ($item) => ($item['viewed'] ?? false) === true)),

                /*
                | Four states, not two. "not started" is a claim about the
                | learner; with no resume document there is nothing to base it
                | on, and saying it anyway describes a learner who did nothing
                | when what happened is that we could not read the file.
                */
                'status' => match (true) {
                    $source !== 'read' => 'unknown',
                    $entry === null => 'not_started',
                    ($entry['complete'] ?? false) => 'complete',
                    default => 'in_progress',
                },

                'current' => $currentId !== null && $shortId === $currentId,
            ];
        }

        return [
            'percent' => $resume['percent'] ?? $session->progress_percent,
            'current' => $currentId === null ? null : [
                'id' => $currentId,
                'title' => $titles[$currentId] ?? null,
            ],
            'lessons' => $lessons,

            // Present but unreadable is worth saying out loud: it means the
            // learner has resume state and we failed to interpret it, which is
            // a different situation from having none.
            'source' => $source,
            'bytes' => strlen((string) $document),
        ];
    }

    /** Articulate bookmarks as `index.html#/lessons/<id>`. */
    private function bookmarkLesson(?string $document): ?string
    {
        if (! is_string($document) || $document === '') {
            return null;
        }

        // Stored verbatim, but a client that PUT it as a JSON string leaves the
        // quotes on, so unwrap that case before matching.
        $decoded = json_decode($document, true);
        $value = is_string($decoded) ? $decoded : $document;

        return preg_match('#/lessons/([A-Za-z0-9_-]+)#', $value, $m) ? $m[1] : null;
    }

    private function lessonPercent(mixed $entry): ?int
    {
        if (! is_array($entry)) {
            return null;
        }

        foreach (['percentComplete', 'percent', 'progress'] as $key) {
            if (is_numeric($entry[$key] ?? null)) {
                return (int) max(0, min(100, round((float) $entry[$key])));
            }
        }

        foreach (['complete', 'completed', 'isComplete'] as $key) {
            if (($entry[$key] ?? null) === true) {
                return 100;
            }
        }

        return null;
    }

    /** One row per statement, in the order they arrived. */
    private function timeline(Collection $statements): array
    {
        return $statements->map(function (ContentPackageStatement $statement) {
            $raw = is_array($statement->raw) ? $statement->raw : [];
            $verb = $this->shortVerb($statement->verb_id);

            $detail = null;

            if ($verb === 'answered') {
                $title = $this->interactions->langValue(Arr::get($raw, 'object.definition.description'));
                $success = Arr::get($raw, 'result.success');
                $mark = $success === true ? 'correct' : ($success === false ? 'incorrect' : 'ungraded');
                $detail = trim(($title ?? 'question').' — '.$mark);
            } elseif (in_array($verb, ['passed', 'failed', 'completed', 'terminated'], true)) {
                $parts = [];
                $scaled = Arr::get($raw, 'result.score.scaled');
                $rawScore = Arr::get($raw, 'result.score.raw');

                if (is_numeric($scaled)) {
                    $parts[] = round((float) $scaled * 100).'%';
                } elseif (is_numeric($rawScore)) {
                    $parts[] = 'raw '.$rawScore;
                }

                $seconds = $this->seconds(Arr::get($raw, 'result.duration'));

                if ($seconds !== null) {
                    $parts[] = 'reported '.$seconds.'s since launch';
                }

                $detail = $parts === [] ? null : implode(' · ', $parts);
            }

            return [
                'id' => $statement->id,
                'verb' => $verb,
                'at' => Arr::get($raw, 'timestamp') ?? $statement->received_at?->toIso8601String(),
                'received_at' => $statement->received_at,
                'detail' => $detail,
            ];
        })->all();
    }

    private function shortVerb(?string $verbId): string
    {
        if (! is_string($verbId) || $verbId === '') {
            return 'unknown';
        }

        return basename(parse_url($verbId, PHP_URL_PATH) ?: $verbId);
    }

    private function seconds(mixed $duration): ?int
    {
        if (! is_string($duration) || $duration === '') {
            return null;
        }

        if (! preg_match('/^PT(?:(\d+(?:\.\d+)?)H)?(?:(\d+(?:\.\d+)?)M)?(?:(\d+(?:\.\d+)?)S)?$/', $duration, $m)) {
            return null;
        }

        $part = fn (int $i): float => isset($m[$i]) && $m[$i] !== '' ? (float) $m[$i] : 0.0;

        return (int) round($part(1) * 3600 + $part(2) * 60 + $part(3));
    }
}
