<?php

namespace Tests\Feature;

use App\Services\Cmi5\StorylineSuspendData;
use Tests\TestCase;

/**
 * Storyline's resume document, decoded.
 *
 * The fixture is a real one, taken verbatim from a learner's attempt at a
 * published Storyline course — 885 characters of the player's own chunk format.
 * Nothing here is synthesised, because the whole risk with a reverse-engineered
 * format is a decoder that agrees beautifully with the encoder someone imagined.
 */
class StorylineSuspendDataTest extends TestCase
{
    /**
     * Eight slides, all reached, and the learner left on the results slide.
     *
     * The numbers are positions in the course's own slide map counted from one,
     * which is how the player records them — not slide ids, which never appear
     * in the document at all.
     */
    public function test_it_reads_which_slides_were_reached(): void
    {
        $decoded = StorylineSuspendData::parse(self::DOCUMENT);

        $this->assertNotNull($decoded);
        $this->assertSame([3, 4, 5, 6, 7, 8, 9, 10], $decoded['visited']);
        $this->assertSame('_player.6iGUtcGjBJ7.6Sq47nexnbV', $decoded['position']);
        $this->assertSame(885, $decoded['bytes']);
    }

    /**
     * A length string that itself begins with a digit.
     *
     * The marker is `~` followed by ONE digit giving how many characters the
     * length occupies — so `~245` is a two-character length of "45", not a
     * 245-character one. Reading the digits greedily consumes the length as
     * part of the marker, runs the header off the end of the document, and
     * fails the whole parse on a document that is perfectly well formed.
     *
     * It survived three earlier captures purely because their length strings
     * happened to start with letters. This one does not, which is the only
     * reason the bug ever surfaced — so it is pinned here.
     */
    public function test_it_reads_a_length_that_starts_with_a_digit(): void
    {
        $this->assertStringContainsString('~245', self::DIGIT_LENGTH_DOCUMENT);

        $decoded = StorylineSuspendData::parse(self::DIGIT_LENGTH_DOCUMENT);

        $this->assertNotNull($decoded, 'a well-formed document must not fail to parse');
        $this->assertSame([3, 4, 5, 6, 7, 8, 9, 10], $decoded['visited']);
        $this->assertSame('_player.6iGUtcGjBJ7.6Sq47nexnbV', $decoded['position']);
    }

    /**
     * Anything that is not this format is refused rather than half-read.
     *
     * The outermost chunk states the length of everything after it, so a
     * document that has been truncated — or that is Rise's format, or is not a
     * resume document at all — fails on the first check. A decoder that walked
     * on regardless would produce a confident list of slides nobody visited.
     *
     * @dataProvider notStorylineDocuments
     */
    public function test_it_refuses_anything_else(?string $document, string $why): void
    {
        $this->assertNull(StorylineSuspendData::parse($document), $why);
    }

    public static function notStorylineDocuments(): array
    {
        return [
            'a Rise resume document' => ['{"v":3,"d":[123,34,99,112]}', 'Rise LZW, not Storyline chunks'],
            'truncated' => [substr(self::DOCUMENT, 0, 120), 'the declared length no longer matches'],
            'empty' => ['', 'nothing to read'],
            'null' => [null, 'nothing to read'],
            'plain text' => ['hello world', 'not a chunk sequence'],
            'a corrupted length header' => ['2Zz'.substr(self::DOCUMENT, 3), 'header disagrees with the payload'],
        ];
    }

    /*
    | A real resume document from a completed attempt at "Using States, Layers,
    | and Triggers": three scenes, eight slides, both quiz questions answered.
    */
    private const DOCUMENT = '2Od10g30405060708090a0PNM1001213E01011010120111201212013120101301113012130D2001^1^v_pl'
        .'ayer.6iGUtcGjBJ7.6Sq47nexnbV00~2O2~2K273G912103D81~2q2v7004010bHoldingSignbHoldingSign'
        .'5540303440q70020141^g_default_Visitedq70020141^g_default_Visitedq70020141^g_default_Vi'
        .'sited3400q70020141^g_default_Visited0000~2m1~2i162rj2102Hi~201340034003400344034403400'
        .'34403440340034403440340034403440340034000000~2F7~2Y2j3L81210b101001a1a123XU0~2B13400A7'
        .'80501c1^q_default_Selected_Disabledr78000141^h_default_Disabledr78000141^h_default_Dis'
        .'abled3400T0R2DfL34003400340034003400q70020181^g_default_Visited00000~2Q3j3ko1210b10100'
        .'1a1a103u41~2h2340034003400r78000141^h_default_Disabledr78000141^h_default_Disabledr780'
        .'00141^h_default_DisabledA780501c1^q_default_Selected_Disabled340034003400~20100Z2DfT34'
        .'003400340034003400q70020181^g_default_Visited3400340000000M629221010w34003400340034003'
        .'4003400340034000211002110';

    /*
    | A second real document, from a later attempt at the same course. Kept
    | because of one detail: one of its chunk lengths encodes as "45", and a
    | reader that consumes digits greedily chokes on exactly that.
    */
    private const DIGIT_LENGTH_DOCUMENT = '28910g30405060708090a0PNM1001213E01011010120111201212013120101301113012130D2001^1^v_pl'
        .'ayer.6iGUtcGjBJ7.6Sq47nexnbV00ML620g2102lew340034403000340034003400340034000000~2m1~2i'
        .'162C82102M7~20134003400340034403440340034403440340034403440340034403440340034000000~24'
        .'5qi2Ib210b1010210101$1000000~2Q3j3o61210b101001a1a1031U0~2h2340034003400r78000141^h_de'
        .'fault_Disabledr78000141^h_default_Disabledr78000141^h_default_DisabledA780501c1^q_defa'
        .'ult_Selected_Disabled340034003400~20100Z2XaT34003400340034003400q70020181^g_default_Vi'
        .'sited3400340000000M629321010w340034003400340034003400340034000210002110';
}
