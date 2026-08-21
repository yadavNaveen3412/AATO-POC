<?php

namespace App\Services\Cmi5;

use App\Models\ContentPackageProgressEvent;
use App\Models\ContentPackageSession;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Turns Articulate's overwritten resume document into a timeline.
 *
 * The problem this exists for: progress is reported by rewriting one document.
 * Every write replaces the last, so what survives is a final position and not a
 * history. Reading it afterwards tells you a learner reached block nine; it
 * cannot tell you when, and therefore cannot tell you how long they spent
 * anywhere.
 *
 * But the writes themselves arrive one at a time, and each one is a snapshot.
 * Comparing an incoming document against the one it is about to replace yields
 * the transitions between them — this block became viewed, that one became
 * answered — and stamping those gives back the history the format threw away.
 *
 * Approximate by construction, and worth being plain about how: the timestamp
 * is when the package *reported* the change, not when the learner made it. Rise
 * writes often enough that the two are close, and every duration derived from
 * this is a lower bound rather than a measurement.
 */
class ProgressRecorder
{
    /**
     * Compare what is arriving against what it replaces, and record the
     * difference.
     *
     * Best-effort throughout. This runs inside the learner's own request, and
     * a diagnostic that can fail an attempt is worse than no diagnostic — so
     * anything unexpected is logged and dropped rather than raised.
     */
    public function record(
        ContentPackageSession $session,
        ?string $previous,
        ?string $incoming,
    ): void {
        try {
            $after = ArticulateSuspendData::progress($incoming);

            if ($after === null) {
                /*
                | Not Rise's format. Try Storyline's, which records something
                | narrower — which slides were reached — but records it the same
                | way: as events, at the moment they arrive.
                |
                | That matters more here than anywhere else. A resume document
                | is overwritten on every write, so a report that reads only the
                | latest one is one bad document away from showing nothing at
                | all — and Storyline rewrites it on submit. Stamping each
                | change as it lands means the history survives whatever the
                | final document turns out to be.
                */
                $this->storyline($session, $previous, $incoming);

                return;
            }

            $before = ArticulateSuspendData::progress($previous) ?? ['lessons' => []];

            $events = $this->diff($before, $after);

            if ($events === []) {
                return;
            }

            $at = now();

            foreach ($events as $event) {
                ContentPackageProgressEvent::create($event + [
                    'content_package_session_id' => $session->id,
                    'at' => $at,
                ]);
            }
        } catch (Throwable $e) {
            Log::warning('cmi5 progress timeline could not be recorded', [
                'session' => $session->id,
                'exception' => $e->getMessage(),
            ]);

            if (app()->runningUnitTests()) {
                throw $e;
            }
        }
    }

    /**
     * Slides a Storyline course has reached, recorded as they are reached.
     *
     * Only forwards, and only what is new. The document lists slides by their
     * position in the course's slide map, so this resolves each against the
     * outline before recording — a position with no slide behind it is dropped
     * rather than filed against slide zero.
     */
    private function storyline(
        ContentPackageSession $session,
        ?string $previous,
        ?string $incoming,
    ): void {
        $after = StorylineSuspendData::parse($incoming);

        if ($after === null) {
            return;
        }

        // Indexed separately: parse() returns null for a document that is not
        // Storyline's, and subscripting null warns rather than yielding [].
        $earlier = StorylineSuspendData::parse($previous);
        $before = $earlier['visited'] ?? [];

        $session->loadMissing('package');
        $outline = $session->package?->outline;

        /*
        | Storyline's bookmark, which is not a bookmark document.
        |
        | It writes no `bookmark` state at all — the position lives inside the
        | resume document instead, and changes every time the learner moves. So
        | the navigation trail that Rise gets from its bookmark is here too,
        | one level down, and it is the only thing that can answer how long a
        | slide held someone or how many times they came back to it.
        |
        | Recorded only when the position actually changes: the content rewrites
        | this document on save as well as on navigation, and counting those
        | would turn one long stay into a dozen visits.
        */
        $moved = $after['position'] ?? null;

        if (is_string($moved) && $moved !== ($earlier['position'] ?? null)) {
            $arrived = $this->resolve($outline, $moved);

            if ($arrived !== null) {
                ContentPackageProgressEvent::create([
                    'content_package_session_id' => $session->id,
                    'lesson_index' => $arrived['lesson_index'],
                    'block_index' => $arrived['block_index'],
                    'event' => 'navigated',
                    'detail' => ['location' => Str::limit($moved, 300)],
                    'at' => now(),
                ]);
            }
        }

        // Slides reached for the first time, which the position trail alone
        // would miss: a learner can pass through a slide between two saves.
        $new = array_diff($after['visited'], $before);

        if ($new === []) {
            return;
        }

        $map = $this->slideMap($outline);
        $at = now();

        foreach ($new as $slideRef) {
            $target = $map[$slideRef] ?? null;

            if ($target === null) {
                continue;
            }

            ContentPackageProgressEvent::create([
                'content_package_session_id' => $session->id,
                'lesson_index' => $target[0],
                'block_index' => $target[1],
                'event' => 'viewed',
                'detail' => ['slide_ref' => $slideRef],
                'at' => $at,
            ]);
        }
    }

