<?php

namespace Tests\Feature;

use App\Models\ContentPackage;
use App\Models\ContentPackageSession;
use App\Models\ContentPackageState;
use App\Models\Course;
use App\Models\User;
use App\Services\Cmi5\ArticulateSuspendData;
use App\Services\Cmi5\LaunchService;
use App\Services\Cmi5\PackageIngestService;
use App\Services\Cmi5\SessionReportService;
use App\Services\Cmi5\StatementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

/**
 * What the attempt record says, and whether it can be defended.
 *
 * The fixtures here are shaped from a real Rise 360 cmi5 export rather than
 * invented, because the failures worth testing for are the ones that package
 * actually produces: it announces a pass on reaching the last page, sends no
 * score with it, reports a running total as the duration on every statement it
 * sends, and reports each quiz question separately with its own mark and its
 * own latency.
 */
class Cmi5SessionReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('cmi5.disk'));
    }

    /**
     * cmi5 durations are cumulative since the AU initialised, and a question's
     * duration is that one answer's latency. Adding them up is how a three
     * minute session becomes six and a half.
     */
    public function test_session_duration_is_the_longest_report_not_the_sum_of_them(): void
    {
        [$package, $session] = $this->launched();
        $statements = app(StatementService::class);

        $statements->record($this->auStatement($session, $package, 'initialized'));

        // Two quiz answers, three quarters of a minute of thinking between them.
        $statements->record($this->interaction($session, 'Question one', true, 'PT25S'));
        $statements->record($this->interaction($session, 'Question two', false, 'PT20S'));

        // Then the three end-of-course statements, each carrying the whole
        // session so far rather than the slice since the last one.
        $statements->record($this->auStatement($session, $package, 'completed', [
            'completion' => true, 'duration' => 'PT3M21S',
        ]));
        $statements->record($this->auStatement($session, $package, 'passed', [
            'success' => true, 'score' => ['scaled' => 0.9], 'duration' => 'PT3M22S',
        ]));
        $statements->record($this->auStatement($session, $package, 'terminated', [
            'duration' => 'PT3M25S',
        ]));

        // 205 seconds — not 205 + 202 + 201 + 25 + 20.
        $this->assertSame(205, $session->refresh()->duration_seconds);
    }

    /**
     * The specific failure this was written for: a learner scoring 30% shown as
     * a pass, because the content said so.
     */
    public function test_a_score_below_the_pass_mark_is_recorded_as_a_failure(): void
    {
        [$package, $session] = $this->launched(requiredScore: 0.75);

        app(StatementService::class)->record($this->auStatement($session, $package, 'passed', [
            'success' => true,
            // Reported the way Articulate reports a quiz: raw out of 100, with
            // no scaled value at all. Reading only 'scaled' loses it entirely.
            'score' => ['raw' => 30, 'min' => 0, 'max' => 100],
            'duration' => 'PT3M',
        ]));

        $session->refresh();

        $this->assertSame(0.3, $session->score_scaled);
        $this->assertSame(30.0, $session->score_raw);

        // What the content claimed is kept; what the record says is our own.
        $this->assertSame('passed', $session->au_success);
        $this->assertSame('failed', $session->success);
        $this->assertSame('lms', $session->success_source);
        $this->assertStringContainsString('75%', $session->success_note);
        $this->assertFalse($session->satisfied);
    }

    /**
     * A pass mark applies and the content sent nothing to measure against it.
     * That is not a pass, and it is not a failure either — it is a package that
     * cannot evidence what it asserts.
     */
    public function test_a_pass_with_no_score_is_not_recorded_as_a_pass(): void
    {
        [$package, $session] = $this->launched(requiredScore: 0.75);
        $statements = app(StatementService::class);

        $statements->record($this->auStatement($session, $package, 'completed', ['completion' => true]));
        $statements->record($this->auStatement($session, $package, 'passed', ['success' => true]));

        $session->refresh();

        $this->assertSame('completed', $session->completion);
        $this->assertSame('passed', $session->au_success);
        $this->assertSame('unknown', $session->success);
        $this->assertStringContainsString('no score', $session->success_note);

        // moveOn is Passed, and an unevidenced pass must not carry it.
        $this->assertFalse($session->satisfied);
    }

    /** With no pass mark set, the content's own verdict stands — and says so. */
    public function test_without_a_pass_mark_the_content_decides_and_the_record_names_it(): void
    {
        [$package, $session] = $this->launched(requiredScore: null);

        app(StatementService::class)->record($this->auStatement($session, $package, 'passed', [
            'success' => true,
        ]));

        $session->refresh();

        $this->assertSame('passed', $session->success);
        $this->assertSame('au', $session->success_source);
        $this->assertTrue($session->satisfied);
    }

    public function test_the_report_lists_every_question_with_its_answer(): void
    {
        [$package, $session] = $this->launched();
        $statements = app(StatementService::class);

        $statements->record($this->auStatement($session, $package, 'initialized'));
        $statements->record($this->interaction($session, 'Which components are essential?', true, 'PT12S'));
        $statements->record($this->interaction($session, 'Sequence the lesson correctly', false, 'PT31S'));

        // A retry of the second question. Articulate sends a fresh statement
        // with the attempt number on the end of the id, not a correction.
        $statements->record($this->interaction($session, 'Sequence the lesson correctly', true, 'PT9S', attempt: 1));

        $report = app(SessionReportService::class)->report($session->refresh());

        $this->assertSame(2, $report['questions']['answered']);
        $this->assertSame(2, $report['questions']['correct']);

        $second = $report['questions']['items'][1];

        $this->assertSame('Sequence the lesson correctly', $second['title']);
        $this->assertSame(2, $second['attempts']);
        $this->assertTrue($second['correct']);
        $this->assertSame(9, $second['seconds']);

        // The response arrives as option ids; the definition carries the words.
        $this->assertSame('Videos first', $second['response']);

        // A question's latency never becomes part of the session duration.
        $this->assertSame(0, $session->refresh()->duration_seconds);
    }

    /**
     * Articulate writes the two halves of a choice question in different id
     * spaces, so a naive lookup shows an IRI where the answer should be.
     */
    public function test_a_choice_answer_is_shown_as_words_not_as_an_identifier(): void
    {
        [$package, $session] = $this->launched();

        $statement = $this->interaction($session, 'Which comes first?', true, 'PT8S');

        // The response identifier is hung off the activity by the driver; the
        // choice ids in the same statement are left bare.
        $statement['result']['response'] = $package->au_id.'#a';
        $statement['object']['definition']['correctResponsesPattern'] = [$package->au_id.'#a'];

        app(StatementService::class)->record($statement);

        $items = app(SessionReportService::class)->report($session->refresh())['questions']['items'];

        $this->assertSame('Videos first', $items[0]['response']);
        $this->assertSame('Videos first', $items[0]['correct_response']);
    }

    public function test_the_report_says_which_lesson_the_learner_reached(): void
    {
        [$package, $session] = $this->launched();

        ContentPackageState::create([
            'content_package_id' => $package->id,
            'user_id' => $session->user_id,
            'registration' => $session->registration,
            'state_id' => 'bookmark',
            'document' => 'index.html#/lessons/lessonB',
            'content_type' => 'text/plain',
        ]);

        ContentPackageState::create([
            'content_package_id' => $package->id,
            'user_id' => $session->user_id,
            'registration' => $session->registration,
            'state_id' => 'generic_data',
            'document' => $this->resumeDocument(),
            'content_type' => 'application/json',
        ]);

        $progress = app(SessionReportService::class)->report($session)['progress'];

        $this->assertSame('read', $progress['source']);
        $this->assertSame(57, $progress['percent']);
        $this->assertSame('lessonB', $progress['current']['id']);
        $this->assertSame('Sequencing Videos and Quizzes', $progress['current']['title']);

        // Matched by ordinal: the runtime stores progress against a lesson's
        // index in the course and never against its id.
        $this->assertSame('complete', $progress['lessons'][0]['status']);
        $this->assertSame(100, $progress['lessons'][0]['percent']);
        $this->assertSame(2, $progress['lessons'][0]['blocks_viewed']);

        // Two distinct figures: 40% of the lesson done, 45% of it seen.
        $this->assertSame('in_progress', $progress['lessons'][1]['status']);
        $this->assertSame(40, $progress['lessons'][1]['percent']);
        $this->assertSame(45, $progress['lessons'][1]['percent_viewed']);
        $this->assertSame(1, $progress['lessons'][1]['blocks_viewed']);
        $this->assertTrue($progress['lessons'][1]['current']);
    }

    /**
     * Missing resume state must not render as a learner who did nothing.
     */
    public function test_absent_resume_state_is_unknown_rather_than_not_started(): void
    {
        [, $session] = $this->launched();

        $progress = app(SessionReportService::class)->report($session)['progress'];

        $this->assertSame('absent', $progress['source']);
        $this->assertSame('unknown', $progress['lessons'][0]['status']);

        // And a document we cannot read is a third state again, not the same
        // as having none.
        ContentPackageState::create([
            'content_package_id' => $session->content_package_id,
            'user_id' => $session->user_id,
            'registration' => $session->registration,
            'state_id' => 'generic_data',
            'document' => '{"v":3,"d":[999999]}',
            'content_type' => 'application/json',
        ]);

        $progress = app(SessionReportService::class)->report($session->refresh())['progress'];

        $this->assertSame('unreadable', $progress['source']);
        $this->assertSame('unknown', $progress['lessons'][0]['status']);
    }

    /** The resume document is Articulate's own compressed format. */
    public function test_the_resume_document_decodes(): void
    {
        $decoded = ArticulateSuspendData::decode($this->resumeDocument());

        $this->assertSame(30, $decoded['score']);
        $this->assertSame(57, $decoded['progress']['p']);
        $this->assertSame(1, $decoded['progress']['lessons']['0']['c']);

        // And the normalised view, which is what everything else reads.
        $progress = ArticulateSuspendData::progress($this->resumeDocument());

        $this->assertSame(57, $progress['percent']);
        $this->assertTrue($progress['lessons']['0']['complete']);
        $this->assertSame(40, $progress['lessons']['1']['percent']);

        // The two maps disagree about `v`: a number at lesson level, a flag at
        // item level. Reading a lesson with the item map silently turns "45%
        // seen" into "seen: true" and loses the figure.
        $this->assertSame(45, $progress['lessons']['1']['percent_viewed']);
        $this->assertTrue($progress['lessons']['0']['items']['1']['viewed']);
        $this->assertSame(83.5, $progress['lessons']['0']['items']['1']['video_position']);

        // A quiz lesson keeps its own mark, pass mark and verdict, none of
        // which this package ever sends as a statement.
        $this->assertSame(30.0, $progress['lessons']['6']['score']);
        $this->assertSame(80.0, $progress['lessons']['6']['passing_score']);
        $this->assertFalse($progress['lessons']['6']['passed']);
        $this->assertSame(4, $progress['lessons']['6']['correctly_answered']);

        // Nothing here is evidence, so nothing here may throw.
        $this->assertNull(ArticulateSuspendData::decode('not json'));
        $this->assertNull(ArticulateSuspendData::decode('{"v":3,"d":[999999]}'));
        $this->assertNull(ArticulateSuspendData::decode(null));
        $this->assertNull(ArticulateSuspendData::progress('{"v":3,"d":[999999]}'));
    }

    /**
     * A package that reports on pages viewed rather than on the assessment is
     * a decision someone has to make knowingly, before approval.
     */
    public function test_a_package_that_never_reports_its_quiz_is_flagged_at_upload(): void
    {
        $result = app(PackageIngestService::class)->ingest(
            $this->risePackage(),
            Course::create(['title' => 'M7 Maintenance Practices'])->id,
            User::factory()->create(),
        );

        $warnings = implode("\n", $result['warnings']);

        $this->assertStringContainsString('not on the quiz', $warnings);
        $this->assertStringContainsString('no way to express a failure', $warnings);
        $this->assertStringContainsString('declares no mastery score', $warnings);

        /*
        | The minimal fixture carries no scormcontent/index.html, so the
        | "Only load in LMS" setting is genuinely unknown for it — and unknown
        | must not quietly become "fine". Rise publishes that setting in the
        | content page under one of two names depending on which pipeline the
        | export used, and a package that carries neither has to say so.
        */
        $this->assertStringNotContainsString('run outside an LMS', $warnings);

        // The export settings are kept, because cmi5.xml does not carry them
        // and nothing else on our side can see how the package will report.
        $this->assertNull($result['package']->driver_config['quizId']);
        $this->assertSame('passed-incomplete', $result['package']->driver_config['reporting']);

        // The lesson titles come from <objectives>; the runtime only ever names
        // a lesson by its id.
        $this->assertCount(2, $result['package']->lessons);
        $this->assertSame('lessonA', $result['package']->lessons[0]['short_id']);
    }

    /**
     * The journal is kept verbatim precisely so that a record built by faulty
     * rules can be rebuilt by correct ones.
     */
    public function test_an_attempt_can_be_rebuilt_from_its_statements(): void
    {
        [$package, $session] = $this->launched(requiredScore: 0.75);
        $statements = app(StatementService::class);

        $statements->record($this->auStatement($session, $package, 'completed', [
            'completion' => true, 'duration' => 'PT3M21S',
        ]));
        $statements->record($this->auStatement($session, $package, 'passed', [
            'success' => true, 'score' => ['raw' => 30, 'min' => 0, 'max' => 100], 'duration' => 'PT3M22S',
        ]));

        // A record as the old rules left it: durations added together, and the
        // content's claim taken at face value.
        $session->fill([
            'success' => 'passed',
            'duration_seconds' => 403,
            'satisfied' => true,
            'satisfied_at' => now(),
        ])->save();

        $this->artisan('cmi5:reproject', ['--session' => $session->id])
            ->assertSuccessful();

        $session->refresh();

        $this->assertSame(202, $session->duration_seconds);
        $this->assertSame('failed', $session->success);
        $this->assertFalse($session->satisfied);
        $this->assertNull($session->satisfied_at);

        // Rebuilding a projection must never touch the evidence it was built
        // from, or the next rebuild has less to work with than this one.
        $this->assertSame(3, $session->statements()->count());
    }

    /**
     * The fallback for a package that reports no score of its own: work the
     * mark out of the question statements it did send.
     */
    public function test_a_mark_can_be_derived_from_the_recorded_answers(): void
    {
        [$package, $session] = $this->launched(requiredScore: 0.75, scorePolicy: 'questions');
        $statements = app(StatementService::class);

        $statements->record($this->auStatement($session, $package, 'initialized'));

        // Three of four right.
        $statements->record($this->interaction($session, 'Question one', true, 'PT10S'));
        $statements->record($this->interaction($session, 'Question two', true, 'PT10S'));
        $statements->record($this->interaction($session, 'Question three', true, 'PT10S'));
        $statements->record($this->interaction($session, 'Question four', false, 'PT10S'));

        // A mid-quiz mark would read as a pass off the first correct answer, so
        // nothing is graded until the AU reaches an end-of-course statement.
        $this->assertNull($session->refresh()->score_scaled);

        $statements->record($this->auStatement($session, $package, 'passed', ['success' => true]));

        $session->refresh();

        $this->assertSame(0.75, $session->score_scaled);
        $this->assertSame('derived', $session->score_source);

        // 75% against a 75% pass mark is a pass, and the record says where the
        // number came from.
        $this->assertSame('passed', $session->success);
        $this->assertStringContainsString('worked out from the recorded answers', $session->success_note);
        $this->assertTrue($session->satisfied);
    }

    /** A score the assessment engine graded always beats one we worked out. */
    public function test_a_reported_score_wins_over_a_derived_one(): void
    {
        [$package, $session] = $this->launched(requiredScore: 0.75, scorePolicy: 'questions');
        $statements = app(StatementService::class);

        $statements->record($this->interaction($session, 'Question one', true, 'PT10S'));
        $statements->record($this->interaction($session, 'Question two', true, 'PT10S'));

        $statements->record($this->auStatement($session, $package, 'passed', [
            'success' => true,
            'score' => ['raw' => 30, 'min' => 0, 'max' => 100],
        ]));

        $session->refresh();

        // Not 100%, which is what the two correct answers on their own would say.
        $this->assertSame(0.3, $session->score_scaled);
        $this->assertSame('reported', $session->score_source);
        $this->assertSame('failed', $session->success);
    }

    /** Ungraded questions are recorded but must not be marked. */
    public function test_ungraded_questions_do_not_count_against_the_mark(): void
    {
        [$package, $session] = $this->launched(requiredScore: 0.75, scorePolicy: 'questions');
        $statements = app(StatementService::class);

        $statements->record($this->interaction($session, 'Question one', true, 'PT10S'));

        // A survey item: answered, but with nothing to be right about.
        $statements->record($this->interaction($session, 'How did you find it?', null, 'PT10S'));

        $statements->record($this->auStatement($session, $package, 'terminated', ['duration' => 'PT1M']));

        $session->refresh();

        // One of one graded question, not one of two answered ones.
        $this->assertSame(1.0, $session->score_scaled);

        $report = app(SessionReportService::class)->report($session);
        $this->assertSame(2, $report['questions']['answered']);
        $this->assertSame(1, $report['questions']['graded']);
    }

    /** Questions worth more than a point are weighted as the content says. */
    public function test_question_weighting_is_respected(): void
    {
        [$package, $session] = $this->launched(requiredScore: 0.75, scorePolicy: 'questions');
        $statements = app(StatementService::class);

        $statements->record($this->interaction($session, 'Cheap question', true, 'PT5S', weight: 1));
        $statements->record($this->interaction($session, 'Expensive question', false, 'PT5S', weight: 3));

        $statements->record($this->auStatement($session, $package, 'terminated', ['duration' => 'PT1M']));

        // 1 of 4 points, not 1 of 2 questions.
        $this->assertSame(0.25, $session->refresh()->score_scaled);
    }

    /* ---- fixtures -------------------------------------------------------- */

    /** @return array{0: ContentPackage, 1: ContentPackageSession} */
    private function launched(?float $requiredScore = 0.75, string $scorePolicy = 'reported'): array
    {
        $package = app(PackageIngestService::class)->ingest(
            $this->risePackage(),
            Course::create(['title' => 'M7 Maintenance Practices'])->id,
            User::factory()->create(),
        )['package'];

        $package->fill([
            'status' => 'active',
            'published_at' => now(),
            'required_score' => $requiredScore,
            'score_policy' => $scorePolicy,
        ])->save();

        $launch = app(LaunchService::class)->launch(
            $package->fresh(),
            User::factory()->create(),
            Request::create('/'),
        );

        return [$package->fresh(), $launch['session']];
    }

    /**
     * A stand-in for Rise's cmi5 output, including the export settings Rise
     * writes into its launch page and the objectives it writes into cmi5.xml.
     */
    private function risePackage(): UploadedFile
    {
        $manifest = <<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <courseStructure xmlns="https://w3id.org/xapi/profiles/cmi5/v1/CourseStructure.xsd">
          <course id="http://rise.test/course">
            <title><langstring lang="en">Designing Effective Courses</langstring></title>
          </course>
          <objectives>
            <objective id="http://rise.test/objective/lessonA">
              <title><langstring lang="en">Core Components</langstring></title>
            </objective>
            <objective id="http://rise.test/objective/lessonB">
              <title><langstring lang="en">Sequencing Videos and Quizzes</langstring></title>
            </objective>
          </objectives>
          <au id="http://rise.test/activity" launchMethod="OwnWindow" moveOn="Passed">
            <title><langstring lang="en">Designing Effective Courses</langstring></title>
            <objectives>
              <objective idref="http://rise.test/objective/lessonA" />
              <objective idref="http://rise.test/objective/lessonB" />
            </objectives>
            <url>scormdriver/indexAPI.html</url>
          </au>
        </courseStructure>
        XML;

        $driverConfig = json_encode([
            'coursePackageVersion' => 'zsNPzSRU',
            'lmsTarget' => 'cmi5',
            'quizId' => null,
            'storylineId' => null,
            'completionPercentage' => 100,
            'reporting' => 'passed-incomplete',
        ]);

        $launchPage = <<<HTML
        <!doctype html>
        <html><head>
          <script id="__DRIVER_CONFIG__" type="application/json">
            {$driverConfig}
          </script>
        </head><body></body></html>
        HTML;

        return $this->zip([
            'cmi5.xml' => $manifest,
            'scormdriver/indexAPI.html' => $launchPage,
            'scormcontent/index.html' => '<html></html>',
        ]);
    }

    /** @param array<string,string> $files */
    private function zip(array $files): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'cmi5').'.zip';

        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        foreach ($files as $name => $contents) {
            $zip->addFromString($name, $contents);
        }

        $zip->close();

        return new UploadedFile($path, 'package.zip', 'application/zip', null, true);
    }

    private function auStatement(
        ContentPackageSession $session,
        ContentPackage $package,
        string $verb,
        array $result = [],
    ): array {
        $statement = [
            'id' => (string) Str::uuid(),
            'actor' => $this->actor($session),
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

    /** One quiz question, shaped the way Articulate's runtime reports one. */
    private function interaction(
        ContentPackageSession $session,
        string $question,
        ?bool $correct,
        string $latency,
        int $attempt = 0,
        ?int $weight = null,
    ): array {
        $result = [
            'response' => $correct === true ? 'a' : 'b',
            'duration' => $latency,
        ];

        // An ungraded item — a survey question — sends no success value at all.
        if ($correct !== null) {
            $result['success'] = $correct;
        }

        if ($weight !== null) {
            $result['extensions'] = [
                'http://id.tincanapi.com/extension/cmi-interaction-weighting' => $weight,
            ];
        }

        return [
            'id' => (string) Str::uuid(),
            'actor' => $this->actor($session),
            'verb' => ['id' => config('cmi5.verbs.answered')],
            'object' => [
                'id' => 'Quiz_'.str_replace(' ', '_', $question)."_{$attempt}",
                'objectType' => 'Activity',
                'definition' => [
                    'type' => config('cmi5.interaction_activity_type'),
                    'interactionType' => 'choice',
                    'description' => ['en-US' => $question],
                    'choices' => [
                        ['id' => 'a', 'description' => ['en-US' => 'Videos first']],
                        ['id' => 'b', 'description' => ['en-US' => 'Quizzes first']],
                    ],
                    'correctResponsesPattern' => ['a'],
                ],
            ],
            'result' => $result,
            'context' => [
                'registration' => $session->registration,
                'extensions' => [config('cmi5.iri.session_id') => $session->id],
            ],
            'timestamp' => now()->toIso8601String(),
        ];
    }

    private function actor(ContentPackageSession $session): array
    {
        return [
            'objectType' => 'Agent',
            'account' => [
                'homePage' => rtrim((string) config('cmi5.actor_home_page'), '/'),
                'name' => (string) $session->user_id,
            ],
        ];
    }

    /**
     * A resume document exactly as Articulate stores one.
     *
     * LZW over the JSON, wrapped as {"v":3,"d":[codes]}, and inside it the
     * runtime's own shorthand: lessons keyed by their index in the course,
     * `c` for isComplete, `v` for isViewed, `pv` for percentViewed, and `p`
     * for course completion. Kept verbatim so the decoder is tested against
     * the real encoding rather than against our idea of it — reading it against
     * the wrong shape produces no error at all, only a learner who appears to
     * have done nothing.
     */
    private function resumeDocument(): string
    {
        return '{"v":3,"d":[123,34,99,112,118,34,58,34,118,49,34,44,34,115,99,111,114,101,261,51,48,267,112,'
            .'114,111,103,272,115,115,261,256,112,261,53,55,267,108,101,283,111,110,284,58,256,48,285,257,'
            .'261,49,277,303,48,276,263,306,308,105,301,300,298,309,58,49,125,267,265,315,260,317,267,118,'
            .'287,58,56,51,46,53,125,333,320,301,99,261,308,327,52,308,323,52,53,267,312,315,314,256,323,3'
            .'18,334,34,54,336,303,305,317,307,325,310,267,297,275,277,113,338,277,297,56,308,110,261,52,3'
            .'33,333]}';
    }
}
