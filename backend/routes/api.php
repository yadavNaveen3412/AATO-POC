<?php

use App\Http\Controllers\AuditController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\ExamController;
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

});

Route::get('/slack/callback', [SlackOAuthController::class, 'callback']);