    /**
     * Slide-map position to the lesson and slide it belongs to.
     *
     * @return array<int, array{0: int, 1: int}>
     */
    private function slideMap(?array $outline): array
    {
        $map = [];

        foreach ($outline['lessons'] ?? [] as $lesson) {
            foreach ($lesson['blocks'] ?? [] as $block) {
                $ref = $block['slide_ref'] ?? null;

                if (is_int($ref)) {
                    $map[$ref] = [(int) ($lesson['index'] ?? 0), (int) ($block['index'] ?? 0)];
                }
            }
        }

        return $map;
    }

    /**
     * Record a move, from the bookmark document.
     *
     * The content rewrites one bookmark every time the learner moves, and until
     * now each write overwrote the last — so the navigation trail was received
     * and thrown away, exactly as the resume history was.
     *
     * Kept, it answers two things nothing else can: how many times a learner
     * came back to a place, and how long they stayed each time. It is also the
     * one signal that works the same for both authoring tools, because the
     * bookmark is the cmi5 driver's own state document rather than anything
     * Rise or Storyline invented.
     *
     * Granularity differs, and the report says which: Rise bookmarks a lesson,
     * Storyline bookmarks a slide.
     */
    public function navigated(
        ContentPackageSession $session,
        ?string $previous,
        ?string $incoming,
    ): void {
        try {
            $location = $this->location($incoming);

            if ($location === null || $location === $this->location($previous)) {
                // Not a move. The content rewrites the bookmark on save as well
                // as on navigation, and counting those as visits would turn one
                // long stay into a dozen.
                return;
            }

            $session->loadMissing('package');
            $target = $this->resolve($session->package?->outline, $location);

            if ($target === null) {
                /*
                | A place we cannot put on the map. Recorded nowhere rather than
                | recorded against lesson zero — a visit attributed to the wrong
                | slide is worse than a visit that is missing.
                */
                return;
            }

            ContentPackageProgressEvent::create([
                'content_package_session_id' => $session->id,
                'lesson_index' => $target['lesson_index'],
                'block_index' => $target['block_index'],
                'event' => 'navigated',
                'detail' => ['location' => Str::limit($location, 300)],
                'at' => now(),
            ]);
        } catch (Throwable $e) {
            Log::warning('cmi5 navigation could not be recorded', [
                'session' => $session->id,
                'exception' => $e->getMessage(),
            ]);

            if (app()->runningUnitTests()) {
                throw $e;
            }
        }
    }

    /** The bookmark, unwrapped from the JSON string some clients send it as. */
    private function location(?string $document): ?string
    {
        if (! is_string($document) || trim($document) === '') {
            return null;
        }

        $decoded = json_decode($document, true);

        $value = is_string($decoded) ? $decoded : $document;

        return trim($value) === '' ? null : trim($value);
    }

    /**
     * Which lesson or slide a bookmark refers to.
     *
     * Matched by containment rather than equality, because neither tool writes
     * a bare identifier: Rise bookmarks look like `#/lessons/<id>` and
     * Storyline's like `_player.<sceneId>.<slideId>`. The identifier sits
     * inside the string in both cases.
     *
     * Blocks are tried before lessons so a Storyline slide resolves to the
     * slide rather than stopping at its scene.
     *
     * @return array{lesson_index: int, block_index: int|null}|null
     */
    private function resolve(?array $outline, string $location): ?array
    {
        if (! is_array($outline)) {
            return null;
        }

        foreach ($outline['lessons'] ?? [] as $lesson) {
            foreach ($lesson['blocks'] ?? [] as $block) {
                $id = $block['id'] ?? null;

                if (is_string($id) && $id !== '' && str_contains($location, $id)) {
                    return [
                        'lesson_index' => (int) ($lesson['index'] ?? 0),
                        'block_index' => (int) ($block['index'] ?? 0),
                    ];
                }
            }
        }

        foreach ($outline['lessons'] ?? [] as $lesson) {
            $id = $lesson['id'] ?? null;

            if (is_string($id) && $id !== '' && str_contains($location, $id)) {
                return ['lesson_index' => (int) ($lesson['index'] ?? 0), 'block_index' => null];
            }
        }

        return null;
    }

