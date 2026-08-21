<?php

namespace App\Services\Cmi5;

use Illuminate\Support\Str;

/**
 * A Storyline course's structure, read out of its player data at upload.
 *
 * The same job RiseCourseOutline does, against a completely different file,
 * and producing the same shape so nothing downstream has to care which
 * authoring tool a package came from.
 *
 * Storyline is the richer of the two here, which is worth knowing because it
 * is the opposite of what the rest of this integration found. Rise blocks have
 * no names at all — a report can only ever call one "interactive — accordion".
 * Storyline slides carry real titles the author wrote, so a learner's position
 * can be reported as "TABS INTERACTION" rather than as an ordinal.
 *
 * Read from html5/data/js/data.js, which is a JS call wrapping a JSON string.
 * Undocumented, so every step returns null rather than guessing.
 */
class StorylineCourseOutline
{
    /**
     * @return array{lessons: list<array>, blocks: int, knowledge_checks: int, declared_pass_percent: float|null}|null
     */
    public static function parse(?string $javascript): ?array
    {
        $data = self::data($javascript);

        if ($data === null) {
            return null;
        }

        $lessons = [];
        $blocks = 0;
        $questions = 0;

        /*
        | Where each slide sits in the course's own slide map.
        |
        | This is the join to the resume document, which records what the
        | learner reached as positions in that map and never as slide ids. It
        | is counted from one, matching what the player writes.
        */
        $order = [];

        foreach ($data['slideMap']['slideRefs'] ?? [] as $position => $ref) {
            $id = is_array($ref) ? ($ref['id'] ?? null) : null;

            if (is_string($id) && $id !== '') {
                $order[$id] = $position + 1;
            }
        }

        foreach ($data['scenes'] ?? [] as $index => $scene) {
            if (! is_array($scene)) {
                continue;
            }

            $slides = self::slides($scene, count($lessons) + 1, $order);

            /*
            | Scenes made entirely of the player's own machinery are dropped.
            | Storyline ships a resume prompt and an error slide in every
            | publish; counting them would put two slides a learner can never
            | visit into the denominator and make a finished course read as 80%.
            */
            if ($slides === []) {
                continue;
            }

            $blocks += count($slides);
            $questions += count(array_filter($slides, fn ($s) => $s['is_question']));

            $lessons[] = [
                'index' => count($lessons),
                'id' => is_string($scene['id'] ?? null) ? $scene['id'] : null,

                // Storyline does not name scenes. Naming it after what it holds
                // beats "Scene 3", and the author did write the slide titles.
                'title' => self::sceneTitle($scene, $slides, count($lessons)),
                'type' => count($slides) === count(array_filter($slides, fn ($s) => $s['is_question']))
                    ? 'quiz'
                    : 'blocks',
                'blocks' => $slides,
            ];
        }

        if ($lessons === []) {
            return null;
        }

        return [
            'lessons' => $lessons,
            'blocks' => $blocks,
            'knowledge_checks' => $questions,

            /*
            | Storyline keeps its own pass mark in the player data and does not
            | put it in cmi5.xml, so a package that looks like it declares no
            | standard is in fact carrying one. Surfaced so an approver can see
            | what the content will apply if ours is never set.
            */
            'declared_pass_percent' => self::passPercent($data),
        ];
    }

    /** @return list<array> */
    private static function slides(array $scene, int $sceneNumber, array $order): array
    {
        $slides = [];
        $sceneId = is_string($scene['id'] ?? null) ? $scene['id'] : '';

        foreach ($scene['slides'] ?? [] as $slide) {
            if (! is_array($slide)) {
                continue;
            }

            // The player's own slides say so themselves.
            if (($slide['trackViews'] ?? false) !== true && ($slide['includeInSlideCounts'] ?? false) !== true) {
                continue;
            }

            $title = self::text($slide['title'] ?? null);
            $lmsTitle = self::text($slide['lmsTitle'] ?? null);

            $number = is_string($slide['lmsId'] ?? null) && $slide['lmsId'] !== ''
                ? (int) ltrim($slide['lmsId'], 'Slide')
                : count($slides) + 1;

            $slides[] = [
                'index' => count($slides),
                'id' => is_string($slide['id'] ?? null) ? $slide['id'] : null,

                /*
                | Storyline's own name for this slide's position, and the only
                | thing that ties a statement back to it.
                |
                | An interaction arrives with an object id ending
                | `#Scene3_Slide1_MultiChoice_0_0` — the scene and slide
                | numbers, and nothing else identifying. The slide's internal
                | id never appears in a statement, and its title is the name the
                | author gave the SLIDE ("MULTIPLE CHOICE QUESTION"), not the
                | question text, so neither matches. This does.
                |
                | Scenes are numbered from one over the authored scenes; the
                | player's own resume-prompt scene is dropped before this runs,
                | which is what makes the numbering line up.
                */
                'ref' => 'Scene'.($sceneNumber).'_Slide'.$number,

                /*
                | The slide's place in the slide map, which is what the resume
                | document lists. Null where the map does not mention it — the
                | report then has no way to say whether it was reached, and says
                | so rather than assuming it was not.
                */
                'slide_ref' => self::slideRef($order, $sceneId, $slide['id'] ?? null),

                'title' => $title ?: $lmsTitle ?: null,

                // Storyline's own reference for the slide, e.g. "Slide3".
                'label' => is_string($slide['lmsId'] ?? null) && $slide['lmsId'] !== ''
                    ? 'Slide '.ltrim($slide['lmsId'], 'Slide')
                    : 'Slide '.(count($slides) + 1),

                'family' => 'slide',
                'type' => 'slide',
                'variant' => null,
                'is_question' => self::looksLikeQuestion($title, $lmsTitle),
            ];
        }

        return $slides;
    }

