<?php

use App\Http\Controllers\AssistantLearningController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ChatAttachmentController;
use App\Http\Controllers\ChatCallController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\ChatMessageController;
use App\Http\Controllers\ChatWritingController;
use App\Http\Controllers\LocalAssistantController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectTaskController;
use App\Http\Controllers\RecurringTaskController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SubtaskController;
use App\Http\Controllers\TaskAttachmentController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\UpdateTimingController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WorkUpdateController;
use App\Http\Controllers\OrganizationController;
use App\Http\Controllers\OnlineTimeController;
use App\Http\Controllers\AiAssistantController;
use Illuminate\Support\Facades\Route;

// Public pages; they must stay above the auth-only SPA catch-all at the bottom.
// The home page is the app's website, a plain Blade page (no React); signing in is on /login.
Route::view('/', 'landing')->name('home');

// Named "login": Laravel sends guests who open an auth-only page here, and the new-account email links to it
Route::get('/login', function () {
    return view('app');
})->name('login');

Route::get('/register', function () {
    return view('app');
})->name('register');

Route::prefix('api')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:6,1');
    Route::get('/session', [UserController::class, 'session']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/user', [UserController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::put('/profile', [ProfileController::class, 'update']);

        // Online time per day: the app sends a heartbeat every minute while the user is using it (OnlineTimeTracker)
        Route::get('/online-time', [OnlineTimeController::class, 'index']);
        Route::post('/online-time/heartbeat', [OnlineTimeController::class, 'heartbeat'])->middleware('throttle:30,1');

        // My Team; TeamController allows the company's owner and members holding the team permissions
        Route::get('/team', [TeamController::class, 'index']);
        // A member's tasks and online time (login sessions), as on All Tasks → a person
        Route::get('/team/{member}/tasks', [TeamController::class, 'tasks'])->whereNumber('member');
        Route::get('/team/{member}/online-time', [TeamController::class, 'onlineTime'])->whereNumber('member');
        Route::get('/team/{member}/updates', [TeamController::class, 'updates'])->whereNumber('member');

        // Chat: direct and group chats with the people of one's own company (ChatService::contacts). Needs read-chat
        // (Roles → Chat → Use Chat); starting chats and groups is checked by ChatController (create-chat / group-chat).
        Route::prefix('chat')->middleware('permission:read-chat')->group(function () {
            Route::get('/contacts', [ChatController::class, 'contacts']);
            Route::get('/unread', [ChatController::class, 'unread']);
            Route::get('/conversations', [ChatController::class, 'index']);
            Route::post('/conversations', [ChatController::class, 'store'])->middleware('throttle:30,1');
            Route::get('/conversations/{conversation}', [ChatController::class, 'show'])->whereNumber('conversation');
            // Calls: once started, for everyone in the call, who needn't be in the chat (ChatCallController)
            Route::get('/calls/events', [ChatCallController::class, 'events']);
            Route::post('/conversations/{conversation}/call', [ChatCallController::class, 'start'])->whereNumber('conversation');
            Route::get('/conversations/{conversation}/call', [ChatCallController::class, 'status'])->whereNumber('conversation');
            Route::post('/conversations/{conversation}/call/people', [ChatCallController::class, 'addPeople'])->whereNumber('conversation');
            Route::post('/conversations/{conversation}/call/signal', [ChatCallController::class, 'signal'])->whereNumber('conversation');
            Route::patch('/conversations/{conversation}', [ChatController::class, 'update'])->whereNumber('conversation');
            Route::post('/conversations/{conversation}/participants', [ChatController::class, 'addParticipants'])->whereNumber('conversation');
            Route::delete('/conversations/{conversation}/participants/{user}', [ChatController::class, 'removeParticipant'])
                ->whereNumber(['conversation', 'user']);

            Route::get('/conversations/{conversation}/messages', [ChatMessageController::class, 'index'])->whereNumber('conversation');
            Route::post('/conversations/{conversation}/messages', [ChatMessageController::class, 'store'])
                ->whereNumber('conversation')
                ->middleware('throttle:120,1');
            Route::post('/conversations/{conversation}/read', [ChatMessageController::class, 'read'])->whereNumber('conversation');
            // Intelligence: a topic → a professional message (or a draft, improved), written inside the app
            Route::post('/conversations/{conversation}/compose', [ChatWritingController::class, 'compose'])
                ->whereNumber('conversation')
                ->middleware('throttle:60,1');
            // Whether its on-device AI model is ready (and loads it): asked when the Intelligence panel opens
            Route::post('/intelligence/status', [ChatWritingController::class, 'status'])->middleware('throttle:30,1');
            Route::patch('/messages/{message}', [ChatMessageController::class, 'update'])->whereNumber('message');
            Route::delete('/messages/{message}', [ChatMessageController::class, 'destroy'])->whereNumber('message');
            Route::post('/messages/{message}/reactions', [ChatMessageController::class, 'react'])
                ->whereNumber('message')
                ->middleware('throttle:120,1');
            // A chat file or image, for the chat's participants only
            Route::get('/attachments/{attachment}', [ChatAttachmentController::class, 'show'])->whereNumber('attachment');
        });

        // AI Assistant: approved answers, the local model, or the help rules (AssistantAnswerer)
        Route::prefix('ai')->middleware('permission:read-ai-assistant')->group(function () {
            Route::post('/chat', LocalAssistantController::class)->middleware('throttle:60,1');
            Route::post('/chat/{question}/feedback', [AssistantLearningController::class, 'feedback'])
                ->whereNumber('question')
                ->middleware('throttle:60,1');
            // A picture drawn for the chat: how far it got (asked every few seconds until it is ready), then its file
            Route::get('/images/{image}', [AiAssistantController::class, 'show'])
                ->whereNumber('image')
                ->middleware('throttle:120,1');
            Route::get('/images/{image}/file', [AiAssistantController::class, 'file'])->whereNumber('image');
        });

        // AI Assistant's knowledge: reviewers write and approve answers (super admin for now)
        Route::prefix('ai/knowledge')->middleware('super-admin')->group(function () {
            Route::get('/', [AssistantLearningController::class, 'index']);
            Route::post('/', [AssistantLearningController::class, 'store']);
            Route::put('/{entry}', [AssistantLearningController::class, 'update'])->whereNumber('entry');
            Route::delete('/{entry}', [AssistantLearningController::class, 'destroy'])->whereNumber('entry');
        });

        // Work updates every Update Timing interval: the signed-in user's prompt (WorkUpdatePrompt.jsx)
        Route::get('/work-updates/status', [WorkUpdateController::class, 'status']);
        Route::post('/work-updates', [WorkUpdateController::class, 'store'])->middleware('throttle:30,1');
        Route::post('/team', [TeamController::class, 'store'])->middleware('throttle:30,1');
        Route::put('/team/{member}', [TeamController::class, 'update'])->whereNumber('member');
        Route::delete('/team/{member}', [TeamController::class, 'destroy'])->whereNumber('member');

        // Organizations: super admin only (a company's own users are managed on My Team)
        Route::middleware('super-admin')->group(function () {
            Route::apiResource('organization', OrganizationController::class);
            Route::get('organization/{organization}/details', [OrganizationController::class, 'details']);
            Route::put('organization/{organization}/owner', [OrganizationController::class, 'changeOwner']);
        });

        // Update Timing: each company's own (UpdateTimingController); the update-timings permissions are given on Roles
        Route::apiResource('/update-timings', UpdateTimingController::class)
            ->whereNumber('update_timing')
            ->middleware('resource.permission:update-timings');

        // Departments (User Access)
        Route::get('/departments/users', [DepartmentController::class, 'assignableUsers'])->middleware('resource.permission:departments');
        Route::patch('/departments/{department}/status', [DepartmentController::class, 'updateStatus'])->whereNumber('department')->middleware('resource.permission:departments');
        Route::apiResource('/departments', DepartmentController::class)->whereNumber('department')->middleware('resource.permission:departments');

        Route::middleware('resource.permission:projects')->group(function () {
            Route::get('/projects/overview', [ProjectController::class, 'overview']);
            Route::get('/projects/milestones', [ProjectController::class, 'milestones']);
            Route::get('/projects/organizations', [ProjectController::class, 'organizations']);
            Route::get('/projects/task-options', [ProjectTaskController::class, 'options']);
            Route::apiResource('/projects', ProjectController::class);
            Route::put('/projects/{project}/tasks/reorder', [ProjectTaskController::class, 'reorder'])
                ->whereNumber('project');
            Route::patch('/projects/{project}/tasks/{task}/status', [ProjectTaskController::class, 'updateStatus'])
                ->whereNumber(['project', 'task'])
                ->scopeBindings();
            Route::apiResource('projects.tasks', ProjectTaskController::class)
                ->whereNumber(['project', 'task'])
                ->scoped();
        });

        // Administration → Roles / Users: page-based permissions (Permission::PAGES). Users/RoleController
        // keep the Super Admin role and super-admin accounts out of reach of everyone else.
        Route::get('/permissions', [PermissionController::class, 'index'])
            ->middleware('permission:read-roles,create-roles,update-roles');
        // also the Users form's "Extra Page Access" checkboxes
        Route::get('/permissions/by-category', [RoleController::class, 'getPermissionsByCategory'])
            ->middleware('permission:read-roles,create-roles,update-roles,create-users,update-users');
        // The role form's company, department and people pickers (a company's members only see their own company)
        Route::get('/roles/form-options', [RoleController::class, 'formOptions'])
            ->middleware('permission:create-roles,update-roles');
        Route::apiResource('/roles', RoleController::class)->whereNumber('role')->middleware('resource.permission:roles');
        Route::get('/users/role-options', [UserController::class, 'roleOptions'])
            ->middleware('permission:create-users,update-users');
        Route::apiResource('/users', UserController::class)->whereNumber('user')->middleware('resource.permission:users');
        Route::get('users/organization-options', [UserController::class, 'organizationOptions']);

        Route::middleware('super-admin')->group(function () {
            Route::post('/projects/{id}/restore', [ProjectController::class, 'restore'])->whereNumber('id');
            Route::delete('/projects/{id}/force', [ProjectController::class, 'forceDelete'])->whereNumber('id');
        });

        // Task Management → My Tasks
        Route::get('/my-tasks', [TaskController::class, 'mine'])->middleware('permission:read-my-tasks');
        Route::patch('/my-tasks/{task}/status', [TaskController::class, 'updateMyStatus'])
            ->whereNumber('task')
            ->middleware('permission:update-my-tasks');

        // Task Management → All Tasks (super admin only): companies → a company's projects and people → one person's tasks
        Route::middleware('super-admin')->prefix('all-task')->group(function () {
            Route::get('/', [TaskController::class, 'index']);
            // {company}: an organization's id, or "none" for the staff and projects outside every company
            Route::get('/companies/{company}', [TaskController::class, 'company'])->where('company', '[0-9]+|none');
            Route::get('/users/{user}', [TaskController::class, 'userTasks'])->whereNumber('user');
            // The person's online time per day and login sessions (OnlineTimeTracker)
            Route::get('/users/{user}/online-time', [OnlineTimeController::class, 'forUser'])->whereNumber('user');
            // The work updates they gave at their company's Update Timing
            Route::get('/users/{user}/updates', [WorkUpdateController::class, 'forUser'])->whereNumber('user');
        });

        // Task Management → Overview and Calendar (both are built from the same task list)
        Route::get('/tasks/calendar', [TaskController::class, 'calendar'])->middleware('permission:read-overview,read-calendar');
        // Calendar: recurring tasks' repeat dates whose copy isn't added yet
        Route::get('/tasks/calendar/scheduled', [TaskController::class, 'scheduled'])->middleware('permission:read-calendar');

        // Task Management → Create Task (assign-task adds giving tasks to others; see TaskController)
        Route::get('/tasks/options', [TaskController::class, 'options'])->middleware('permission:create-task');
        Route::post('/tasks', [TaskController::class, 'store'])->middleware('permission:create-task');

        // Task Management → Edit / delete a task: its creator, its company's admins, or a super admin (checked by TaskController / ProjectTaskRequest)
        Route::get('/tasks/{task}', [TaskController::class, 'show'])->whereNumber('task');
        Route::put('/tasks/{task}', [TaskController::class, 'update'])->whereNumber('task');
        Route::delete('/tasks/{task}', [TaskController::class, 'destroy'])->whereNumber('task');

        // Split into sub-tasks (the app's SubtaskPlanner suggests, the user reviews, then they're saved):
        // who may is checked by SubtaskController (ProjectTask::canBeSplitBy).
        Route::post('/tasks/{task}/subtasks/suggest', [SubtaskController::class, 'suggest'])->whereNumber('task')->middleware('throttle:60,1');
        Route::post('/tasks/{task}/subtasks', [SubtaskController::class, 'store'])->whereNumber('task');
        Route::put('/tasks/{task}/subtasks/order', [SubtaskController::class, 'reorder'])->whereNumber('task');

        // Files and links on a finished task or sub-task; who may is checked by TaskAttachmentController
        Route::post('/tasks/{task}/attachments', [TaskAttachmentController::class, 'store'])->whereNumber('task')->middleware('throttle:60,1');
        Route::get('/task-attachments/{attachment}', [TaskAttachmentController::class, 'show'])->whereNumber('attachment');
        Route::delete('/task-attachments/{attachment}', [TaskAttachmentController::class, 'destroy'])->whereNumber('attachment');

        // Task Management → Recurring Tasks
        Route::get('/recurring-tasks', [RecurringTaskController::class, 'index'])
            ->middleware('permission:read-recurring-tasks,read-all-recurring-tasks');
        Route::patch('/recurring-tasks/{recurringTask}/status', [RecurringTaskController::class, 'updateStatus'])
            ->whereNumber('recurringTask')
            ->middleware('permission:read-recurring-tasks,read-all-recurring-tasks');
        Route::delete('/recurring-tasks/{recurringTask}', [RecurringTaskController::class, 'destroy'])
            ->whereNumber('recurringTask')
            ->middleware('permission:read-recurring-tasks,read-all-recurring-tasks');
    });
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/{path}', function () {
        return view('app');
    })->where('path', '^(?!api\/).*$');
});
