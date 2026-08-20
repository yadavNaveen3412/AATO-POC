<?php

namespace App\Services\Cmi5;

use App\Models\ContentPackage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Takes a published Articulate cmi5 package and turns it into a version row.
 *
 * The two things worth knowing about this step:
 *
 *  - The launch file is READ from cmi5.xml, never assumed. Storyline publishes
 *    index_lms.html and Rise publishes indexAPI.html; a hard-coded filename
 *    works for exactly one of the two authoring tools and fails silently for
 *    the other.
 *
 *  - Uploading never replaces anything. It appends a draft version. The
 *    package a learner is part-way through has to keep existing, byte for
 *    byte, until they finish it.
 */
class PackageIngestService
{
    /** cmi5 course-structure namespace. */
    private const NS = 'https://w3id.org/xapi/profiles/cmi5/v1/CourseStructure.xsd';

    /** Refuse absurd archives before spending disk on them. */
    private const MAX_UNCOMPRESSED_BYTES = 2 * 1024 * 1024 * 1024;  // 2 GB

    private const MAX_ENTRIES = 20000;

    private const MOVE_ON_MAP = [
        'passed' => 'passed',
        'completed' => 'completed',
        'completedandpassed' => 'completed_and_passed',
        'completedorpassed' => 'completed_or_passed',
        'notapplicable' => 'not_applicable',
    ];

    /**
     * @return array{package: ContentPackage, warnings: list<string>}
     */
    public function ingest(UploadedFile $file, string $courseId, User $uploader, ?string $changeNotes = null): array
    {
        $zip = new ZipArchive();

        if ($zip->open($file->getRealPath()) !== true) {
            throw new RuntimeException('The uploaded file is not a readable zip archive.');
        }

        try {
            $manifest = $this->readManifest($zip, $file);
            $descriptor = $this->parseManifest($manifest);

            $packageId = (string) Str::uuid();
            $storagePath = trim(config('cmi5.prefix'), '/')."/{$packageId}";

            $this->extract($zip, $storagePath);

            // The entry path came out of cmi5.xml; make sure it actually landed.
            $disk = Storage::disk(config('cmi5.disk'));
            $entryFile = ltrim(explode('?', $descriptor['entry_path'])[0], '/');

            if (! $disk->exists("{$storagePath}/{$entryFile}")) {
                $disk->deleteDirectory($storagePath);

                throw new RuntimeException(
                    "cmi5.xml names '{$entryFile}' as the launch file but the archive does not contain it."
                );
            }

            $descriptor['driver_config'] = $this->readDriverConfig($disk, $storagePath, $entryFile);

            /*
            | The course's own structure — how many blocks or slides each
            | lesson holds and which of them are questions. Read here rather
            | than derived later because it is a property of the package and
            | never of an attempt: it is the same for every learner, and it is
            | the only source of a denominator.
            */
            $descriptor['outline'] = CourseOutline::read(
                $disk,
                $storagePath,
                $descriptor['authoring_tool'] ?? null,
            );
        } finally {
            $zip->close();
        }

        return DB::transaction(function () use ($courseId, $uploader, $changeNotes, $descriptor, $packageId, $storagePath, $file) {
            $previous = ContentPackage::where('course_id', $courseId)
                ->orderByDesc('version_number')
                ->lockForUpdate()
                ->first();

            // The id is set before save rather than mass-assigned: the files are
            // already on disk under this uuid, and HasUuids would otherwise mint
            // a different one, leaving the row pointing at a directory named
            // after something else.
            $package = new ContentPackage([
                'course_id' => $courseId,
                'version_number' => ($previous?->version_number ?? 0) + 1,
                'title' => $descriptor['title'],
                'description' => $descriptor['description'],
                'language' => $descriptor['language'],
                'authoring_tool' => $descriptor['authoring_tool'],
                'storage_path' => $storagePath,
                'entry_path' => $descriptor['entry_path'],
                'activity_id' => $descriptor['activity_id'],
                'au_id' => $descriptor['au_id'],
                'move_on' => $descriptor['move_on'],
                'mastery_score' => $descriptor['mastery_score'],

                // Starts as whatever the author declared, which is often
                // nothing. An approver sets it before the version goes active.
                'required_score' => $descriptor['mastery_score'],

                'lessons' => $descriptor['lessons'],
                'outline' => $descriptor['outline'],
                'driver_config' => $descriptor['driver_config'],
                'launch_method' => $descriptor['launch_method'],
                'sha256' => hash_file('sha256', $file->getRealPath()),
                'status' => 'draft',
                'uploaded_by' => $uploader->id,
                'change_notes' => $changeNotes,
            ]);

            $package->id = $packageId;
            $package->save();

            return [
                'package' => $package,
                'warnings' => $this->warnings($package, $previous),
            ];
        });
    }

