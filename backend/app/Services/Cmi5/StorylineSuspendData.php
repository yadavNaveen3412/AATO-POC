<?php

namespace App\Services\Cmi5;

/**
 * Decodes Storyline's resume document.
 *
 * The Rise decoder next door reads LZW over JSON. Storyline shares none of
 * that: it writes a length-prefixed chunk format of its own, base-64 in a
 * private alphabet, with no JSON anywhere. Reverse-engineered from the player's
 * own encoder rather than guessed, and every step of it is checked — the
 * outermost chunk states the payload length, so a document that has been
 * truncated or is not Storyline's at all fails on the first read instead of
 * producing plausible nonsense.
 *
 * What comes out is the part worth having: which slides the learner reached,
 * and where they left off. Storyline sends none of that in a statement — its
 * `experienced` statements name the module and never the slide — so this
 * document is the only place it exists.
 */
class StorylineSuspendData
{
    /**
     * The player's own alphabet, assembled the same way it assembles it:
     * digits, lower case, upper case, then underscore and dollar. Sixty-four
     * characters, six bits each, least significant first.
     */
    private const ALPHABET = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ_$';

    /**
     * @return array{visited: list<int>, position: string|null, bytes: int}|null
     */
    public static function parse(?string $document): ?array
    {
        if (! is_string($document) || strlen($document) < 4) {
            return null;
        }

        $document = trim($document);

        /*
        | The outer wrapper states the length of everything after it. Checking
        | it first is what makes this safe to run against any document at all:
        | a Rise resume string, or a truncated one, fails here rather than
        | being walked as though it were chunks.
        */
        [$header, $offset] = self::chunk($document, 0);

        if ($header === null) {
            return null;
        }

        $payload = substr($document, $offset);

        if (self::decode($header) !== strlen($payload)) {
            return null;
        }

        $chunks = self::sequence($payload);

        if ($chunks === null || count($chunks) < 4) {
            return null;
        }

        return [
            /*
            | The second chunk is the visited list: one pair of characters per
            | slide, the first being the slide's position in the course's own
            | slide map, counted from one.
            |
            | It is a record of slides the learner reached — the player has no
            | reason to save state for one they never opened — which makes its
            | absence from the list the only skip evidence Storyline offers.
            */
            'visited' => self::pairs($chunks[1]),

            // Where they stopped, as `_player.<scene>.<slide>`.
            'position' => self::position($chunks),

            'bytes' => strlen($document),
        ];
    }

    /** @return list<int> */
    private static function pairs(string $chunk): array
    {
        $slides = [];

        for ($i = 0; $i + 1 < strlen($chunk); $i += 2) {
            $index = strpos(self::ALPHABET, $chunk[$i]);

            if ($index !== false && $index > 0) {
                $slides[] = $index;
            }
        }

        return array_values(array_unique($slides));
    }

    /** @param list<string> $chunks */
    private static function position(array $chunks): ?string
    {
        foreach ($chunks as $chunk) {
            if (preg_match('/_player\.[A-Za-z0-9_]+\.[A-Za-z0-9_]+/', $chunk, $m)) {
                return $m[0];
            }
        }

        return null;
    }

    /**
     * The payload as the sequence of chunks it is.
     *
     * Returns null unless the whole thing is consumed exactly. A partial walk
     * would mean the format is not what this thinks it is, and reading half of
     * it would be worse than reading none.
     *
     * @return list<string>|null
     */
    private static function sequence(string $payload): ?array
    {
        $chunks = [];
        $offset = 0;
        $length = strlen($payload);

        // A course cannot have more parts than it has characters; this only
        // stops a malformed document spinning.
        $guard = $length + 1;

        while ($offset < $length && $guard-- > 0) {
            [$body, $next] = self::chunk($payload, $offset);

            if ($body === null || $next <= $offset) {
                return null;
            }

            $chunks[] = $body;
            $offset = $next;
        }

        return $offset === $length ? $chunks : null;
    }

    /**
     * One chunk: an optional `~` marker giving the length of the length, then
     * the length, then that many characters.
     *
     * The marker appears only when the payload is longer than 63 characters,
     * because a shorter one fits in a single base-64 digit.
     *
     * @return array{0: string|null, 1: int}
     */
    private static function chunk(string $s, int $offset): array
    {
        $length = strlen($s);

        if ($offset >= $length) {
            return [null, $offset];
        }

        if ($s[$offset] === '~') {
            $offset++;

            /*
            | Exactly one digit, never a run of them.
            |
            | The encoder writes `"~" + i.length`, where i is the base-64
            | length string — so this is the COUNT OF CHARACTERS in that
            | string, and it is a single digit for any payload a course could
            | produce.
            |
            | Reading greedily works right up until the length string itself
            | starts with a digit. `~245` is a two-character length of "45",
            | not a 245-character length; consuming all three digits reads a
            | header that runs off the end of the document, and the whole parse
            | fails on a document that is perfectly well formed. It survived
            | earlier captures only because their length strings happened to
            | begin with letters.
            */
            if ($offset >= $length || ! ctype_digit($s[$offset])) {
                return [null, $offset];
            }

            $size = (int) $s[$offset];
            $offset++;

            if ($size < 1) {
                return [null, $offset];
            }
            $header = substr($s, $offset, $size);
            $offset += $size;

            if (strlen($header) !== $size) {
                return [null, $offset];
            }
        } else {
            $header = $s[$offset];
            $offset++;
        }

        $count = self::decode($header);

        if ($count === null || $offset + $count > $length) {
            return [null, $offset];
        }

        return [substr($s, $offset, $count), $offset + $count];
    }

    /** Base-64 in the player's alphabet, least significant character first. */
    private static function decode(string $value): ?int
    {
        $total = 0;

        for ($i = 0; $i < strlen($value); $i++) {
            $digit = strpos(self::ALPHABET, $value[$i]);

            if ($digit === false) {
                return null;
            }

            $total += $digit << (6 * $i);
        }

        return $total;
    }
}
