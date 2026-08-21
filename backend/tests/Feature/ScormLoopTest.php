<?php

namespace Tests\Feature;

use App\Models\ContentPackage;
use App\Models\ContentPackageScormEvent;
use App\Models\ContentPackageSession;
use App\Models\Course;
use App\Models\User;
use App\Services\Cmi5\LaunchService;
use App\Services\Cmi5\PackageIngestService;
use App\Services\Scorm\ScormInteractions;
use App\Services\Scorm\ScormRuntime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

/**
 * A SCORM package from upload to a finished training record.
 *
 * The same journey the cmi5 tests cover, against a standard that shares almost
 * none of its mechanism — which is the point: a version, an approval, a pass
 * mark and a record have to mean the same thing whichever standard the content
 * was published in, or the training record is two different documents wearing
 * one name.
 */
class ScormLoopTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('cmi5.disk'));
    }

    public function test_a_scorm_package_is_recognised_and_its_structure_read(): void
    {
        $package = $this->ingest();

        $this->assertSame('scorm', $package->standard);
        $this->assertSame('1.2', $package->scorm_version);
        $this->assertSame('index_lms.html', $package->entry_path);
        $this->assertSame('M7 Safety Practices', $package->title);

        // 80 in the manifest is a percentage; the record keeps fractions.
        $this->assertSame(0.8, $package->mastery_score);

        /*
        | SCORM states its own structure, with titles the author wrote. Rise has
        | to be read out of its runtime data and Storyline out of its player
        | data — this is the one format that simply says.
        */
        $outline = $package->outline;

        $this->assertSame('imsmanifest.xml', $outline['source']);
        $this->assertSame(2, count($outline['lessons']));
        $this->assertSame('Safety Precautions', $outline['lessons'][0]['title']);
        $this->assertSame('Tools and Equipment', $outline['lessons'][1]['title']);
    }

    /** A SCORM launch goes to the player page, not to the content. */
    public function test_a_scorm_launch_opens_the_player_and_spends_its_token(): void
    {
        [$package, $launch] = $this->launched();

        $this->assertStringContainsString('/scorm/play', $launch['launch_url']);

        // The player renders the runtime and exchanges the launch token.
        $this->get($launch['launch_url'])
            ->assertOk()
            ->assertSee('LMSInitialize', false)
            ->assertSee($package->title);

        // Single use: opening the same link again is refused rather than
        // silently starting a second attempt against one token.
        $this->get($launch['launch_url'])->assertStatus(410);
    }

    /**
     * The data model becomes a training record.
     *
     * Note what is being asserted about the score: the content reports 15 out
     * of 20, not a percentage. Reading raw as a percentage would record 15% —
     * a failure — for a learner who scored 75%.
     */
    public function test_the_data_model_is_projected_onto_the_attempt(): void
    {
        [$package, $launch] = $this->launched();
        $session = $launch['session'];

        $runtime = app(ScormRuntime::class);

        $runtime->initialize($session);
        $runtime->set($session, [
            'cmi.core.lesson_status' => 'passed',
            'cmi.core.score.raw' => '15',
            'cmi.core.score.min' => '0',
            'cmi.core.score.max' => '20',
            'cmi.core.session_time' => '00:04:35',
        ]);
        $runtime->terminate($session);

        $session->refresh();

        $this->assertSame('completed', $session->completion);
        $this->assertSame('passed', $session->au_success);
        $this->assertSame(0.75, round((float) $session->score_scaled, 4));
        $this->assertSame(275, (int) $session->duration_seconds);
        $this->assertNotNull($session->terminated_at);

        // 75% against the manifest's 80% mastery score. The content claimed a
        // pass; the pass mark decides — the same rule the cmi5 side applies,
        // reached through the same code.
        $this->assertSame('failed', $session->success);
        $this->assertSame('lms', $session->success_source);
        $this->assertStringContainsString('below the 80% pass mark', $session->success_note);

        // Append-only: every write is in the journal, in order.
        $this->assertSame(
            ['initialize', 'set', 'set', 'set', 'set', 'set', 'terminate'],
            ContentPackageScormEvent::orderBy('at')->orderBy('id')->pluck('action')->all(),
        );
    }

    /** Interactions arrive as numbered slots and come back as questions. */
    public function test_interactions_are_read_back_as_questions(): void
    {
        [, $launch] = $this->launched();
        $session = $launch['session'];

        $runtime = app(ScormRuntime::class);
        $runtime->initialize($session);

        $runtime->set($session, [
            'cmi.interactions.0.id' => 'q1',
            'cmi.interactions.0.description' => 'Which tool is correct?',
            'cmi.interactions.0.type' => 'choice',
            'cmi.interactions.0.student_response' => 'torque wrench',
            'cmi.interactions.0.correct_responses.0.pattern' => 'torque wrench',
            'cmi.interactions.0.result' => 'correct',
            'cmi.interactions.0.latency' => '00:00:12',

            'cmi.interactions.1.id' => 'q2',
            'cmi.interactions.1.description' => 'Rate this course',
            'cmi.interactions.1.type' => 'likert',
            'cmi.interactions.1.student_response' => '4',
            'cmi.interactions.1.result' => 'neutral',
        ]);

        $questions = app(ScormInteractions::class)->summarise($session->refresh());

        $this->assertSame(2, $questions['answered']);
        $this->assertSame(1, $questions['correct']);

        /*
        | Only one is graded. SCORM's result is a vocabulary, not a boolean —
        | `neutral` means the content did not judge this one, and folding it
        | into "wrong" would mark a learner down for a survey question.
        */
        $this->assertSame(1, $questions['graded']);

        $first = $questions['items'][0];

        $this->assertSame('Which tool is correct?', $first['title']);
        $this->assertSame('torque wrench', $first['response']);
        $this->assertTrue($first['correct']);
        $this->assertSame(12, $first['seconds']);

        $this->assertNull($questions['items'][1]['correct']);
    }

    /** SCORM 2004 uses different elements for the same facts. */
    public function test_scorm_2004_elements_are_read(): void
    {
        [, $launch] = $this->launched('2004 4th Edition');
        $session = $launch['session'];

        $runtime = app(ScormRuntime::class);
        $runtime->initialize($session);
        $runtime->set($session, [
            'cmi.completion_status' => 'completed',
            'cmi.success_status' => 'passed',
            'cmi.score.scaled' => '0.92',
            'cmi.session_time' => 'PT7M12S',
            'cmi.progress_measure' => '1',
        ]);

        $session->refresh();

        $this->assertSame('completed', $session->completion);
        $this->assertSame('passed', $session->au_success);
        $this->assertSame(0.92, round((float) $session->score_scaled, 4));
        $this->assertSame(432, (int) $session->duration_seconds);
        $this->assertSame(100, (int) $session->progress_percent);

        // 92% clears the 80% mark, so the record agrees with the content here.
        $this->assertSame('passed', $session->success);
    }

    /* ---- fixtures -------------------------------------------------------- */

    /** @return array{0: ContentPackage, 1: array} */
    private function launched(string $schemaVersion = '1.2'): array
    {
        $package = $this->ingest($schemaVersion);
        $package->fill(['status' => 'active', 'published_at' => now()])->save();

        $launch = app(LaunchService::class)->launch(
            $package->fresh(),
            User::factory()->create(),
            Request::create('/'),
        );

        return [$package->fresh(), $launch];
    }

    private function ingest(string $schemaVersion = '1.2'): ContentPackage
    {
        return app(PackageIngestService::class)->ingest(
            $this->package($schemaVersion),
            Course::create(['title' => 'M7 Maintenance Practices'])->id,
            User::factory()->create(),
        )['package'];
    }

    private function package(string $schemaVersion): UploadedFile
    {
        $mastery = str_contains($schemaVersion, '2004')
            ? '<imsss:minNormalizedMeasure>0.8</imsss:minNormalizedMeasure>'
            : '<adlcp:masteryscore>80</adlcp:masteryscore>';

        $manifest = <<<XML
        <?xml version="1.0" encoding="UTF-8"?>
        <manifest identifier="AATO-M7-SAFETY" version="1"
                  xmlns="http://www.imsproject.org/xsd/imscp_rootv1p1p2"
                  xmlns:adlcp="http://www.adlnet.org/xsd/adlcp_rootv1p2"
                  xmlns:imsss="http://www.imsglobal.org/xsd/imsss">
          <metadata>
            <schema>ADL SCORM</schema>
            <schemaversion>{$schemaVersion}</schemaversion>
          </metadata>
          <organizations default="ORG">
            <organization identifier="ORG">
              <title>M7 Safety Practices</title>
              <item identifier="ITEM1" identifierref="RES1">
                <title>Safety Precautions</title>
                {$mastery}
              </item>
              <item identifier="ITEM2" identifierref="RES2">
                <title>Tools and Equipment</title>
              </item>
            </organization>
          </organizations>
          <resources>
            <resource identifier="RES1" type="webcontent" adlcp:scormtype="sco" href="index_lms.html">
              <file href="index_lms.html"/>
            </resource>
            <resource identifier="RES2" type="webcontent" adlcp:scormtype="sco" href="tools.html">
              <file href="tools.html"/>
            </resource>
          </resources>
        </manifest>
        XML;

        $path = tempnam(sys_get_temp_dir(), 'scorm').'.zip';

        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('imsmanifest.xml', $manifest);
        $zip->addFromString('index_lms.html', '<html><body>course</body></html>');
        $zip->addFromString('tools.html', '<html><body>tools</body></html>');
        $zip->close();

        return new UploadedFile($path, 'course.zip', 'application/zip', null, true);
    }
}
