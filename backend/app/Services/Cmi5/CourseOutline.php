<?php

namespace App\Services\Cmi5;

use Illuminate\Contracts\Filesystem\Filesystem;

/**
 * The course's structure, whichever tool built it.
 *
 * Rise and Storyline keep it in different files, in different formats, with
 * different vocabularies — blocks against slides, families against scenes. Both
 * parsers produce one shape so that nothing downstream has a branch in it: a
 * lesson has blocks, a block may be a question, and either may have a title.
 *
 * Null when there is nothing to read, which is the honest answer for a package
 * from a tool this does not know. A report with no outline says it cannot tell
 * what was skipped; a report with an invented one says something false.
 */
class CourseOutline
{
    /**
     * Where each authoring tool keeps its player data, relative to the package
     * root. Read in order; the first that parses wins.
     */
    private const SOURCES = [
        'rise' => ['scormcontent/runtime-data.js'],
        'storyline' => ['html5/data/js/data.js'],
        'other' => ['scormcontent/runtime-data.js', 'html5/data/js/data.js'],
    ];

    public static function read(Filesystem $disk, string $storagePath, ?string $tool): ?array
    {
        $paths = self::SOURCES[$tool ?? 'other'] ?? self::SOURCES['other'];

        foreach ($paths as $path) {
            $full = trim($storagePath, '/').'/'.$path;

            if (! $disk->exists($full)) {
                continue;
            }

            $javascript = (string) $disk->get($full);

            $outline = str_contains($path, 'runtime-data')
                ? RiseCourseOutline::parse($javascript)
                : StorylineCourseOutline::parse($javascript);

            if ($outline !== null) {
                return $outline + ['source' => $path];
            }
        }

        return null;
    }

    /**
     * Total blocks in one lesson, by ordinal.
     *
     * The denominator the resume document cannot supply: it records only what
     * the learner touched, so a count taken from it is a count of activity and
     * never a proportion.
     */
    public static function blockCount(?array $outline, int $lessonIndex): ?int
    {
        $lesson = self::lesson($outline, $lessonIndex);

        return $lesson === null ? null : count($lesson['blocks'] ?? []);
    }

    public static function lesson(?array $outline, int $lessonIndex): ?array
    {
        foreach ($outline['lessons'] ?? [] as $lesson) {
            if (($lesson['index'] ?? null) === $lessonIndex) {
                return $lesson;
            }
        }

        return null;
    }

    public static function block(?array $outline, int $lessonIndex, int $blockIndex): ?array
    {
        $lesson = self::lesson($outline, $lessonIndex);

        foreach ($lesson['blocks'] ?? [] as $block) {
            if (($block['index'] ?? null) === $blockIndex) {
                return $block;
            }
        }

        return null;
    }
}