    /**
     * Things a human has to decide about, surfaced at upload rather than at
     * audit.
     *
     * @return list<string>
     */
    private function warnings(ContentPackage $package, ?ContentPackage $previous): array
    {
        $warnings = [];

        if ($previous && $previous->activity_id !== $package->activity_id) {
            $warnings[] = "The course identifier changed from '{$previous->activity_id}' to "
                ."'{$package->activity_id}'. Learner history for this course is now split across two "
                .'identifiers. Republish with the original identifier unless the split is intended.';
        }

        if ($package->authoring_tool === 'rise') {
            $warnings[] = 'Rise content has no downloadable editable source — this package is the only '
                .'artifact that will ever exist on our side. It must be retained for the full '
                .'record-retention period and cannot be regenerated.';
        }

        if ($package->move_on === 'not_applicable') {
            $warnings[] = "cmi5.xml declares moveOn='NotApplicable', so the package itself asserts no "
                .'completion criterion. Completion for this chapter will rest on our policy rather '
                .'than on the content, which is harder to evidence.';
        }

        return array_merge($warnings, $this->reportingWarnings($package));
    }

    /**
     * What this package will and will not report, read from its own settings.
     *
     * These are the warnings worth having. A package can be published so that
     * it announces a pass the moment the last page is viewed, never sends a
     * score, and has no way to report a failure at all — and nothing about the
     * upload looks wrong. Surfaced here, it is a decision before approval.
     * Discovered later, it is a learner record asserting competence that was
     * never assessed.
     *
     * @return list<string>
     */
    private function reportingWarnings(ContentPackage $package): array
    {
        $warnings = [];
        $config = $package->driver_config;

        if (is_array($config)) {
            $tracksNothingGraded = ($config['quizId'] ?? null) === null
                && ($config['storylineId'] ?? null) === null;

            $reporting = (string) ($config['reporting'] ?? '');

            if ($tracksNothingGraded) {
                $percent = $config['completionPercentage'] ?? 100;

                $warnings[] = "This package is set to report on how much of the course was viewed "
                    ."({$percent}%), not on the quiz. It sends no score, and a learner who answers "
                    .'every question wrong is reported exactly the same as one who answers them all '
                    .'right. Republish from Articulate tracking the quiz result if the assessment is '
                    .'meant to be the evidence.';
            }

            if (str_ends_with($reporting, '-incomplete')) {
                $warnings[] = "The reporting option is '{$reporting}', which has no way to express a "
                    .'failure — the package can report a pass or say nothing. A learner who does not '
                    .'meet the standard will simply never produce a result.';
            }

            /*
            | Articulate's "Only load in LMS" setting, off.
            |
            | Worth surfacing here because the consequence is not obvious from
            | the name. Published this way the course runs anywhere it is
            | served from, and these packages are served from a content URL —
            | so anyone holding the link can open the whole course, work
            | through it and answer the assessment with no launch behind any of
            | it. Nothing is recorded, because nothing was launched.
            */
            if (($config['load_only_in_lms'] ?? null) === false) {
                $warnings[] = 'This package is published to run outside an LMS as well as inside one. '
                    .'Anyone with the content URL can open the course and work through the assessment '
                    .'with no launch behind it, and nothing about it is recorded. Republish with '
                    ."Articulate's 'Only load in LMS' switched on unless the course is meant to be "
                    .'readable by anyone who has the address.';
            }
        }

        /*
        | Nothing could be read, so say that rather than saying nothing.
        |
        | The checks above are the only thing standing between a badly published
        | package and a training record built on it. When they cannot run, an
        | upload screen with no warnings on it reads as "we looked and it is
        | fine", which is a stronger claim than the truth.
        */
        if (! is_array($config)) {
            $warnings[] = 'The export settings could not be read from this package, so none of the '
                .'usual publishing checks ran — whether it tracks the quiz or only pages viewed, '
                .'whether it can report a failure at all, and whether it will run outside a launch '
                .'are all unknown for this version. Confirm them in Articulate before approving it.';
        }

        if ($package->mastery_score === null) {
            $warnings[] = 'The package declares no mastery score, so the content applies whatever pass '
                .'mark was set inside Articulate and never tells us what it was. Set a required score '
                .'on this version before approving it: cmi5 requires the content to use ours in place '
                .'of its own, and it is what pass or fail is recorded against.';
        }

        return $warnings;
    }

