<?php

use App\Http\Controllers\AuditController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\Cmi5RuntimeController;
use App\Http\Controllers\ContentPackageController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\ExamController;
use App\Http\Controllers\ScormRuntimeController;
use App\Http\Controllers\SlackOAuthController;
use App\Services\PermissionResolverService;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\AuthController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\RoleController;
use App\Models\User;
use App\Models\Role;
use App\Models\Permission;
use App\Models\Workflow;

Route::get('/test', function () {
    return response()->json([
        'message' => 'API working',
    ]);
});

Route::post('/login', [AuthController::class, 'login']);

/*
|--------------------------------------------------------------------------
| Authenticated Routes
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'audit.user'])->group(function () {

    /*
    |--------------------------------------------------------------------------
    | Auth Routes
    |--------------------------------------------------------------------------
    */
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);



    /*
    |--------------------------------------------------------------------------
    | Admin Routes
    |--------------------------------------------------------------------------
    */
    Route::middleware('admin')->group(function () {

        // _____________ Users ______________________________________
        Route::get('/users', fn() => response()->json(User::with(['roles', 'permissionOverrides'])->get())); //list users with roles and direct permissions
        Route::get('/users/{user}/effective-permissions', fn(User $user, PermissionResolverService $resolver) => response()->json($resolver->resolve($user))); //get effective permissions for user (combines role-based and direct permissions)
        Route::post('/users', [UserController::class, 'store']); //create user
        Route::patch('/users/{user}', [UserController::class, 'update']); //edit user
        Route::delete('/users/{user}', [UserController::class, 'destroy']); //delete user
        Route::put('/users/{user}/permission-overrides', [UserController::class, 'permissionOverrides']); // grant and revoke permissions from users


        // Route::post('/users/{user}/roles', [UserController::class, 'assignRole']); //assign role to user
        // Route::delete('/users/{user}/roles/{role}', [UserController::class, 'removeRole']); //remove role from user
        // Route::post('/users/{user}/permissions/grant', [UserController::class, 'grantPermission']); //grant direct permission to user
        // Route::post('/users/{user}/permissions/revoke', [UserController::class, 'revokePermission']); //revoke direct permission from user

        // _____________ Roles ______________________________________
        Route::get('/roles', [RoleController::class, 'index']);//list roles with permissions and workflow stages
        Route::post('/roles', [RoleController::class, 'store']);
        Route::patch('/roles/{role}', [RoleController::class, 'update']);
        Route::delete('/roles/{role}', [RoleController::class, 'destroy']);
        Route::get('/roles/{role}', fn(Role $role) => response()->json($role->load(['permissions', 'workflowStages', 'combiableRoles']))); //get role details with permissions and workflow stages

        // Route::put('/roles/{role}/combinations', [RoleController::class, 'updateCombinations']); //update combinable roles
        // Route::put('/roles/{role}/workflow-stages', [RoleController::class, 'updateWorkflowStages']); //update workflow stage assignments


        Route::get('/permissions', fn() => response()->json(Permission::all())); //list all permissions

        Route::get('/workflows', fn() => response()->json(Workflow::with('stages.roles')->get())); //list workflows with stages and assigned roles


        // _____________ Audit Controls ______________________________________
        Route::get('/audit/status', [AuditController::class, 'status']);    // GET  /audit/status?tables[]=users
        Route::post('/audit/toggle', [AuditController::class, 'toggle']);   // POST /audit/toggle  { tables, enabled }
    });


    /*
    |--------------------------------------------------------------------------
    | Courses Routes
    |--------------------------------------------------------------------------
    */
    Route::get('/courses', [CourseController::class, 'index'])
        ->middleware('permission:courses,view');

    // View single course
    Route::get('/courses/{course}', [CourseController::class, 'show'])
        ->middleware('permission:courses,view');

    // Create course
    Route::post('/courses', [CourseController::class, 'store'])
        ->middleware('permission:courses,create');

    // Edit course
    Route::put('/courses/{course}', [CourseController::class, 'update'])
        ->middleware('permission:courses,edit');

    // Delete course
    Route::delete('/courses/{course}', [CourseController::class, 'destroy'])
        ->middleware('permission:courses,delete');


    /*
    |--------------------------------------------------------------------------
    | Exams Routes
    |--------------------------------------------------------------------------
    */
    Route::get('/exams', [ExamController::class, 'index'])
        ->middleware('permission:exams,view');

    Route::get('/exams/{exam}', [ExamController::class, 'show'])
        ->middleware('permission:exams,view');

    Route::post('/exams', [ExamController::class, 'store'])
        ->middleware('permission:exams,create');

    Route::put('/exams/{exam}', [ExamController::class, 'update'])
        ->middleware('permission:exams,edit');

    Route::delete('/exams/{exam}', [ExamController::class, 'destroy'])
        ->middleware('permission:exams,delete');


    /*
    |--------------------------------------------------------------------------
    | Finance Routes
    |--------------------------------------------------------------------------
    */
    Route::middleware('permission:finance,view')->group(fn() => Route::get('/finances', fn() => response()->json(['message' => 'Finance View Data'])));
    Route::middleware('permission:finance,export')->group(fn() => Route::get('/finances/export', fn() => response()->json(['message' => 'Finance Export Data'])));


    /*
    |--------------------------------------------------------------------------
    | Workflow Routes
    |--------------------------------------------------------------------------
    */
    Route::post('/attendance-signoff/{learner}/instructor-sign', fn($learner) => response()->json(['message' => "Attendance signed for learner {$learner}"]))->middleware(['auth:sanctum', 'workflow:attendance-signoff,instructor-sign']);
    Route::post('/certificate-issuance/{learner}/quality-review', fn($learner) => response()->json(['message' => "Certificate reviewed for learner {$learner}"]))->middleware(['auth:sanctum', 'workflow:certificate-issuance,quality-review']);

    /*--------------------------------------------------------------------------
    | Slack Auth Routes
    |-------------------------------------------------------------------------*/

    Route::get('/slack/connect', [SlackOAuthController::class, 'connect']);
    Route::get('/slack/status', [SlackOAuthController::class, 'status']);
    Route::get('/slack/auth-test', [SlackOAuthController::class, 'authTest']);

    /*
    |--------------------------------------------------------------------------
    | Slack Messaging
    |--------------------------------------------------------------------------
    */

    Route::post('/chat/private', [ChatController::class, 'sendPrivateMessage']);

    Route::get('/chat/channels', [ChatController::class, 'channels']);

    Route::post('/chat/channels', [ChatController::class, 'createChannel']);

    Route::post('/chat/channels/{channel}/members', [ChatController::class, 'inviteMembers']);

    Route::post('/chat/channels/{channel}/messages', [ChatController::class, 'sendChannelMessage']);

    Route::get('/chat/channels/{channel}/messages', [ChatController::class, 'channelMessages']);

    /*
    |--------------------------------------------------------------------------
    | Course Content — Articulate cmi5 packages
    |--------------------------------------------------------------------------
    |
    | upload and approve are separate capabilities because they are separate
    | authorities. Uploading a version changes nothing a learner sees;
    | approving one is what puts content in front of a student, and it is the
    | act an auditor traces.
    */

    Route::get('/courses/{course}/packages', [ContentPackageController::class, 'index'])
        ->middleware('permission:content,view');

    // Lands as a draft. Never replaces the version currently in use.
    Route::post('/courses/{course}/packages', [ContentPackageController::class, 'store'])
        ->middleware('permission:content,upload');

    Route::get('/packages/{package}', [ContentPackageController::class, 'show'])
        ->middleware('permission:content,view');

    Route::post('/packages/{package}/publish', [ContentPackageController::class, 'publish'])
        ->middleware('permission:content,approve');

    Route::post('/packages/{package}/launch', [ContentPackageController::class, 'launch'])
        ->middleware('permission:content,view');

    Route::get('/packages/{package}/sessions', [ContentPackageController::class, 'sessions'])
        ->middleware('permission:content,view');

    // One attempt in full — questions, position, timeline.
    Route::get('/packages/{package}/sessions/{session}', [ContentPackageController::class, 'session'])
        ->middleware('permission:content,view');

    // The same attempt, unsummarised: every statement, state document, agent
    // profile and HTTP call the package made, as it was made.
    Route::get('/packages/{package}/sessions/{session}/raw', [ContentPackageController::class, 'sessionRaw'])
        ->middleware('permission:content,view');

    // Block by block: opened, answered, retried, skipped, and how long each took.
    Route::get('/packages/{package}/sessions/{session}/engagement', [ContentPackageController::class, 'sessionEngagement'])
        ->middleware('permission:content,view');

    // The same attempt at reading level: progress, time per slide, the answers.
    Route::get('/packages/{package}/sessions/{session}/overview', [ContentPackageController::class, 'sessionOverview'])
        ->middleware('permission:content,view');

    /*
    | The pass mark and where the mark comes from are approval decisions, not
    | upload details: they are the standard the organisation applies, and the
    | person who wrote the content is not the person who gets to set the bar it
    | clears.
    */
    Route::patch('/packages/{package}/grading', [ContentPackageController::class, 'updateGrading'])
        ->middleware('permission:content,approve');

});