    /**
     * The transitions between two snapshots.
     *
     * Only ever forwards. A value that goes from set to unset is ignored rather
     * than recorded as an un-view: Articulate prunes its own resume document
     * when a learner retakes a quiz, and reading that as the learner
     * un-visiting a page would put nonsense in a training record.
     *
     * @return list<array{lesson_index:int, block_index:int|null, event:string, detail:array|null}>
     */
    private function diff(array $before, array $after): array
    {
        $events = [];
        $oldLessons = is_array($before['lessons'] ?? null) ? $before['lessons'] : [];
        $newLessons = is_array($after['lessons'] ?? null) ? $after['lessons'] : [];

        foreach ($newLessons as $key => $lesson) {
            if (! is_array($lesson)) {
                continue;
            }

            $index = (int) $key;
            $old = is_array($oldLessons[$key] ?? null) ? $oldLessons[$key] : null;

            if ($old === null) {
                $events[] = [
                    'lesson_index' => $index,
                    'block_index' => null,
                    'event' => 'lesson_started',
                    'detail' => null,
                ];
            }

            if (($lesson['complete'] ?? false) === true && ($old['complete'] ?? false) !== true) {
                $events[] = [
                    'lesson_index' => $index,
                    'block_index' => null,
                    'event' => 'lesson_complete',
                    'detail' => array_filter([
                        'percent' => $lesson['percent'] ?? null,
                        'score' => $lesson['score'] ?? null,
                        'passed' => $lesson['passed'] ?? null,
                        'retry_attempts' => $lesson['retry_attempts'] ?? null,
                    ], fn ($v) => $v !== null) ?: null,
                ];
            }

            foreach ($this->blocks($lesson, $old, $index) as $event) {
                $events[] = $event;
            }
        }

        return $events;
    }

    /** @return list<array> */
    private function blocks(array $lesson, ?array $old, int $lessonIndex): array
    {
        $events = [];
        $newItems = is_array($lesson['items'] ?? null) ? $lesson['items'] : [];
        $oldItems = is_array($old['items'] ?? null) ? $old['items'] : [];

        foreach ($newItems as $key => $item) {
            if (! is_array($item)) {
                continue;
            }

            $index = (int) $key;
            $was = is_array($oldItems[$key] ?? null) ? $oldItems[$key] : [];

            if (($item['viewed'] ?? false) === true && ($was['viewed'] ?? false) !== true) {
                $events[] = [
                    'lesson_index' => $lessonIndex,
                    'block_index' => $index,
                    'event' => 'viewed',
                    'detail' => null,
                ];
            }

            /*
            | An answer is recorded separately from a view, because for a
            | knowledge check they are different moments and the gap between
            | them is how long the learner spent on the question.
            */
            $answeredNow = ($item['submitted'] ?? false) === true || ($item['response'] ?? null) !== null;
            $answeredBefore = ($was['submitted'] ?? false) === true || ($was['response'] ?? null) !== null;

            if ($answeredNow && ! $answeredBefore) {
                $events[] = [
                    'lesson_index' => $lessonIndex,
                    'block_index' => $index,
                    'event' => 'answered',
                    'detail' => array_filter([
                        'correct' => $item['correct'] ?? null,
                        'response' => $item['response'] ?? null,
                        'retry_attempts' => $item['retry_attempts'] ?? null,
                    ], fn ($v) => $v !== null) ?: null,
                ];
            }

            if (($item['complete'] ?? false) === true && ($was['complete'] ?? false) !== true) {
                $events[] = [
                    'lesson_index' => $lessonIndex,
                    'block_index' => $index,
                    'event' => 'complete',
                    'detail' => null,
                ];
            }
        }

        return $events;
    }
}
