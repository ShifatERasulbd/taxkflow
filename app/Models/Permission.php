<?php

namespace App\Models;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Permission extends Model
{
    use HasFactory, SoftDeletes, LogsActivity;

    /**
     * Page-based access: one entry per sidebar page, in sidebar order. The key is the permission
     * category and each action gives the slug "{action}-{category}" (e.g. read-my-tasks). The Roles
     * screen shows exactly these, grouped by `section`, and the API, the sidebar and the page routes
     * check them (routes/web.php, resources/js/lib/pageAccess.js). Rows for an action are added by
     * the 2026_11_17_000000_add_page_permissions migration.
     *
     * Anything else in the permissions table (the old inventory app's products, racks, ...) does
     * nothing here, so the Roles screens neither show nor change it. To add a page: add it here, add
     * its rows in a migration, and guard its routes and its entry in pageAccess.js.
     *
     * Organization is not listed: it is super-admin only (routes/web.php), so no role can be given it.
     */
    public const PAGES = [
        'chat' => [
            'section' => 'Messages',
            'label' => 'Chat',
            'hint' => 'Use Chat: open their chats, read and reply. Start Chats: a chat with one person. Create Groups: make groups, rename them and add people. Always with the people of their own company only.',
            'actions' => ['read' => 'Use Chat', 'create' => 'Start Chats', 'group' => 'Create Groups'],
        ],
        'overview' => [
            'section' => 'Task Management',
            'label' => 'Overview',
            'actions' => ['read' => 'View'],
        ],
        'my-tasks' => [
            'section' => 'Task Management',
            'label' => 'My Tasks',
            'hint' => 'The tasks assigned to them. Update Status lets them move cards on the board.',
            'actions' => ['read' => 'View', 'update' => 'Update Status'],
        ],
        'task' => [
            'section' => 'Task Management',
            'label' => 'Create Task',
            'hint' => 'Create: tasks for themselves. Assign to Others: give tasks to other people or add them to a project.',
            'actions' => ['create' => 'Create', 'assign' => 'Assign to Others'],
        ],
        'calendar' => [
            'section' => 'Task Management',
            'label' => 'Calendar',
            'actions' => ['read' => 'View'],
        ],
        'projects' => [
            'section' => 'Task Management',
            'label' => 'Projects',
            'hint' => "Includes each project's Planning page.",
            'actions' => ['create' => 'Create', 'read' => 'Read', 'update' => 'Update', 'delete' => 'Delete'],
        ],
        'recurring-tasks' => [
            'section' => 'Task Management',
            'label' => 'Recurring Tasks',
            'hint' => 'View Own: the ones assigned to or set up by them. Pause / Resume and Delete work on any they can see (their own always).',
            'actions' => ['read' => 'View Own', 'read-all' => 'View All', 'update' => 'Pause / Resume', 'delete' => 'Delete'],
        ],
        'departments' => [
            'section' => 'Your Company',
            'label' => 'Departments',
            'hint' => "Their own company's departments only.",
            'actions' => ['create' => 'Create', 'read' => 'Read', 'update' => 'Update', 'delete' => 'Delete'],
        ],
        'team' => [
            'section' => 'Your Company',
            'label' => 'My Team',
            'hint' => "The users of their own company. They can't change the owner, or anyone with access they don't have. A company's owner always has all of these.",
            'actions' => ['create' => 'Add Users', 'read' => 'View', 'update' => 'Edit Users', 'delete' => 'Remove Users'],
        ],
        'update-timings' => [
            'section' => 'Your Company',
            'label' => 'Update Timing',
            'hint' => "Their own company's update timings only; every company has its own.",
            'actions' => ['create' => 'Create', 'read' => 'Read', 'update' => 'Update', 'delete' => 'Delete'],
        ],
        'users' => [
            'section' => 'Administration',
            'label' => 'Users',
            'actions' => ['create' => 'Create', 'read' => 'Read', 'update' => 'Update', 'delete' => 'Delete'],
        ],
        'roles' => [
            'section' => 'Administration',
            'label' => 'Roles',
            'hint' => "Their own company's roles: tag each with a department and the people who hold it. They can only give access they have themselves.",
            'actions' => ['create' => 'Create', 'read' => 'Read', 'update' => 'Update', 'delete' => 'Delete'],
        ],
        'ai-assistant' => [
            'section' => 'AI Tools',
            'label' => 'AI Assistant',
            'hint' => 'Ask common TaxkFlow questions in a built-in chat. Answers use fixed local rules and do not call an AI model or an outside service.',
            'actions' => ['read' => 'Use AI Assistant'],
        ],
    ];

    /**
     * What every member of a company has without any role: the Task Management pages, for their own work
     * (Projects: only looking at their company's). Roles add to these (User::permission_slugs).
     */
    public const COMPANY_DEFAULTS = [
        'read-overview',
        'read-my-tasks',
        'update-my-tasks',
        'create-task',
        'read-calendar',
        'read-projects',
        'read-recurring-tasks',
    ];

    protected $fillable = [
        'name',
        'slug',
        'category',
    ];

    /** The permission categories this app enforces: one per page in PAGES. */
    public static function appCategories(): array
    {
        return array_keys(self::PAGES);
    }

    /** Every page permission as slug => [category, action, label], in sidebar order. */
    public static function pageSlugs(): array
    {
        $slugs = [];
        foreach (self::PAGES as $category => $page) {
            foreach ($page['actions'] as $action => $label) {
                $slugs["{$action}-{$category}"] = ['category' => $category, 'action' => $action, 'label' => $label];
            }
        }

        return $slugs;
    }

    /** Only the page permissions listed in PAGES. */
    public function scopeInApp(Builder $query): Builder
    {
        return $query->whereIn($query->qualifyColumn('slug'), array_keys(self::pageSlugs()));
    }

    /** Everything the Roles screens leave alone (old inventory-app permissions). */
    public function scopeNotInApp(Builder $query): Builder
    {
        return $query->whereNotIn($query->qualifyColumn('slug'), array_keys(self::pageSlugs()));
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'permission_role');
    }

    /** Users given this permission directly (on top of their roles) */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'permission_user')->withTimestamps();
    }

    /**
     * Get permissions grouped by category
     */
    public static function groupedByCategory()
    {
        return self::all()->groupBy('category');
    }

    /**
     * Get all unique categories
     */
    public static function categories()
    {
        return self::distinct('category')->pluck('category')->sort();
    }

     public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('permission')
          ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}