Route::get('/slack/callback', [SlackOAuthController::class, 'callback']);

/*
|--------------------------------------------------------------------------
| cmi5 runtime
|--------------------------------------------------------------------------
|
| Called by the published Articulate package running in the learner's browser,
| not by our frontend — which is why these sit outside the Sanctum group. The
| content authenticates with a token scoped to one launch and never sees the
| learner's own credentials.
|
| This is the concrete payoff of choosing cmi5 over SCORM: SCORM content has to
| reach window.parent.API and therefore has to share an origin with the
| application, whereas these are ordinary HTTP calls that work from an isolated
| content host.
*/

Route::prefix('cmi5')->middleware('cmi5.trace')->group(function () {

    Route::get('/lrs/about', [Cmi5RuntimeController::class, 'about']);

    // Single-use: spends the launch token for the session credential.
    Route::match(['get', 'post'], '/fetch', [Cmi5RuntimeController::class, 'fetch']);

    Route::middleware('cmi5.token')->prefix('lrs')->group(function () {
        Route::post('/statements', [Cmi5RuntimeController::class, 'storeStatements']);
        Route::put('/statements', [Cmi5RuntimeController::class, 'putStatement']);
        Route::get('/statements', [Cmi5RuntimeController::class, 'indexStatements']);

        /*
        | What the LRS knows an activity to be. Articulate asks once at startup
        | and stamps the answer onto every statement it sends afterwards, so
        | answering it is what puts the course's name in the journal instead of
        | only its identifier.
        */
        Route::get('/activities', [Cmi5RuntimeController::class, 'showActivity']);

        Route::get('/activities/state', [Cmi5RuntimeController::class, 'showState']);
        Route::match(['put', 'post'], '/activities/state', [Cmi5RuntimeController::class, 'putState']);
        Route::delete('/activities/state', [Cmi5RuntimeController::class, 'deleteState']);

        /*
        | Learner preferences — audio, volume, playback speed, captions,
        | language. cmi5 scopes them to the person rather than to a course,
        | which is why they live in the Agent Profile resource and not in state.
        |
        | Without these routes Articulate's calls 404 and every preference the
        | learner sets is thrown away at the end of the session.
        */
        Route::get('/agents/profile', [Cmi5RuntimeController::class, 'showAgentProfile']);
        Route::match(['put', 'post'], '/agents/profile', [Cmi5RuntimeController::class, 'putAgentProfile']);
        Route::delete('/agents/profile', [Cmi5RuntimeController::class, 'deleteAgentProfile']);
    });

    /*
    | Everything else the content asks for.
    |
    | Registered last, so it only catches what nothing above matched. It exists
    | to make the gap visible: without it a call to an unimplemented endpoint
    | disappears into the framework's 404 handler and the package looks like it
    | never made it. Recorded as unhandled, and listed in the attempt's raw
    | feed as something Articulate wanted and did not get.
    */
    Route::any('/{path}', [Cmi5RuntimeController::class, 'unhandled'])->where('path', '.*');
});

/*
|--------------------------------------------------------------------------
| SCORM runtime
|--------------------------------------------------------------------------
|
| Called by the player page, not by the content — SCORM content has no idea an
| HTTP API exists. It reads and writes an in-memory data model, and the player
| flushes that here in batches, because SCORM's own API is synchronous and
| cannot wait on a request.
|
| Outside Sanctum for the same reason as the cmi5 endpoints: the caller holds a
| credential scoped to one attempt and never the learner's own session.
*/
Route::prefix('scorm')->middleware('scorm.token')->group(function () {
    Route::get('/state', [ScormRuntimeController::class, 'state']);
    Route::post('/initialize', [ScormRuntimeController::class, 'initialize']);
    Route::post('/set', [ScormRuntimeController::class, 'store']);
    Route::post('/commit', [ScormRuntimeController::class, 'commit']);
    Route::post('/terminate', [ScormRuntimeController::class, 'terminate']);
});