    /**
     * Match a slide to its slide-map position.
     *
     * The map keys entries as `<sceneId>.<slideId>`, so the exact pair is tried
     * first and a bare slide id only as a fallback — two scenes can hold slides
     * with the same identifier, and matching loosely would credit a visit to
     * the wrong one.
     */
    private static function slideRef(array $order, string $sceneId, mixed $slideId): ?int
    {
        if (! is_string($slideId) || $slideId === '') {
            return null;
        }

        if ($sceneId !== '' && isset($order["{$sceneId}.{$slideId}"])) {
            return $order["{$sceneId}.{$slideId}"];
        }

        foreach ($order as $key => $position) {
            if (str_ends_with($key, '.'.$slideId)) {
                return $position;
            }
        }

        return null;
    }

    /**
     * Storyline does not flag a slide as a question in the player data, so this
     * is a reading of the title rather than a fact about the slide.
     *
     * Deliberately conservative: a false positive would put an ordinary slide
     * in the questions table, which is worse than missing one. The real answer
     * comes from the statements a learner's attempt produces, where a question
     * is a question because the content said so.
     */
    private static function looksLikeQuestion(?string $title, ?string $lmsTitle): bool
    {
        $text = strtolower(trim((string) ($title ?: $lmsTitle)));

        if ($text === '') {
            return false;
        }

        if (str_contains($text, 'results slide') || str_contains($text, 'result slide')) {
            return false;
        }

        return str_ends_with($text, '?')
            || str_contains($text, 'question')
            || str_contains($text, 'quiz');
    }

    private static function sceneTitle(array $scene, array $slides, int $index): string
    {
        foreach (['title', 'lmstext', 'name'] as $key) {
            $value = self::text($scene[$key] ?? null);

            if ($value !== null && $value !== '') {
                return $value;
            }
        }

        $first = $slides[0]['title'] ?? null;

        return is_string($first) && $first !== ''
            ? $first
            : 'Section '.($index + 1);
    }

    private static function passPercent(array $data): ?float
    {
        foreach (['scorings', 'quizzes'] as $key) {
            foreach ($data[$key] ?? [] as $entry) {
                if (is_array($entry) && is_numeric($entry['passPercent'] ?? null)) {
                    return (float) $entry['passPercent'];
                }
            }
        }

        return null;
    }

    /** Storyline titles can be a block of styled HTML rather than a string. */
    private static function text(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        $plain = trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $plain = trim(preg_replace('/\s+/u', ' ', $plain) ?? '');

        return $plain === '' ? null : Str::limit($plain, 120);
    }

    /**
     * html5/data/js/data.js is `window.globalProvideData('data', '<json>')`,
     * with the JSON carried as a single-quoted JavaScript string.
     *
     * @return array<string, mixed>|null
     */
    private static function data(?string $javascript): ?array
    {
        if (! is_string($javascript) || $javascript === '') {
            return null;
        }

        if (! preg_match("/globalProvideData\(\s*'data'\s*,\s*'(.*)'\s*\)\s*;?\s*\$/s", $javascript, $m)) {
            return null;
        }

        /*
        | The payload is a JavaScript string literal, so its quotes and
        | backslashes are escaped for JavaScript and not for JSON. Undoing the
        | two that actually occur is enough and is reversible; running it
        | through a general unescaper would corrupt every \\u sequence in the
        | course text.
        */
        $json = str_replace(["\\'", '\\"', "\\\\"], ["'", '"', "\\"], $m[1]);

        $data = json_decode($json, true);

        if (! is_array($data)) {
            $data = json_decode($m[1], true);
        }

        return is_array($data) && is_array($data['scenes'] ?? null) ? $data : null;
    }
}
