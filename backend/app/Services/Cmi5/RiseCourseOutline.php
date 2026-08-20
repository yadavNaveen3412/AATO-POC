<?php

namespace App\Services\Cmi5;

use Illuminate\Support\Str;

/**
 * The course's own structure, read out of Rise's runtime data at upload.
 *
 * Everything else in this integration is derived from what the learner sent.
 * This is the other half: what there WAS to do. Without it a report can say a
 * learner viewed nine blocks but never that they viewed nine of twenty-two,
 * and "viewed nine" is a number that cannot be wrong and cannot be useful.
 *
 * It is also the only place the short in-page quizzes are identifiable. Rise
 * calls them knowledge checks, they carry no statements of their own, and in
 * the resume document they are indistinguishable from a paragraph of text
 * until you know which index was which.
 *
 * Read from scormcontent/runtime-data.js, which is a JSONP wrapper around
 * base64 around JSON. Undocumented and Rise-specific, so every step of it is
 * defensive: anything unexpected returns null and the report goes on saying it
 * does not know, rather than inventing a denominator.
 */
class RiseCourseOutline
{
    /** Rise's own name for a single in-page question. */
    private const KNOWLEDGE_CHECK = 'knowledgecheck';

    /**
     * @return array{lessons: list<array>, blocks: int, knowledge_checks: int}|null
     */
    public static function parse(?string $javascript): ?array
    {
        $course = self::course($javascript);

        if ($course === null) {
            return null;
        }

        $lessons = [];
        $blocks = 0;
        $checks = 0;

        foreach ($course['lessons'] ?? [] as $index => $lesson) {
            if (! is_array($lesson)) {
                continue;
            }

            $items = is_array($lesson['items'] ?? null) ? $lesson['items'] : [];
            $entry = self::lesson($index, $lesson, $items);

            $blocks += count($entry['blocks']);
            $checks += count(array_filter($entry['blocks'], fn ($b) => $b['is_question']));

            $lessons[] = $entry;
        }

        return $lessons === [] ? null : [
            'lessons' => $lessons,
            'blocks' => $blocks,
            'knowledge_checks' => $checks,
        ];
    }

    /** @param list<mixed> $items */
    private static function lesson(int $index, array $lesson, array $items): array
    {
        $blocks = [];

        foreach ($items as $position => $item) {
            if (is_array($item)) {
                $blocks[] = self::block($position, $item);
            }
        }

        return [
            // The ordinal, because that is what the resume document keys on.
            'index' => $index,
            'id' => is_string($lesson['id'] ?? null) ? $lesson['id'] : null,
            'title' => is_string($lesson['title'] ?? null) ? $lesson['title'] : null,

            // 'quiz' for the graded quiz lesson, 'blocks' for ordinary content.
            'type' => is_string($lesson['type'] ?? null) ? $lesson['type'] : null,
            'blocks' => $blocks,
        ];
    }

    private static function block(int $position, array $item): array
    {
        $family = (string) ($item['family'] ?? '');
        $type = (string) ($item['type'] ?? '');
        $variant = (string) ($item['variant'] ?? '');

        /*
        | Two different shapes mean "a question here".
        |
        | In a content lesson it is a knowledge check — family knowledgeCheck,
        | one question sitting between paragraphs, answered in place and never
        | reported as a statement.
        |
        | In the quiz lesson the items are the questions themselves and carry no
        | family at all, only a type in Rise's own upper-case vocabulary
        | (MULTIPLE_CHOICE, FILL_IN_THE_BLANK, MATCHING…).
        */
        $isCheck = strtolower($family) === self::KNOWLEDGE_CHECK;
        $isQuizQuestion = $family === '' && $type !== '' && $type === strtoupper($type);

        /*
        | Where the question actually is.
        |
        | A quiz item IS the question — id, text and answers sit on it. A
        | knowledge check is a wrapper: the block carries no title at all, and
        | the question lives one level down in its own items, with its own id.
        |
        | Getting this wrong is not cosmetic. The id the content puts on an
        | `answered` statement is the question's, not the block's, so matching
        | on the block's id silently matches nothing — every in-page question
        | reads as unanswered no matter what the learner did.
        */
        $question = match (true) {
            $isQuizQuestion => self::question($item),
            $isCheck => self::question(self::firstItem($item)),
            default => null,
        };

        return [
            'index' => $position,
            'id' => is_string($item['id'] ?? null) ? $item['id'] : null,
            'family' => $family ?: null,
            'type' => $type ?: null,
            'variant' => $variant ?: null,
            'is_question' => $isCheck || $isQuizQuestion,

            // Ordinary Rise blocks carry no title. A question does — its text —
            // and that is the one place a block can be named rather than
            // described.
            'title' => $question['title'] ?? (is_string($item['title'] ?? null) && $item['title'] !== ''
                ? Str::limit(strip_tags($item['title']), 120)
                : null),

            'label' => self::label($family, $type, $variant, $isCheck, $isQuizQuestion),

            /*
            | The question's own id, text and every option with the right answer
            | marked — all of it stated by the package at publish time.
            |
            | Worth keeping even though a statement carries the same options,
            | because this is available when no statement is: it is what lets
            | the screen show the correct answer for a question the learner
            | never attempted.
            */
            'question' => $question,
        ];
    }