    /** Pull cmi5.xml out of the archive. It is required to sit at the root. */
    private function readManifest(ZipArchive $zip, UploadedFile $file): string
    {
        $xml = $zip->getFromName('cmi5.xml');

        if ($xml === false) {
            throw new RuntimeException($this->whyNotAPackage($zip, $file));
        }

        return $xml;
    }

    /**
     * Say what was actually uploaded, not just what was missing.
     *
     * "No cmi5.xml at the root" is true and nearly useless. Every one of these
     * cases is a different mistake with a different fix, and the person holding
     * the file already believes they exported a course — telling them the file
     * they have is the wrong kind of thing is the part that saves the
     * afternoon.
     */
    private function whyNotAPackage(ZipArchive $zip, UploadedFile $file): string
    {
        $name = strtolower($file->getClientOriginalName());

        $has = function (string $needle) use ($zip): bool {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = strtolower((string) $zip->getNameIndex($i));

                if ($entry === $needle || str_starts_with($entry, $needle)) {
                    return true;
                }
            }

            return false;
        };

        /*
        | A .story is Storyline's editable project, not a course. It happens to
        | be a zip inside, so it opens cleanly and gets all the way here before
        | anything notices — which is exactly why it earns its own message
        | rather than falling through to a generic one.
        */
        if (str_ends_with($name, '.story') || str_ends_with($name, '.storyproject')) {
            return 'That is a Storyline project file, not a published course. It is the editable '
                .'source, the equivalent of handing over the document instead of the print. '
                .'In Storyline: Publish → LMS, choose cmi5 as the output, and upload the zip it '
                .'produces.';
        }

        if ($has('imsmanifest.xml')) {
            return 'This is a SCORM package — it carries imsmanifest.xml. Republish from Articulate '
                .'choosing cmi5 rather than SCORM. SCORM content has to reach the LMS through the '
                .'browser window it was opened in, which is the coupling cmi5 exists to remove and '
                .'the reason this system does not accept it.';
        }

        if ($has('tincan.xml')) {
            return 'This is a plain xAPI (Tin Can) package — it carries tincan.xml. It is close to '
                .'what is needed but not the same: cmi5 adds the launch handshake and the completion '
                .'rule this system records against. Republish choosing cmi5.';
        }

        if ($has('story_content/') || $has('story.html')) {
            return 'This looks like a Storyline Web publish — it has the course files but no LMS '
                .'manifest, so nothing it does can be reported or recorded. Republish from '
                .'Storyline: Publish → LMS, with cmi5 as the output.';
        }

        if ($has('scormcontent/') || $has('scormdriver/')) {
            return 'This archive has Articulate course files but no cmi5.xml at its root, so the '
                .'output option was not cmi5. Republish choosing cmi5. If the zip was unpacked and '
                .'repacked at any point, check that cmi5.xml sits at the very top of it rather than '
                .'inside a folder.';
        }

