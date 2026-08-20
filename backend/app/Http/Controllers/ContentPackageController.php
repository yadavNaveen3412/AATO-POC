<?php

namespace App\Http\Controllers;

use App\Models\ContentPackage;
use App\Models\ContentPackageSession;
use App\Models\Course;
use App\Services\Cmi5\LaunchService;
use App\Services\Cmi5\PackageIngestService;
use App\Services\Cmi5\AttemptOverview;
use App\Services\Cmi5\EngagementReport;
use App\Services\Cmi5\SessionReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ContentPackageController extends Controller
{
    /** Every version ever uploaded for a course, newest first. */
    public function index(Course $course): JsonResponse
    {
        return response()->json(
            ContentPackage::where('course_id', $course->id)
                ->with('uploader:id,name')
                ->orderByDesc('version_number')
                ->get()
        );
    }

    public function show(ContentPackage $package): JsonResponse
    {
        return response()->json($package->load('uploader:id,name', 'course:id,title'));
    }

    /**
     * Upload a published cmi5 package.
     *
     * Always lands as a DRAFT. Uploading never changes what learners see —
     * that takes a second person and a separate call.
     */
    public function store(Request $request, Course $course, PackageIngestService $ingest): JsonResponse
    {
        // When a POST exceeds post_max_size, PHP discards the entire body before
        // the request reaches here — $_FILES and $_POST are both empty while
        // Content-Length says otherwise. Validation would then report "the
        // package field is required", which sends whoever hit it looking in
        // exactly the wrong place.
        if ((int) $request->header('Content-Length') > 0 && $request->allFiles() === [] && $request->post() === []) {
            return response()->json([
                'message' => 'The upload was larger than the server accepts and was discarded before it arrived. '
                    .'Raise post_max_size and upload_max_filesize in php.ini.',
            ], 413);
        }

        $validated = $request->validate([
            'package' => [
                'required',
                'file',
                'max:524288',   // 512 MB, matching docker/php.ini
                'mimetypes:application/zip,application/x-zip-compressed,application/octet-stream',
            ],
            'change_notes' => ['nullable', 'string'],
        ], [
            'package.max' => 'The package is larger than 512 MB.',
            'package.mimetypes' => 'The package must be a .zip. Publish from Articulate as cmi5 and upload the zip it produces.',
            'package.file' => 'The package did not arrive intact — usually the server upload size limit.',
        ]);

        try {
            $result = $ingest->ingest(
                $validated['package'],
                $course->id,
                $request->user(),
                $validated['change_notes'] ?? null,
            );
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'package' => $result['package'],
            'warnings' => $result['warnings'],
        ], 201);
    }

    /**
     * Approve a draft version and make it the one learners get.
     *
     * The uploader cannot approve their own upload. This is the segregation of
     * duties the training organisation is audited against, so it is enforced
     * here rather than left to whoever is holding the capability — a person
     * who happens to hold both still cannot self-approve.
     */
    public function publish(Request $request, ContentPackage $package): JsonResponse
    {
        if ($package->status !== 'draft') {
            return response()->json([
                'message' => 'Only a draft version can be approved.',
            ], 422);
        }

        if ($package->uploaded_by === $request->user()->id) {
            return response()->json([
                'message' => 'The person who uploaded a version cannot approve it. '
                    .'Approval must come from a second reviewer.',
            ], 422);
        }

        // Who approved this, and when, is not written here: content_packages is
        // registered with the database-native audit engine, so the row change
        // and the acting user are captured by triggers rather than by anything
        // this controller remembers to do.
        DB::transaction(function () use ($package) {
            // The outgoing version is superseded, never deleted. Learners
            // part-way through it finish on it, and it stays as the record of
            // what earlier learners actually studied.
            ContentPackage::where('course_id', $package->course_id)
                ->where('status', 'active')
                ->update(['status' => 'superseded']);

            $package->fill([
                'status' => 'active',
                'published_at' => now(),
            ])->save();
        });

        return response()->json($package->fresh());
    }

    /**
     * Open a session and hand back the URL the learner's browser should load.
     *
     * The learner never gets a URL to the content on its own — a launch is an
     * attempt record first, and the URL is what falls out of creating one.
     */
    public function launch(Request $request, ContentPackage $package, LaunchService $launcher): JsonResponse
    {
        try {
            $result = $launcher->launch($package, $request->user(), $request);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'session_id' => $result['session']->id,
            'registration' => $result['session']->registration,
            'launch_url' => $result['launch_url'],
        ]);
    }

    /**
     * Set how this version is graded: the pass mark, and where the mark comes
     * from.
     *
     * Draft only, and deliberately so. Both are part of what gets approved, and
     * changing either on a version learners have already sat would silently
     * re-decide records that were already made.
     *
     * The pass mark is stated as a percentage because that is how a pass mark
     * is written down, and stored scaled because that is what cmi5 puts in
     * LMS.LaunchData, where the content is required to use it in place of its
     * own.
     */
    public function updateGrading(Request $request, ContentPackage $package): JsonResponse
    {
        if ($package->status !== 'draft') {
            return response()->json([
                'message' => 'Grading can only be set while the version is a draft. '
                    .'Once a version is approved, learners have been judged against it.',
            ], 422);
        }

        $validated = $request->validate([
            'required_score_percent' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'score_policy' => ['sometimes', 'in:reported,questions'],
        ]);

        if (array_key_exists('required_score_percent', $validated)) {
            $percent = $validated['required_score_percent'];

            $package->required_score = $percent === null ? null : round($percent / 100, 3);
        }

        if (isset($validated['score_policy'])) {
            $package->score_policy = $validated['score_policy'];
        }

        $package->save();

        return response()->json($package->fresh());
    }

    /** Attempt history for a version — the training record. */
    public function sessions(Request $request, ContentPackage $package, SessionReportService $reports): JsonResponse
    {
        $sessions = $package->sessions()
            ->with('user:id,name')
            ->when(
                $request->query('user_id'),
                fn ($query, $userId) => $query->where('user_id', $userId)
            )
            ->orderByDesc('launched_at')
            ->get();

        $counts = $reports->questionCounts($sessions);

        return response()->json(
            $sessions->map(fn (ContentPackageSession $session) => array_merge(
                $session->toArray(),
                [
                    'elapsed_seconds' => $session->elapsedSeconds(),
                    'duration' => $session->displayDuration(),
                    'questions' => $counts[$session->id] ?? ['answered' => 0, 'correct' => 0],
                ]
            ))
        );
    }

    /**
     * One attempt, in full: every question, the position reached, the timeline.
     *
     * Derived on read from the statement journal rather than stored, so what is
     * shown is always what the evidence currently says.
     */
    public function session(
        ContentPackage $package,
        ContentPackageSession $session,
        SessionReportService $reports,
    ): JsonResponse {
        if ($session->content_package_id !== $package->id) {
            return response()->json(['message' => 'That attempt belongs to a different version.'], 404);
        }

        return response()->json($reports->report($session));
    }

    /**
     * Everything the package sent during one attempt, unsummarised.
     *
     * Separate from the report on purpose. The report is what the attempt
     * amounts to; this is the material it was read from, including the parts
     * this LMS makes no use of and the calls it answered with a 404.
     */
    public function sessionRaw(
        ContentPackage $package,
        ContentPackageSession $session,
        SessionReportService $reports,
    ): JsonResponse {
        if ($session->content_package_id !== $package->id) {
            return response()->json(['message' => 'That attempt belongs to a different version.'], 404);
        }

        return response()->json($reports->raw($session));
    }

    /**
     * Block by block: what the learner opened, answered, retried and skipped,
     * and roughly how long each took.
     *
     * Its own endpoint rather than part of the report, because it is large — a
     * course of a hundred and twenty blocks produces a row for every one of
     * them — and most readings of an attempt never need it.
     */
    public function sessionEngagement(
        ContentPackage $package,
        ContentPackageSession $session,
        EngagementReport $engagement,
    ): JsonResponse {
        if ($session->content_package_id !== $package->id) {
            return response()->json(['message' => 'That attempt belongs to a different version.'], 404);
        }

        return response()->json($engagement->build($session));
    }

    /**
     * The attempt at the level a training officer asks about: finished or not,
     * where the time went, how often they came back, and what they put for
     * each question.
     */
    public function sessionOverview(
        ContentPackage $package,
        ContentPackageSession $session,
        AttemptOverview $overview,
    ): JsonResponse {
        if ($session->content_package_id !== $package->id) {
            return response()->json(['message' => 'That attempt belongs to a different version.'], 404);
        }

        return response()->json($overview->build($session));
    }
}
