<?php

namespace App\Services\Cmi5;

/**
 * Reads the resume document Articulate's runtime writes to the State API.
 *
 * cmi5 gives an AU a document rather than SCORM's suspend_data field, so
 * Articulate stores its whole resume blob here: which lessons have been worked
 * through, how far each one got, the best quiz score so far, the chosen locale.
 * In cmi5 mode that document is the only place per-lesson progress exists —
 * Articulate sends the progress statement extension for plain xAPI publishes
 * and not for cmi5 ones — so reading it is how "which chapter are they on" gets
 * answered at all.
 *
 * The format is not documented. It is `{"v":3,"d":<LZW codes>}`, where the
 * codes decompress to the JSON the runtime packed. Everything here therefore
 * treats the document as untrusted and returns null rather than throwing: this
 * is a convenience read of somebody else's private format, and the statement
 * journal, not this, is the evidence.
 */
final class ArticulateSuspendData
{
    /*
    | Articulate's field abbreviations, taken from the runtime's own decoders.
    |
    | There are TWO maps and they disagree. At lesson level `v` is
    | percentViewed, a number; at item level `v` is isViewed, a flag. Reading a
    | lesson with the item map turns "viewed 40% of it" into "viewed: true" and
    | loses the figure entirely — quietly, with no error anywhere.
    */
    private const LESSON_KEYS = [
        'a' => 'active_index',
        'vp' => 'video_position',
        'c' => 'complete',
        'n' => 'correctly_answered',
        'p' => 'percent',
        'r' => 'retry_attempts',
        's' => 'score',
        't' => 'current_time',
        'v' => 'percent_viewed',
        'rr' => 'report_results',
        'pq' => 'passed',
        'ps' => 'passing_score',
        'qd' => 'questions_drawn',
        'ql' => 'question_list',
        'qt' => 'time_remaining',
        'i' => 'items',
    ];

    private const ITEM_KEYS = [
        'vp' => 'video_position',
        'n' => 'correctly_answered',
        'c' => 'complete',
        'k' => 'correct',
        'is' => 'submitted',
        'v' => 'viewed',
        'i' => 'items',
        'pv' => 'percent',
        'm' => 'matches',
        'sr' => 'response',
        'r' => 'retry_attempts',
        's' => 'selected_index',
        'x' => 'selected_indices',
        'sa' => 'shuffled_answer_indices',
        't' => 'text',
    ];

    /**
     * The learner's position through the course, expanded out of the shorthand.
     *
     * Two things about the stored shape are not guessable and both matter:
     *
     *  - lessons, and the items inside them, are keyed by their INDEX in the
     *    course. The runtime's own decoder looks them up by `String(index)`.
     *  - the field names are abbreviated, with different meanings at the two
     *    levels — see the constants above.
     *
     * Read against the wrong shape it all reads as absent, which is worse than
     * an error because it looks like a learner who did nothing.
     *
     * @return array{percent: int|null, lessons: array<string, array<string, mixed>>, score: float|null}|null
     */
    public static function progress(?string $document): ?array
    {
        $decoded = self::decode($document);

        if (! is_array($decoded)) {
            return null;
        }

        $progress = $decoded['progress'] ?? null;

        if (! is_array($progress)) {
            return null;
        }

        $lessons = [];
        $stored = is_array($progress['lessons'] ?? null) ? $progress['lessons'] : [];

        foreach ($stored as $key => $lesson) {
            if (is_array($lesson)) {
                $lessons[(string) $key] = self::lesson($lesson);
            }
        }

        return [
            'percent' => self::percent($progress['p'] ?? $progress['percentComplete'] ?? null),
            'lessons' => $lessons,
            'score' => is_numeric($decoded['score'] ?? null) ? (float) $decoded['score'] : null,
        ];
    }