        return 'No cmi5.xml at the root of the archive. Publish from Articulate with the cmi5 output '
            .'option — a SCORM or Web publish will not work here. If you did publish as cmi5, check '
            .'the zip was not repacked with everything inside a subfolder.';
    }

    /**
     * @return array{title: string, description: string|null, language: string,
     *               activity_id: string, au_id: string, entry_path: string,
     *               move_on: string|null, mastery_score: float|null, authoring_tool: string,
     *               launch_method: string|null, lessons: list<array{id: string, short_id: string, title: string}>,
     *               driver_config: array<string, mixed>|null}
     */
    private function parseManifest(string $xml): array
    {
        $previous = libxml_use_internal_errors(true);

        try {
            $root = simplexml_load_string($xml);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if (! $root instanceof SimpleXMLElement) {
            throw new RuntimeException('cmi5.xml is not well-formed XML.');
        }

        $course = $this->first($root, 'course');
        $au = $this->first($root, 'au');

        if ($au === null) {
            throw new RuntimeException('cmi5.xml declares no assignable unit (<au>).');
        }

        $courseId = (string) ($course?->attributes()['id'] ?? '');
        $auId = (string) ($au->attributes()['id'] ?? '');
        $url = trim((string) $this->first($au, 'url'));

        if ($auId === '' || $url === '') {
            throw new RuntimeException('The assignable unit in cmi5.xml is missing its id or url.');
        }

        if (Str::startsWith($url, ['http://', 'https://', '//'])) {
            throw new RuntimeException(
                "The assignable unit points at an external URL ({$url}). Only self-contained packages "
                .'can be hosted and versioned here.'
            );
        }

        $masteryScore = (string) ($au->attributes()['masteryScore'] ?? '');
        $moveOn = strtolower((string) ($au->attributes()['moveOn'] ?? ''));

        $launchMethod = (string) ($au->attributes()['launchMethod'] ?? '');

        return [
            'title' => $this->langString($au) ?: $this->langString($course) ?: 'Untitled package',
            'description' => $this->langString($au, 'description')
                ?: ($this->langString($course, 'description') ?: null),
            'language' => $this->langOf($au) ?? $this->langOf($course) ?? 'en',
            'activity_id' => $courseId !== '' ? $courseId : $auId,
            'au_id' => $auId,
            'entry_path' => ltrim($url, '/'),
            'move_on' => self::MOVE_ON_MAP[$moveOn] ?? null,
            'mastery_score' => $masteryScore === '' ? null : (float) $masteryScore,
            'authoring_tool' => $this->detectAuthoringTool($url),
            'launch_method' => $launchMethod === '' ? null : $launchMethod,
            'lessons' => $this->parseObjectives($root),
            'driver_config' => null,
            'outline' => null,
        ];
    }

    /**
     * The course's lessons, from the <objectives> block.
     *
     * Articulate writes one objective per lesson, id and title, and then
     * identifies the learner's position by that id alone in its bookmark and
     * resume state. Without this map the position is an opaque cuid, so the
     * report can say the learner stopped somewhere but not where.
     *
     * Only definitions are taken. The AU repeats each objective as an <objective
     * idref="..."/> with no title, and those are references, not entries.
     *
     * @return list<array{id: string, short_id: string, title: string}>
     */
    private function parseObjectives(SimpleXMLElement $root): array
    {
        $lessons = [];

        foreach ($this->all($root, 'objective') as $objective) {
            $id = (string) ($objective->attributes()['id'] ?? '');

            if ($id === '') {
                continue;
            }

            $title = $this->langString($objective);

            if ($title === '') {
                continue;
            }

            $lessons[$id] = [
                'id' => $id,
                // The trailing segment is the id Articulate's own runtime uses.
                'short_id' => basename(rtrim($id, '/')),
                'title' => $title,
            ];
        }

        return array_values($lessons);
    }

    /**
     * What the authoring tool decided about reporting, before we ever saw it.
     *
     * Rise writes its export settings into the launch page as a JSON block.
     * They are the difference between a package that reports the quiz and one
     * that reports only that the last page was reached, and that difference is
     * invisible from cmi5.xml — which is why it has to be read here and warned
     * about at upload rather than discovered from a learner record later.
     *
     * @return array<string, mixed>|null
     */
    private function readDriverConfig($disk, string $storagePath, string $entryFile): ?array
    {
        $launch = (string) $disk->get("{$storagePath}/{$entryFile}");

        /*
        | Rise publishes through two different pipelines and they keep the same
        | settings in different places, so both are read rather than one being
        | assumed.
        |
        | With "Only load in LMS" on, the export is the modular build: a JSON
        | blob in the launch page. With it off, the export is the classic
        | Rustici SCORM Driver build, whose launch page carries no settings at
        | all — they are plain `var` declarations in the content page instead.
        |
        | Reading only the first is what a reasonable person would write, and it
        | fails silently on the second: no config, no warnings, and a screen
        | that looks like it found nothing wrong.
        */
        $config = $this->configFromLaunchPage($launch);

        $contentPage = "{$storagePath}/scormcontent/index.html";
        $content = $disk->exists($contentPage) ? (string) $disk->get($contentPage) : '';

        $config ??= $this->configFromContentPage($content);

        if ($config === null) {
            return null;
        }

        // Whether the package refuses to run outside a launch. Not part of
        // either tracking config — it lives in the content page in both builds,
        // under a different name in each.
        $config['load_only_in_lms'] = $this->loadsOnlyInLms($content);

        return $config;
    }

    /** The modular build: a JSON blob in the launch page. */
    private function configFromLaunchPage(string $html): ?array
    {
        if (! preg_match('/id=["\']__DRIVER_CONFIG__["\'][^>]*>(.*?)<\/script>/si', $html, $m)) {
            return null;
        }

        $config = json_decode(trim($m[1]), true);

        return is_array($config) ? $config : null;
    }

    /**
     * The classic SCORM Driver build: plain `var` declarations in the content
     * page, carrying exactly the same four settings.
     */
    private function configFromContentPage(string $html): ?array
    {
        if ($html === '') {
            return null;
        }

        $found = [];

        foreach (['quizId', 'storylineId', 'completionPercentage', 'reporting'] as $name) {
            if (preg_match('/\bvar\s+'.preg_quote($name, '/').'\s*=\s*([^;\n]+)/', $html, $m)) {
                $found[$name] = $this->literal($m[1]);
            }
        }

        /*
        | Presence of the tracking variables is what makes this a config. An
        | empty array would otherwise read as "published with no quiz", which is
        | a claim about the package rather than an admission that nothing was
        | found — and those have to stay distinguishable.
        */
        if (! array_key_exists('reporting', $found) && ! array_key_exists('quizId', $found)) {
            return null;
        }

        return $found + [
            'quizId' => null,
            'storylineId' => null,
            'completionPercentage' => 100,
            'reporting' => '',
        ];
    }

    /**
     * Does the package refuse to run outside a launch?
     *
     * Two spellings for one setting. The modular build states it positively in
     * a JSON config; the classic build states the opposite, as the flag its
     * own load guard reads:
     *
     *     if (allowOutsideDriver) return true
     *     return window.location.protocol === 'file:'
     *         || (window !== window.parent && typeof window.parent.IsLmsPresent === 'function')
     *
     * Null where neither is present, which is not the same as false.
     */
    private function loadsOnlyInLms(string $html): ?bool
    {
        if (preg_match('/id=["\']__CONFIG__["\'][^>]*>(.*?)<\/script>/si', $html, $m)) {
            $config = json_decode(trim($m[1]), true);

            if (is_array($config) && array_key_exists('loadOnlyInLms', $config)) {
                return (bool) $config['loadOnlyInLms'];
            }
        }

        if (preg_match('/\ballowOutsideDriver\s*=\s*(true|false)\b/i', $html, $m)) {
            return strtolower($m[1]) === 'false';
        }

        return null;
    }

    /** A JavaScript literal as the PHP value it stands for. */
    private function literal(string $raw): mixed
    {
        $raw = trim(rtrim(trim($raw), ','));

        return match (true) {
            $raw === 'null' => null,
            $raw === 'true' => true,
            $raw === 'false' => false,
            is_numeric($raw) => $raw + 0,
            default => trim($raw, "'\""),
        };
    }


    /**
     * Every matching descendant. See first() for why the namespace has to be
     * registered on the node and why the expression is './/' and not '//'.
     *
     * @return list<SimpleXMLElement>
     */
    private function all(SimpleXMLElement $node, string $name): array
    {
        $node->registerXPathNamespace('c', self::NS);

        foreach ([".//c:{$name}", ".//{$name}"] as $expression) {
            $found = @$node->xpath($expression);

            if (! empty($found)) {
                return $found;
            }
        }

        return [];
    }

    /**
     * Which tool published this.
     *
     * Recorded because it decides whether an editable source exists at all:
     * Storyline's .story is a file the organisation can archive, Rise's project
     * never leaves Articulate's cloud.
     */
    private function detectAuthoringTool(string $url): string
    {
        $file = strtolower(basename(explode('?', $url)[0]));

        return match (true) {
            $file === 'index_lms.html' => 'storyline',
            $file === 'indexapi.html' => 'rise',
            default => 'other',
        };
    }

    /**
     * First matching descendant of $node.
     *
     * Two details that are easy to get wrong and fail quietly:
     *
     *  - './/' not '//'. A leading '//' searches from the document root
     *    whatever node it is called on, so looking for the AU's own <title>
     *    would return the course's instead.
     *
     *  - the namespace prefix has to be registered on every node, not once on
     *    the root: elements handed back by xpath() do not inherit it.
     *
     * Descendant rather than child because cmi5 allows AUs to sit inside
     * <block> elements.
     */
    private function first(?SimpleXMLElement $node, string $name): ?SimpleXMLElement
    {
        if ($node === null) {
            return null;
        }

        $node->registerXPathNamespace('c', self::NS);

        // Second expression covers packages published without the namespace.
        foreach ([".//c:{$name}", ".//{$name}"] as $expression) {
            $found = @$node->xpath($expression);

            if (! empty($found)) {
                return $found[0];
            }
        }

        return null;
    }

    /** cmi5 wraps text as <title><langstring>…</langstring></title>. */
    private function langString(?SimpleXMLElement $node, string $element = 'title'): string
    {
        $wrapper = $this->first($node, $element);

        if ($wrapper === null) {
            return '';
        }

        $langstring = $this->first($wrapper, 'langstring');

        return trim((string) ($langstring ?? $wrapper));
    }

    /**
     * The language that text is written in.
     *
     * xAPI language maps are keyed by language, so this has to come from the
     * package rather than from an assumption about who publishes it.
     */
    private function langOf(?SimpleXMLElement $node, string $element = 'title'): ?string
    {
        $wrapper = $this->first($node, $element);
        $langstring = $wrapper === null ? null : $this->first($wrapper, 'langstring');
        $lang = trim((string) ($langstring?->attributes()['lang'] ?? ''));

        return $lang === '' ? null : $lang;
    }

    /**
     * Unpack the archive one entry at a time.
     *
     * Not extractTo(): every entry name is checked first. A zip is an untrusted
     * input, and an entry called ../../.env extracted blindly writes wherever
     * the relative path lands.
     */
    private function extract(ZipArchive $zip, string $storagePath): void
    {
        if ($zip->numFiles > self::MAX_ENTRIES) {
            throw new RuntimeException('The archive contains more files than a course package plausibly needs.');
        }

        $disk = Storage::disk(config('cmi5.disk'));
        $total = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = $stat['name'];

            if (str_ends_with($name, '/')) {
                continue;
            }

            $safe = $this->safeRelativePath($name);
            $total += $stat['size'];

            if ($total > self::MAX_UNCOMPRESSED_BYTES) {
                $disk->deleteDirectory($storagePath);

                throw new RuntimeException('The archive expands beyond the size limit for a course package.');
            }

            $stream = $zip->getStream($name);

            if ($stream === false) {
                $disk->deleteDirectory($storagePath);

                throw new RuntimeException("Could not read '{$name}' from the archive.");
            }

            $disk->writeStream("{$storagePath}/{$safe}", $stream);

            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    /** Reject anything that would escape the package directory. */
    private function safeRelativePath(string $name): string
    {
        $normalised = str_replace('\\', '/', $name);

        if (str_starts_with($normalised, '/') || preg_match('#^[a-zA-Z]:#', $normalised)) {
            throw new RuntimeException("The archive contains an absolute path: '{$name}'.");
        }

        $parts = [];

        foreach (explode('/', $normalised) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                throw new RuntimeException("The archive contains a traversing path: '{$name}'.");
            }

            $parts[] = $segment;
        }

        if ($parts === []) {
            throw new RuntimeException("The archive contains an unusable entry name: '{$name}'.");
        }

        return implode('/', $parts);
    }
}
