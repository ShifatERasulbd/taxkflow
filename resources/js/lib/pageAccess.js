/**
 * Page-based access: which permission opens each sidebar page. A user may open a page when they hold
 * ANY of its slugs (a super admin may open everything). Mirrors Permission::PAGES in
 * app/Models/Permission.php and the route guards in routes/web.php; the API enforces the same rules,
 * this only keeps people away from pages that would answer 403.
 */
export const PAGE_ACCESS = {
    // Roles → Chat → Use Chat (Start Chats / Create Groups are checked on the page and by ChatController)
    '/chat': ['read-chat'],
    '/task/overview': ['read-overview'],
    '/task/my-tasks': ['read-my-tasks'],
    '/task/tasks/add': ['create-task'],
    '/task/calendar': ['read-calendar'],
    '/task/projects': ['read-projects'],
    '/task/recurring-tasks': ['read-recurring-tasks', 'read-all-recurring-tasks'],
    '/departments': ['read-departments'],
    '/users': ['read-users'],
    '/roles': ['read-roles'],
    // Each company's own update timings (UpdateTimingController)
    '/update-timings': ['read-update-timings'],
    // Roles → AI Assistant → Use AI Assistant (AiAssistantController)
    '/ai-assistant': ['read-ai-assistant'],
};

/** Pages only a super admin may open, whatever their roles hold (the API is super-admin only too). */
export const SUPER_ADMIN_PAGES = ['/organizations', '/task/all'];

/**
 * My Team: a company's owner, or a member of a company holding read-team (AppContext's canTeam,
 * TeamController). Not in PAGE_ACCESS since the permission alone isn't enough.
 */
export const TEAM_PAGE = '/team';

/** Where /dashboard sends a signed-in user: the first of these they can open. */
export const HOME_PAGES = [
    '/task/overview',
    '/task/my-tasks',
    '/task/calendar',
    '/task/tasks/add',
    '/task/projects',
    '/task/recurring-tasks',
    '/departments',
    '/users',
    '/roles',
    TEAM_PAGE,
    '/update-timings',
    '/chat',
    '/ai-assistant',
];

/** The permissions that open `path`, or null for a page that isn't permission-based. */
export function permissionsFor(path) {
    return PAGE_ACCESS[path] ?? null;
}