    /** @return array<string, mixed> */
    private static function lesson(array $lesson): array
    {
        $expanded = self::expand($lesson, self::LESSON_KEYS);

        $items = [];
        $stored = is_array($expanded['items'] ?? null) ? $expanded['items'] : [];

        foreach ($stored as $key => $item) {
            if (is_array($item)) {
                $items[(string) $key] = self::item($item);
            }
        }

        $percent = self::percent($expanded['percent'] ?? null)
            ?? self::percent($expanded['percent_viewed'] ?? null);

        return [
            'percent' => $percent ?? (($expanded['complete'] ?? false) ? 100 : null),
            'percent_viewed' => self::percent($expanded['percent_viewed'] ?? null),
            'complete' => (bool) ($expanded['complete'] ?? false),

            // A quiz lesson keeps its own mark here. Rise's arithmetic, not the
            // assessment engine's reported result — the same caveat as any
            // score we did not receive as a statement.
            'score' => is_numeric($expanded['score'] ?? null) ? (float) $expanded['score'] : null,
            'passed' => isset($expanded['passed']) ? (bool) $expanded['passed'] : null,
            'passing_score' => is_numeric($expanded['passing_score'] ?? null)
                ? (float) $expanded['passing_score'] : null,
            'correctly_answered' => is_numeric($expanded['correctly_answered'] ?? null)
                ? (int) $expanded['correctly_answered'] : null,
            'retry_attempts' => is_numeric($expanded['retry_attempts'] ?? null)
                ? (int) $expanded['retry_attempts'] : null,

            // How far into a video the learner got, in seconds.
            'video_position' => is_numeric($expanded['video_position'] ?? null)
                ? (float) $expanded['video_position'] : null,

            'items' => $items,
        ];
    }

    /** @return array<string, mixed> */
    private static function item(array $item): array
    {
        $expanded = self::expand($item, self::ITEM_KEYS);

        return [
            'viewed' => (bool) ($expanded['viewed'] ?? $expanded['complete'] ?? false),
            'complete' => isset($expanded['complete']) ? (bool) $expanded['complete'] : null,
            'correct' => isset($expanded['correct']) ? (bool) $expanded['correct'] : null,
            'submitted' => isset($expanded['submitted']) ? (bool) $expanded['submitted'] : null,
            'percent' => self::percent($expanded['percent'] ?? null),
            'video_position' => is_numeric($expanded['video_position'] ?? null)
                ? (float) $expanded['video_position'] : null,
            'response' => $expanded['response'] ?? $expanded['text'] ?? null,

            /*
            | How a choice question actually records what was picked.
            |
            | Rise stores a selected option as an INDEX, not as text — so a
            | knowledge check the learner answered has no `response` at all,
            | and reading only that reported it as unanswered. The dictionary
            | has known about these keys since it was written; item() simply
            | never returned them.
            |
            | `shuffled_answer_indices` is the order the options were shown in,
            | present when Rise randomised them, and the selected index refers
            | to that order rather than to the authored one.
            */
            'selected_index' => is_numeric($expanded['selected_index'] ?? null)
                ? (int) $expanded['selected_index'] : null,
            'selected_indices' => is_array($expanded['selected_indices'] ?? null)
                ? array_values(array_filter(
                    array_map(fn ($i) => is_numeric($i) ? (int) $i : null, $expanded['selected_indices']),
                    fn ($i) => $i !== null,
                ))
                : null,
            'shuffled_answer_indices' => is_array($expanded['shuffled_answer_indices'] ?? null)
                ? array_values($expanded['shuffled_answer_indices'])
                : null,
            'matches' => $expanded['matches'] ?? null,

            /*
            | Whatever the runtime said this entry IS.
            |
            | Rise writes an id and an index onto each saved block, and the
            | abbreviation dictionary has no entry for either — expand() passes
            | unknown keys through untouched, so they are already here and were
            | simply not being returned.
            |
            | They matter because the key a block is filed under is not
            | dependable: it may be the block's ordinal in the whole lesson, its
            | ordinal among only the blocks Rise tracks, or its identifier. With
            | these, the entry can be found without having to know which.
            */
            'id' => is_string($expanded['id'] ?? null) ? $expanded['id'] : null,
            'index' => is_numeric($expanded['index'] ?? null) ? (int) $expanded['index'] : null,

            /*
            | A block's own items, decoded rather than dropped.
            |
            | A knowledge check is a block containing a question, and the
            | runtime writes the question's state one level down — keyed by the
            | question's id, which is exactly what the course outline supplies.
            */
            'items' => self::children($expanded['items'] ?? null),
            'retry_attempts' => is_numeric($expanded['retry_attempts'] ?? null)
                ? (int) $expanded['retry_attempts'] : null,
        ];
    }