    /** The single question inside a knowledge-check block. */
    private static function firstItem(array $block): array
    {
        $items = is_array($block['items'] ?? null) ? array_values($block['items']) : [];

        return is_array($items[0] ?? null) ? $items[0] : [];
    }

    /**
     * A question: its identity, its text and every option it offered.
     *
     * @return array{id: string|null, title: string|null, type: string|null, options: list<array>}|null
     */
    private static function question(array $item): ?array
    {
        $title = self::plain($item['title'] ?? null);
        $id = is_string($item['id'] ?? null) && $item['id'] !== '' ? $item['id'] : null;

        if ($title === null && $id === null) {
            return null;
        }

        $options = [];

        foreach ($item['answers'] ?? [] as $answer) {
            if (! is_array($answer)) {
                continue;
            }

            $text = self::plain($answer['title'] ?? null);

            if ($text === null) {
                continue;
            }

            $options[] = [
                'id' => is_string($answer['id'] ?? null) ? $answer['id'] : null,
                'text' => $text,

                /*
                | Rise is inconsistent about this: a quiz answer carries a real
                | boolean, a knowledge-check answer carries the string "True" or
                | "False". filter_var reads both, where a cast would quietly
                | make every knowledge-check option correct — "False" is a
                | non-empty string.
                */
                'correct' => filter_var(
                    $answer['correct'] ?? false,
                    FILTER_VALIDATE_BOOLEAN,
                ),
            ];
        }

        return [
            'id' => $id,
            'title' => $title,
            'type' => is_string($item['type'] ?? null) ? $item['type'] : null,
            'options' => $options,
        ];
    }

    private static function plain(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $text = trim(preg_replace('/\s+/u', ' ', strip_tags($value)) ?? '');

        return $text === '' ? null : Str::limit($text, 200);
    }

    /** Something a person can read in a table cell. */
    private static function label(
        string $family,
        string $type,
        string $variant,
        bool $isCheck,
        bool $isQuizQuestion,
    ): string {
        if ($isQuizQuestion) {
            return Str::headline(strtolower($type)) ?: 'Question';
        }

        if ($isCheck) {
            return $variant !== ''
                ? 'Knowledge check — '.strtolower($variant)
                : 'Knowledge check';
        }

        $base = $family !== '' ? $family : ($type !== '' ? $type : 'block');

        // 'heading paragraph' and the like are Rise's own words; kept, because
        // an invented vocabulary would be one more thing to reconcile against
        // the authoring tool when someone asks which block this was.
        return $variant !== '' && $variant !== $base
            ? Str::headline($base).' — '.$variant
            : Str::headline($base);
    }

    /**
     * runtime-data.js is `__jsonp("runtime-data.js","<base64 of JSON>")`.
     *
     * @return array<string, mixed>|null
     */
    private static function course(?string $javascript): ?array
    {
        if (! is_string($javascript) || $javascript === '') {
            return null;
        }

        if (! preg_match('/__jsonp\(\s*"[^"]*"\s*,\s*"([A-Za-z0-9+\/=]+)"/', $javascript, $m)) {
            return null;
        }

        $json = base64_decode($m[1], true);

        if ($json === false) {
            return null;
        }

        $data = json_decode($json, true);

        return is_array($data) && is_array($data['course'] ?? null)
            ? $data['course']
            : null;
    }
}
