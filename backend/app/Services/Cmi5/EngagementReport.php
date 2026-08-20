<?php

namespace App\Services\Cmi5;

use App\Models\ContentPackageProgressEvent;
use App\Models\ContentPackageSession;
use App\Models\ContentPackageState;
use Illuminate\Support\Collection;

/**
 * What the learner actually did, block by block.
 *
 * Three sources, and each answers something the others cannot:
 *
 *  - the course OUTLINE says what there was to do, which is the only way to
 *    report a proportion or name something as skipped
 *  - the resume DOCUMENT says the final state of each block — answered,
 *    correct, retried
 *  - the progress EVENTS say when each of those happened, which is the only
 *    way to say how long anything took
 *
 * Every duration here is measured between two moments the package reported, so
 * it is a lower bound on attention and not a measurement of it. A learner who
 * reads a page for ten minutes and then closes the tab is credited up to their
 * last report and no further, and the screen says so rather than implying a
 * precision that is not there.
 */
class EngagementReport
{
    public function __construct(private QuizInteractions $interactions) {}

    public function build(ContentPackageSession $session): array
    {
        $session->loadMissing('package');
        $package = $session->package;
        $outline = is_array($package?->outline) ? $package->outline : null;

        $resume = ArticulateSuspendData::progress($this->resumeDocument($session));

        $events = ContentPackageProgressEvent::query()
            ->where('content_package_session_id', $session->id)
            ->orderBy('at')
            ->get();

        $firstSeen = $this->firstSeen($events);
        $dwell = $this->dwell($events, $session);

        /*
        | The graded questions live only in the statements.
        |
        | Rise's resume document records a quiz lesson's score, its pass mark
        | and how many were right — and nothing at all about the individual
        | questions. Reading per-question outcomes from it therefore always
        | produced nothing, which is how a passed quiz came to report zero
        | questions answered.
        */
        $answers = $this->interactions->summarise(
            $session->statements()->orderBy('received_at')->orderBy('id')->get()
        );

        $lessons = $this->lessons($outline, $resume, $firstSeen, $dwell, $answers['items'] ?? []);

        return [
            'available' => $outline !== null,
            'outline_source' => $outline['source'] ?? null,
            'authoring_tool' => $package?->authoring_tool,

            // Whether the timeline exists at all. It is built by diffing resume
            // documents, which only works for a format we can decode.
            'timeline_available' => $events->isNotEmpty(),

            'totals' => $this->totals($outline, $lessons, $answers),
            'lessons' => $lessons,
            'revisits' => $this->revisits($session),

            /*
            | The graded questions, with the time the content itself measured
            | for each. This is the one duration on the screen that is not
            | inferred: cmi5 puts the latency of the answer on the `answered`
            | statement, so it is the assessment engine's own figure.
            */
            'questions' => $answers,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function totals(?array $outline, array $lessons, array $answers): array
    {
        $tracked = 0;
        $viewed = 0;
        $notReached = 0;
        $answered = 0;
        $startedLessons = 0;

        foreach ($lessons as $lesson) {
            if ($lesson['started'] === true) {
                $startedLessons++;
            }

            foreach ($lesson['blocks'] as $block) {
                if ($block['tracked']) {
                    $tracked++;
                    $block['viewed'] ? $viewed++ : $notReached++;
                }

                if ($block['is_question'] && $block['answered']) {
                    $answered++;
                }
            }
        }

        return [
            'blocks' => $outline['blocks'] ?? null,

            /*
            | Rise records item state only for blocks that have any — a
            | knowledge check, a video, an interactive. A paragraph of text is
            | simply absent from the resume document, and absence is not a
            | report that the learner never opened it.
            |
            | So the honest numerator is over the blocks that CAN report, and
            | the count of those is given alongside it. Dividing by the course
            | total would put roughly a hundred paragraphs into "never opened"
            | for a learner who read every one.
            */
            'tracked' => $tracked,
            'viewed' => $viewed,
            'not_reached' => $notReached,

            'lessons' => count($lessons),
            'lessons_started' => $startedLessons,
            'lessons_not_started' => count($lessons) - $startedLessons,

            // Graded questions come from statements; knowledge checks from the
            // resume document. Both are questions the learner answered.
            'questions_answered' => $answered,
            'questions_correct' => $answers['correct'] ?? 0,
        ];
    }

    /**
     * @param  list<array>  $answers  graded questions, from the statements
     * @return list<array>
     */
    private function lessons(
        ?array $outline,
        ?array $resume,
        array $firstSeen,
        array $dwell,
        array $answers,
    ): array {
        $stored = is_array($resume['lessons'] ?? null) ? $resume['lessons'] : [];

        /*
        | Driven from the outline where there is one, so a lesson the learner
        | never opened still appears — as a row saying they never opened it.
        | Falling back to the resume document alone would silently drop exactly
        | the lessons a reader is looking for.
        */
        $source = $outline['lessons'] ?? array_map(
            fn ($key) => ['index' => (int) $key, 'title' => null, 'type' => null, 'blocks' => []],
            array_keys($stored),
        );

        $lessons = [];

        foreach ($source as $lesson) {
            $index = (int) ($lesson['index'] ?? 0);
            $entry = is_array($stored[(string) $index] ?? null) ? $stored[(string) $index] : null;
            $items = is_array($entry['items'] ?? null) ? $entry['items'] : [];

            $blocks = $this->blocks($lesson, $items, $index, $firstSeen, $dwell, $answers);

            $lessons[] = [
                'index' => $index,
                'title' => $lesson['title'] ?? null,
                'type' => $lesson['type'] ?? null,

                /*
                | Whether the learner opened this lesson at all. This is the
                | reliable coverage signal — Rise keeps a percentage per lesson
                | and it counts every block, including the ones it never stores
                | individually.
                */
                'started' => $entry !== null,

                'blocks_total' => $lesson['blocks'] === [] ? null : count($lesson['blocks']),
                'blocks_tracked' => count(array_filter($blocks, fn ($b) => $b['tracked'])),
                'blocks_viewed' => count(array_filter($blocks, fn ($b) => $b['viewed'])),

                'percent' => $entry['percent'] ?? null,
                'percent_viewed' => $entry['percent_viewed'] ?? null,
                'complete' => $entry['complete'] ?? null,

                // A quiz lesson keeps its own mark and how many times it was
                // sat, whether or not any of it was ever sent as a statement.
                'score' => $entry['score'] ?? null,
                'passing_score' => $entry['passing_score'] ?? null,
                'passed' => $entry['passed'] ?? null,
                'correctly_answered' => $entry['correctly_answered'] ?? null,
                'retry_attempts' => $entry['retry_attempts'] ?? null,

                'started_at' => $firstSeen["{$index}:*"] ?? null,
                'seconds' => $this->lessonSeconds($blocks),

                'blocks' => $blocks,
            ];
        }

        return $lessons;
    }

    /** @return list<array> */
    /**
     * @param  list<array>  $answers  graded questions, from the statements
     * @return list<array>
     */
    private function blocks(
        array $lesson,
        array $items,
        int $lessonIndex,
        array $firstSeen,
        array $dwell,
        array $answers,
    ): array {
        $outlineBlocks = $lesson['blocks'] ?? [];

        // Where there is no outline, fall back to whatever the learner touched.
        if ($outlineBlocks === []) {
            $outlineBlocks = array_map(
                fn ($key) => ['index' => (int) $key, 'title' => null, 'label' => null, 'is_question' => false],
                array_keys($items),
            );
        }

        $blocks = [];

        foreach ($outlineBlocks as $position => $block) {
            $index = (int) ($block['index'] ?? $position);
            $state = is_array($items[(string) $index] ?? null) ? $items[(string) $index] : null;
            $key = "{$lessonIndex}:{$index}";

            /*
            | Does the resume document say anything about this block at all?
            |
            | The distinction the first version of this screen got wrong. Rise
            | stores an entry only for blocks that carry state — a knowledge
            | check, a video, an interactive. A heading, a paragraph, an image
            | is never mentioned, and reading that silence as "never opened"
            | reported a learner who had read every word as having skipped most
            | of the course.
            */
            $tracked = $state !== null;
            $state ??= [];

            // A graded question's outcome lives in the statements, not here.
            $answer = $block['is_question'] ? $this->matchAnswer($block, $answers) : null;

            $response = $answer['response'] ?? $state['response'] ?? null;
            $correct = $answer['correct'] ?? $state['correct'] ?? null;

            $blocks[] = [
                'index' => $index,
                'title' => $block['title'] ?? $answer['title'] ?? null,
                'label' => $block['label'] ?? null,
                'is_question' => (bool) ($block['is_question'] ?? false),

                'tracked' => $tracked,
                'viewed' => ($state['viewed'] ?? false) === true,
                'complete' => ($state['complete'] ?? false) === true,

                'answered' => $answer !== null
                    || ($state['submitted'] ?? false) === true
                    || ($state['response'] ?? null) !== null,
                'correct' => $correct,
                'response' => $this->readable($response),
                // The statement counts answers; the resume document counts
                // retries. One is the other minus the first go.
                'retry_attempts' => $answer !== null
                    ? max(0, (int) ($answer['attempts'] ?? 1) - 1)
                    : ($state['retry_attempts'] ?? null),

                // Seconds into a video, for the blocks that have one.
                'video_position' => $state['video_position'] ?? null,

                // The content's own measured answer latency, where there is one.
                'answer_seconds' => $answer['seconds'] ?? null,

                'first_seen' => $firstSeen[$key] ?? null,
                'seconds' => $dwell[$key] ?? null,
            ];
        }

        return $blocks;
    }

    /**
     * The statement that answers this outline block, if any.
     *
     * Matched on identifier first. Rise's driver writes a response id as
     * `<activityId>#<blockId>`, so the block's own id appears inside the
     * statement's rather than equalling it, and a straight comparison finds
     * nothing.
     *
     * Position is the fallback and is deliberately second: a Rise quiz can be
     * set to draw a subset of its questions, and in that case the nth statement
     * is not the nth question in the outline.
     *
     * @param  list<array>  $answers
     */
    private function matchAnswer(array $block, array $answers): ?array
    {
        // The question's identity, not the wrapper block's — see the same note
        // in AttemptOverview::match(). A knowledge-check block has one id and
        // no title; the question inside has its own, and that is what the
        // statement carries.
        $question = is_array($block['question'] ?? null) ? $block['question'] : [];

        $id = $question['id'] ?? $block['id'] ?? null;

        if (is_string($id) && $id !== '') {
            foreach ($answers as $answer) {
                if (is_string($answer['id'] ?? null) && str_contains($answer['id'], $id)) {
                    return $answer;
                }
            }
        }

        /*
        | Title next, and then nothing.
        |
        | There used to be a positional fallback here — take the nth graded
        | answer for the nth block — and it was wrong in a way that produced
        | confident nonsense: a knowledge check five blocks into a chapter was
        | handed the fifth answer from the final quiz and reported as answered,
        | correct, with someone else's response.
        |
        | A question shown as unanswered when it was answered is a visible fault
        | that gets reported. A question shown with another question's answer is
        | a wrong training record that nobody notices.
        */
        $title = $question['title'] ?? $block['title'] ?? null;

        if (is_string($title) && trim($title) !== '') {
            $wanted = strtolower(trim(preg_replace('/\s+/u', ' ', strip_tags($title)) ?? ''));

            foreach ($answers as $answer) {
                $candidate = $answer['title'] ?? null;

                if (! is_string($candidate) || trim($candidate) === '') {
                    continue;
                }

                if (strtolower(trim(preg_replace('/\s+/u', ' ', strip_tags($candidate)) ?? '')) === $wanted) {
                    return $answer;
                }
            }
        }

        return null;
    }

    /**
     * When each block was first reached.
     *
     * @param  Collection<int, ContentPackageProgressEvent>  $events
     * @return array<string, mixed>
     */
    private function firstSeen(Collection $events): array
    {
        $seen = [];

        foreach ($events as $event) {
            $key = $event->block_index === null
                ? "{$event->lesson_index}:*"
                : "{$event->lesson_index}:{$event->block_index}";

            $seen[$key] ??= $event->at;
        }

        return $seen;
    }

    /**
     * How long each block held the learner.
     *
     * Measured as the gap between this block first being reported and the next
     * thing being reported — which is the best the format allows and is not the
     * same as attention. A learner who leaves the tab open on one page and goes
     * to lunch will show an hour on it.
     *
     * The final block gets the gap to the attempt's last sign of life, so a
     * course someone is still sitting does not show its last page as instant.
     *
     * @param  Collection<int, ContentPackageProgressEvent>  $events
     * @return array<string, int>
     */
    private function dwell(Collection $events, ContentPackageSession $session): array
    {
        $blockEvents = $events
            ->filter(fn (ContentPackageProgressEvent $e) => $e->block_index !== null)
            ->values();

        $dwell = [];
        $count = $blockEvents->count();

        foreach ($blockEvents as $position => $event) {
            $key = "{$event->lesson_index}:{$event->block_index}";

            $next = $position + 1 < $count
                ? $blockEvents[$position + 1]->at
                : ($session->terminated_at ?? $session->last_activity_at);

            if ($next === null) {
                continue;
            }

            $seconds = max(0, $next->getTimestamp() - $event->at->getTimestamp());

            // Several transitions can land in one write — a block viewed and
            // answered together. Summing keeps the total honest instead of
            // letting the last one win.
            $dwell[$key] = ($dwell[$key] ?? 0) + $seconds;
        }

        return $dwell;
    }

    /** @param list<array> $blocks */
    private function lessonSeconds(array $blocks): ?int
    {
        $seconds = array_filter(array_column($blocks, 'seconds'), fn ($s) => $s !== null);

        return $seconds === [] ? null : (int) array_sum($seconds);
    }

    /**
     * How many times this learner has come back to this version.
     *
     * Sessions are launches; registrations are attempts. cmi5 keeps one
     * registration for as long as a learner is still working through the same
     * attempt, so three sessions against one registration is somebody
     * returning to finish, and three registrations is somebody sitting the
     * course three times.
     */
    private function revisits(ContentPackageSession $session): array
    {
        $siblings = ContentPackageSession::query()
            ->where('content_package_id', $session->content_package_id)
            ->where('user_id', $session->user_id)
            ->orderBy('launched_at')
            ->get(['id', 'registration', 'launched_at', 'satisfied']);

        return [
            'sessions' => $siblings->count(),
            'attempts' => $siblings->pluck('registration')->unique()->count(),
            'first_launched_at' => $siblings->first()?->launched_at,
            'last_launched_at' => $siblings->last()?->launched_at,
            'this_session_number' => $siblings->search(fn ($s) => $s->id === $session->id) + 1,
        ];
    }

    private function resumeDocument(ContentPackageSession $session): ?string
    {
        return ContentPackageState::query()
            ->where('content_package_id', $session->content_package_id)
            ->where('user_id', $session->user_id)
            ->where('registration', $session->registration)
            ->where('state_id', 'generic_data')
            ->value('document');
    }

    /** A stored response as something a person can read. */
    private function readable(mixed $response): ?string
    {
        if ($response === null) {
            return null;
        }

        if (is_array($response)) {
            return implode(', ', array_map(fn ($v) => is_scalar($v) ? (string) $v : '?', $response));
        }

        return is_scalar($response) ? (string) $response : null;
    }
}