    /**
     * Abbreviated keys to readable ones, leaving anything unrecognised alone.
     *
     * Unknown keys are kept rather than dropped: this dictionary was read out
     * of one version of one runtime, and a key we do not recognise is more
     * likely to be a field Articulate added than one that does not matter.
     *
     * @param  array<string, string>  $keys
     * @return array<string, mixed>
     */
    private static function expand(array $values, array $keys): array
    {
        $expanded = [];

        foreach ($values as $key => $value) {
            $expanded[$keys[$key] ?? $key] = $value;
        }

        return $expanded;
    }

    /**
     * A block's nested items, decoded with the same dictionary.
     *
     * Keys are preserved as sent: Rise keys a lesson's blocks by ordinal but a
     * block's own items by identifier, and flattening the difference away
     * would make the second impossible to join against the course outline.
     *
     * @return array<string, array>|null
     */
    private static function children(mixed $items): ?array
    {
        if (! is_array($items) || $items === []) {
            return null;
        }

        $decoded = [];

        foreach ($items as $key => $item) {
            if (is_array($item)) {
                $decoded[(string) $key] = self::item($item);
            }
        }

        return $decoded === [] ? null : $decoded;
    }

    private static function percent(mixed $value): ?int
    {
        return is_numeric($value) ? (int) max(0, min(100, round((float) $value))) : null;
    }

    /** @return array<string, mixed>|null */
    public static function decode(?string $document): ?array
    {
        if (! is_string($document) || trim($document) === '') {
            return null;
        }

        $outer = json_decode($document, true);

        if (! is_array($outer)) {
            return null;
        }

        // Written straight through when the runtime skipped compression.
        if (! array_key_exists('d', $outer)) {
            return $outer;
        }

        $packed = $outer['d'];

        // The compressor gives up and returns its input unchanged when the JSON
        // contains a character it cannot code, so a plain string is a valid
        // payload rather than a corrupt one.
        $json = is_string($packed) ? $packed : self::inflate($packed);

        if ($json === null) {
            return null;
        }

        $inner = json_decode($json, true);

        return is_array($inner) ? $inner : null;
    }

    /**
     * LZW, in the dialect the runtime's compressor emits.
     *
     * @param  mixed  $codes
     */
    private static function inflate($codes): ?string
    {
        if (! is_array($codes) || $codes === []) {
            return null;
        }

        $codes = array_values($codes);
        $dictionary = [];

        for ($i = 0; $i < 256; $i++) {
            $dictionary[$i] = chr($i);
        }

        $first = array_shift($codes);

        if (! is_int($first) || ! isset($dictionary[$first])) {
            return null;
        }

        $previous = $dictionary[$first];
        $out = $previous;
        $next = 256;

        foreach ($codes as $code) {
            if (! is_int($code)) {
                return null;
            }

            if (isset($dictionary[$code])) {
                $entry = $dictionary[$code];
            } elseif ($code === $next) {
                $entry = $previous.$previous[0];
            } else {
                return null;
            }

            $out .= $entry;
            $dictionary[$next++] = $previous.$entry[0];
            $previous = $entry;
        }

        /*
        | The compressor seeds its dictionary with code units 0..255 and bails
        | out entirely on the first character above that range, so anything it
        | did compress is latin-1 by construction. json_decode needs utf-8.
        */
        $utf8 = mb_convert_encoding($out, 'UTF-8', 'ISO-8859-1');

        return is_string($utf8) ? $utf8 : null;
    }
}
