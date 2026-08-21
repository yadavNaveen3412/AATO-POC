<?php

namespace Tests\Feature;

use App\Models\ContentPackage;
use App\Models\ContentPackageSession;
use App\Models\ContentPackageState;
use App\Models\Course;
use App\Models\User;
use App\Services\Cmi5\LaunchService;
use App\Services\Cmi5\PackageIngestService;
use App\Services\Cmi5\StatementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

/**
 * The whole cmi5 loop, end to end: ingest a published package, approve it,
 * launch it, feed it the statements a real AU would send, and check the
 * training record that falls out.
 *
 * Deliberately exercises the services rather than the HTTP routes. The RBAC
 * layer is already proven elsewhere in this POC; what is unproven — and what
 * this is for — is whether an Articulate package's own reporting can be turned
 * into an evidenced completion.
 */
class Cmi5PackageLoopTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('cmi5.disk'));

        // Exercise the production-shaped path, where the package is served from
        // its own origin rather than the application's.
        config(['cmi5.content_base_url' => 'https://content.aato.test']);
    }

    public function test_a_published_package_produces_an_evidenced_completion(): void
    {
        $author = User::factory()->create();
        $reviewer = User::factory()->create();
        $learner = User::factory()->create();
        $course = Course::create(['title' => 'M7 Maintenance Practices']);

        /* ---- ingest ------------------------------------------------------ */

        $result = app(PackageIngestService::class)->ingest(
            $this->storylinePackage(),
            $course->id,
            $author,
        );

        $package = $result['package'];

        // The launch file is read from cmi5.xml, not guessed. Storyline says
        // index_lms.html here; a Rise package would say indexAPI.html.
        $this->assertSame('index_lms.html', $package->entry_path);
        $this->assertSame('storyline', $package->authoring_tool);
        $this->assertSame('completed_and_passed', $package->move_on);
        $this->assertSame(0.8, $package->mastery_score);
        $this->assertSame(1, $package->version_number);

        // An upload never reaches a learner on its own.
        $this->assertSame('draft', $package->status);

        /* ---- approval ---------------------------------------------------- */

        try {
            app(LaunchService::class)->launch($package, $learner, Request::create('/'));
            $this->fail('A draft version must not be launchable.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('not active', $e->getMessage());
        }

        $package->fill(['status' => 'active', 'published_at' => now()])->save();

        /* ---- launch ------------------------------------------------------ */

        $launch = app(LaunchService::class)->launch($package->fresh(), $learner, Request::create('/'));
        $session = $launch['session'];

        parse_str(parse_url($launch['launch_url'], PHP_URL_QUERY), $params);

        // The credential is NOT in the launch URL — only a fetch URL that can
        // be spent once for it.
        $this->assertArrayHasKey('fetch', $params);
        $this->assertArrayNotHasKey('auth', $params);
        $this->assertSame($session->registration, $params['registration']);
        $this->assertSame('https://aato.test/au/1', $params['activityId']);

        // The AU reads its completion rule from here at startup.
        $launchData = json_decode(
            ContentPackageState::where('state_id', 'LMS.LaunchData')->sole()->document,
            true
        );

        $this->assertSame('CompletedAndPassed', $launchData['moveOn']);
        $this->assertSame(0.8, $launchData['masteryScore']);
        $this->assertSame(
            $session->id,
            $launchData['contextTemplate']['extensions'][config('cmi5.iri.session_id')]
        );

        // The LMS records its own launched statement before the AU says anything.
        $this->assertDatabaseHas('content_package_statements', [
            'content_package_session_id' => $session->id,
            'verb_id' => config('cmi5.verbs.launched'),
        ]);

        /* ---- the AU reports ---------------------------------------------- */

        $statements = app(StatementService::class);

        $statements->record($this->auStatement($session, $package, 'initialized'));
        $statements->record($this->auStatement($session, $package, 'completed', [
            'completion' => true,
            'duration' => 'PT21M13.45S',
        ]));

        // Completed but not yet passed: moveOn is CompletedAndPassed, so the
        // attempt must NOT be satisfied here. This is the case SCORM 1.2 cannot
        // represent, and the one an auditor asks about.
        $session->refresh();
        $this->assertSame('completed', $session->completion);
        $this->assertSame('unknown', $session->success);
        $this->assertFalse($session->satisfied);
        $this->assertSame(1273, $session->duration_seconds);

        $statements->record($this->auStatement($session, $package, 'passed', [
            'success' => true,
            'score' => ['scaled' => 0.92],
        ]));

        $session->refresh();
        $this->assertSame('passed', $session->success);
        $this->assertTrue($session->satisfied);
        $this->assertSame(0.92, $session->score_scaled);
        $this->assertNotNull($session->satisfied_at);
    }

    public function test_a_second_upload_appends_a_version_and_never_replaces_the_first(): void
    {
        $author = User::factory()->create();
        $course = Course::create(['title' => 'M7 Maintenance Practices']);
        $ingest = app(PackageIngestService::class);

        $first = $ingest->ingest($this->storylinePackage(), $course->id, $author)['package'];
        $first->fill(['status' => 'active'])->save();

        $second = $ingest->ingest($this->storylinePackage(), $course->id, $author)['package'];

        $this->assertSame(2, $second->version_number);
        $this->assertSame('draft', $second->status);

        // The version learners are part-way through is untouched until someone
        // approves the new one.
        $this->assertSame('active', $first->fresh()->status);
        $this->assertNotSame($first->storage_path, $second->storage_path);
        $this->assertCount(2, ContentPackage::all());
    }

    public function test_a_changed_course_identifier_is_flagged_rather_than_swallowed(): void
    {
        $author = User::factory()->create();
        $course = Course::create(['title' => 'M7 Maintenance Practices']);
        $ingest = app(PackageIngestService::class);

        $ingest->ingest($this->storylinePackage(), $course->id, $author);

        $result = $ingest->ingest(
            $this->storylinePackage(courseId: 'https://aato.test/course/RENAMED'),
            $course->id,
            $author,
        );

        $this->assertNotEmpty($result['warnings']);
        $this->assertStringContainsString('course identifier changed', $result['warnings'][0]);
    }

    public function test_a_traversing_archive_entry_is_refused(): void
    {
        $author = User::factory()->create();
        $course = Course::create(['title' => 'M7 Maintenance Practices']);

        $this->expectExceptionMessageMatches('/traversing path/');

        app(PackageIngestService::class)->ingest(
            $this->storylinePackage(extra: ['../../.env' => 'APP_KEY=stolen']),
            $course->id,
            $author,
        );
    }

    /**
     * A rejection has to say what the file IS, not only what it lacks.
     *
     * "No cmi5.xml at the root" is true of every wrong upload and useful for
     * none of them. Each of these is a different mistake with a different fix,
     * and the person holding the file already believes they exported a course.
     */
    /**
     * SCORM is accepted now, so what is left to test is the manifest being
     * unusable rather than the standard being unwelcome.
     *
     * A manifest with no organization and no resources names nothing to open.
     * The message has to say that, because "no cmi5.xml" — the old answer —
     * would send someone to republish a package that is already the right kind
     * of thing.
     */
    public function test_a_scorm_package_with_nothing_launchable_says_so(): void
    {
        $author = User::factory()->create();
        $course = Course::create(['title' => 'M7 Maintenance Practices']);

        $this->expectExceptionMessageMatches('/names no launchable resource/');

        app(PackageIngestService::class)->ingest(
            $this->zip(['imsmanifest.xml' => '<manifest/>', 'index_lms.html' => '<html></html>']),
            $course->id,
            $author,
        );
    }

    /**
     * A .story is Storyline's editable project, not a course.
     *
     * It is a zip underneath, so it opens cleanly and reaches the manifest
     * check before anything notices — which is why it needs naming rather than
     * being left to the generic message.
     */
    public function test_a_storyline_project_file_is_named_as_the_wrong_kind_of_file(): void
    {
        $author = User::factory()->create();
        $course = Course::create(['title' => 'M7 Maintenance Practices']);

        $this->expectExceptionMessageMatches('/Storyline project file, not a published course/');

        app(PackageIngestService::class)->ingest(
            $this->zip(
                ['story/slides.xml' => '<slides/>', 'story/media/1.png' => 'x'],
                'M7 Safety Precautions.story',
            ),
            $course->id,
            $author,
        );
    }

    public function test_a_web_publish_is_told_it_has_no_way_to_report(): void
    {
        $author = User::factory()->create();
        $course = Course::create(['title' => 'M7 Maintenance Practices']);

        $this->expectExceptionMessageMatches('/Web publish/');

        app(PackageIngestService::class)->ingest(
            $this->zip(['story.html' => '<html></html>', 'story_content/frame.js' => 'x']),
            $course->id,
            $author,
        );
    }

    /* ---- fixtures -------------------------------------------------------- */

    /** A minimal stand-in for Storyline's cmi5 output. */
    private function storylinePackage(
        string $courseId = 'https://aato.test/course/M7',
        array $extra = [],
    ): UploadedFile {
        $manifest = <<<XML
        <?xml version="1.0" encoding="UTF-8"?>
        <courseStructure xmlns="https://w3id.org/xapi/profiles/cmi5/v1/CourseStructure.xsd">
          <course id="{$courseId}">
            <title><langstring lang="en-US">M7 Maintenance Practices</langstring></title>
          </course>
          <au id="https://aato.test/au/1" moveOn="CompletedAndPassed" masteryScore="0.8" launchMethod="AnyWindow">
            <title><langstring lang="en-US">Safety Precautions</langstring></title>
            <url>index_lms.html</url>
          </au>
        </courseStructure>
        XML;

        return $this->zip([
            'cmi5.xml' => $manifest,
            'index_lms.html' => '<html><body>course</body></html>',
            'html5/data.js' => 'window.data = {};',
        ] + $extra);
    }

    /** @param array<string,string> $files */
    private function zip(array $files, string $filename = 'package.zip'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'cmi5').'.zip';

        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        foreach ($files as $name => $contents) {
            $zip->addFromString($name, $contents);
        }

        $zip->close();

        return new UploadedFile($path, $filename, 'application/zip', null, true);
    }

    /** A statement shaped the way a real AU sends one. */
    private function auStatement(
        ContentPackageSession $session,
        ContentPackage $package,
        string $verb,
        array $result = [],
    ): array {
        $statement = [
            'id' => (string) Str::uuid(),
            'actor' => [
                'objectType' => 'Agent',
                'account' => [
                    'homePage' => rtrim((string) config('cmi5.actor_home_page'), '/'),
                    'name' => (string) $session->user_id,
                ],
            ],
            'verb' => ['id' => config("cmi5.verbs.{$verb}")],
            'object' => ['id' => $package->au_id, 'objectType' => 'Activity'],
            'context' => [
                'registration' => $session->registration,
                'extensions' => [config('cmi5.iri.session_id') => $session->id],
            ],
            'timestamp' => now()->toIso8601String(),
        ];

        if ($result !== []) {
            $statement['result'] = $result;
        }

        return $statement;
    }
}
