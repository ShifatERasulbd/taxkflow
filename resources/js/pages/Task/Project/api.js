async function ensureCsrfCookie() {
    await fetch('/sanctum/csrf-cookie', {
        credentials: 'include',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
    });
}

async function requestJson(url, options = {}) {
    const response = await fetch(url, {
        credentials: 'include',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(options.headers || {}),
        },
        ...options,
    });

    const contentType = response.headers.get('content-type') || '';
    const payload = contentType.includes('application/json') ? await response.json() : null;

    if (!response.ok) {
        const message = payload?.message || 'Request failed';
        const error = new Error(message);
        error.status = response.status;
        error.payload = payload;
        throw error;
    }

    return payload;
}

export async function fetchProjectsOverview() {
    return requestJson('/api/projects/overview');
}

/** { overdue: [...], upcoming: [...] } — deadlines of every open project */
export async function fetchProjectMilestones() {


}

/** [{ id, name }] for the project form's Organization picker (all for a super admin, otherwise the user's own) */
export async function fetchProjectOrganizations() {
    const payload = await requestJson('/api/projects/organizations');
    return Array.isArray(payload) ? payload : [];
}

/** Paginated: { data, current_page, last_page, total, from, to } */
export async function fetchProjects(params = {}) {
    const query = new URLSearchParams(
        Object.entries(params).filter(([, v]) => v !== undefined && v !== null && v !== '' && v !== false)
    ).toString();

    return requestJson(`/api/projects${query ? `?${query}` : ''}`);
}

export async function fetchProject(id) {
    return requestJson(`/api/projects/${id}`);
}

export async function createProject(data) {
    await ensureCsrfCookie();
    return requestJson('/api/projects', {
        method: 'POST',
        body: JSON.stringify(data),
    });
}

export async function updateProject(id, data) {
    await ensureCsrfCookie();
    return requestJson(`/api/projects/${id}`, {
        method: 'PUT',
        body: JSON.stringify(data),
    });
}

export async function deleteProject(id) {
    await ensureCsrfCookie();
    return requestJson(`/api/projects/${id}`, {
        method: 'DELETE',
    });
}

export async function restoreProject(id) {
    await ensureCsrfCookie();
    return requestJson(`/api/projects/${id}/restore`, {
        method: 'POST',
    });
}

export async function forceDeleteProject(id) {
    await ensureCsrfCookie();
    return requestJson(`/api/projects/${id}/force`, {
        method: 'DELETE',
    });
}
/* ---- Planning tasks (Project Planning page) ---- */

/** { departments: [{ id, name, tone, status }], users: [{ id, name, department_id }] } for the task form */
export async function fetchTaskOptions() {
    const payload = await requestJson('/api/projects/task-options');
    return { departments: payload?.departments ?? [], users: payload?.users ?? [] };
}

/** Every task of a project, in drag-and-drop order, each with `department` and `assignee` embedded */
export async function fetchProjectTasks(projectId) {
    const payload = await requestJson(`/api/projects/${projectId}/tasks`);
    return Array.isArray(payload) ? payload : [];
}

export async function fetchProjectTask(projectId, taskId) {
    return requestJson(`/api/projects/${projectId}/tasks/${taskId}`);
}

export async function createProjectTask(projectId, data) {
    await ensureCsrfCookie();
    return requestJson(`/api/projects/${projectId}/tasks`, {
        method: 'POST',
        body: JSON.stringify(data),
    });
}

export async function updateProjectTask(projectId, taskId, data) {
    await ensureCsrfCookie();
    return requestJson(`/api/projects/${projectId}/tasks/${taskId}`, {
        method: 'PUT',
        body: JSON.stringify(data),
    });
}

export async function updateProjectTaskStatus(projectId, taskId, status) {
    await ensureCsrfCookie();
    return requestJson(`/api/projects/${projectId}/tasks/${taskId}/status`, {
        method: 'PATCH',
        body: JSON.stringify({ status }),
    });
}

export async function deleteProjectTask(projectId, taskId) {
    await ensureCsrfCookie();
    return requestJson(`/api/projects/${projectId}/tasks/${taskId}`, {
        method: 'DELETE',
    });
}

/** New top-to-bottom order of one department's tasks; returns the project's whole task list */
export async function reorderProjectTasks(projectId, departmentId, taskIds) {
    await ensureCsrfCookie();
    const payload = await requestJson(`/api/projects/${projectId}/tasks/reorder`, {
        method: 'PUT',
        body: JSON.stringify({ department_id: departmentId, task_ids: taskIds }),
    });
    return Array.isArray(payload) ? payload : [];
}

/* ---- My Tasks (planning tasks assigned to the signed-in user; no permission needed) ---- */

/** [{ id, name, description, status, start_date, due_date, project: { id, name }, department }] ordered by due date */
export async function fetchMyTasks() {
    const payload = await requestJson('/api/my-tasks');
    return Array.isArray(payload) ? payload : [];
}

/** Tasks visible on the calendar: assigned tasks, plus project tasks for project readers. */
export async function fetchCalendarTasks() {
    const payload = await requestJson('/api/tasks/calendar');
    return Array.isArray(payload) ? payload : [];
}

/** Recurring tasks' repeat dates from `from` to `to` ("YYYY-MM-DD") whose copy isn't added yet, shaped like tasks (`scheduled: true`) */
export async function fetchScheduledTasks(from, to) {
    const payload = await requestJson(`/api/tasks/calendar/scheduled?${new URLSearchParams({ from, to })}`);
    return Array.isArray(payload) ? payload : [];
}

export async function updateMyTaskStatus(taskId, status) {
    await ensureCsrfCookie();
    return requestJson(`/api/my-tasks/${taskId}/status`, {
        method: 'PATCH',
        body: JSON.stringify({ status }),
    });
}

/* ---- Files and links on a finished task or sub-task (`can_attach`, `attachments`) ---- */

async function addTaskAttachment(taskId, fields) {
    await ensureCsrfCookie();
    const body = new FormData();
    Object.entries(fields).forEach(([key, value]) => value && body.append(key, value));
    // Not requestJson: the browser sets a form's Content-Type itself
    const response = await fetch(`/api/tasks/${taskId}/attachments`, {
        method: 'POST',
        credentials: 'include',
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        body,
    });
    const payload = await response.json().catch(() => null);
    if (!response.ok) throw new Error(payload?.message || (response.status === 413 ? 'The file is too large.' : 'Failed to save it.'));
    return payload;
}

/** At most 10 MB; returns the attachment: { id, type, name, url, size, user, can_remove } */
export const addTaskFile = (taskId, file) => addTaskAttachment(taskId, { file });

export const addTaskLink = (taskId, url, name = '') => addTaskAttachment(taskId, { url, name });

export async function removeTaskAttachment(id) {
    await ensureCsrfCookie();
    return requestJson(`/api/task-attachments/${id}`, { method: 'DELETE' });
}

/* ---- Edit Task (Task module): the task's creator, its company's admins, or a super admin (`can_edit` on each task) ---- */

/** One task, shaped like fetchMyTasks() plus the form's project_id / department_id / assigned_to */
export async function fetchTask(id) {
    return requestJson(`/api/tasks/${id}`);
}

export async function updateTask(id, data) {
    await ensureCsrfCookie();
    return requestJson(`/api/tasks/${id}`, {
        method: 'PUT',
        body: JSON.stringify(data),
    });
}

/** Its sub-tasks, files and links go with it */
export async function deleteTask(id) {
    await ensureCsrfCookie();
    return requestJson(`/api/tasks/${id}`, { method: 'DELETE' });
}

/* ---- Split into sub-tasks (the app's planner suggests, the user reviews): offered where a task has `can_split` ---- */

/**
 * { task: { id, name, start_date, due_date }, subtasks: [{ name, description, assigned_to, start_date, due_date }],
 *   basis, people: [{ id, name, department }] }. Nothing is saved yet. `note`: optional guidance ("only 3 steps");
 * `variant`: 0 for the first suggestion, +1 for each "Suggest again" with the same note (more detailed, an
 * alternative, more compact, …). `basis` says what the suggestion rests on.
 */
export async function suggestSubtasks(taskId, note = '', variant = 0) {
    await ensureCsrfCookie();
    return requestJson(`/api/tasks/${taskId}/subtasks/suggest`, {
        method: 'POST',
        body: JSON.stringify({ note, variant }),
    });
}

/** Saves the reviewed list as new tasks under `taskId`: { message, ids } */
export async function createSubtasks(taskId, subtasks) {
    await ensureCsrfCookie();
    return requestJson(`/api/tasks/${taskId}/subtasks`, {
        method: 'POST',
        body: JSON.stringify({ subtasks }),
    });
}

/** The sub-tasks of `taskId` in their new order (the ones on the board is enough): { order: [{ id, sort_order }] } */
export async function reorderSubtasks(taskId, subtaskIds) {
    await ensureCsrfCookie();
    return requestJson(`/api/tasks/${taskId}/subtasks/order`, {
        method: 'PUT',
        body: JSON.stringify({ subtask_ids: subtaskIds }),
    });
}

/* ---- All Tasks (super admin only): companies → a company's projects and people → one person's tasks ---- */

/** Task counts on every level: { total, completed, open, overdue } */

/** { companies: [{ id, name, size, owner, members_count, projects_count, tasks }], without_company: { id: "none", ... } } */
export async function fetchAllTaskCompanies() {
    const payload = await requestJson('/api/all-task');
    return { companies: payload?.companies ?? [], without_company: payload?.without_company ?? null };
}

/** `id` is an organization's id, or "none". { company, tasks, projects: [{ ..., tasks }], members: [{ ..., tasks }] } */
export async function fetchAllTaskCompany(id) {
    const payload = await requestJson(`/api/all-task/companies/${encodeURIComponent(id)}`);
    return { company: payload?.company, tasks: payload?.tasks, projects: payload?.projects ?? [], members: payload?.members ?? [] };
}

/** { user: { id, name, email, organization, department }, tasks: [...shaped like fetchMyTasks()] } */
export async function fetchAllTaskUser(id) {
    const payload = await requestJson(`/api/all-task/users/${id}`);
    return { user: payload?.user, tasks: Array.isArray(payload?.tasks) ? payload.tasks : [] };
}

/** Super admin: one person's online time for the last `days` days, today first, with each day's login sessions */
export async function fetchUserOnlineTime(id, days = 7, tz = '') {
    const query = new URLSearchParams({ days: String(days), ...(tz ? { tz } : {}) }).toString();
    return requestJson(`/api/all-task/users/${id}/online-time?${query}`);
}

/**
 * Super admin: one person's work updates for the last `days` days, newest first:
 * { interval_label, given, on_time, not_given, updates: [{ id, body, task, due_at, submitted_at, late_seconds, on_time }] }
 */
export async function fetchUserWorkUpdates(id, days = 7, tz = '') {
    const query = new URLSearchParams({ days: String(days), ...(tz ? { tz } : {}) }).toString();
    return requestJson(`/api/all-task/users/${id}/updates?${query}`);
}

/* ---- Create Task (Task module): a task for a department + user, optionally on a project ---- */

/**
 * { can_assign, departments, users, projects: [{ id, name, status }] } for the Create Task form.
 * can_assign false (no assign-task): `users` is just the signed-in user and `projects` is empty.
 */
export async function fetchTaskModuleOptions() {
    const payload = await requestJson('/api/tasks/options');
    return {
        can_assign: Boolean(payload?.can_assign),
        departments: payload?.departments ?? [],
        users: payload?.users ?? [],
        reporters: payload?.reporters ?? [],
        projects: payload?.projects ?? [],
    };
}

/** `project_id` null = a stand-alone task (shows on the assignee's My Tasks only) */
export async function createTask(data) {
    await ensureCsrfCookie();
    return requestJson('/api/tasks', {
        method: 'POST',
        body: JSON.stringify(data),
    });
}

/* ---- Recurring Tasks (made from Create Task with "Repeat this task" ticked) ---- */

/**
 * [{ id, name, frequency, weekdays, starts_on, ends_on, duration_days, status, next_start, next_due,
 *    copies, last_start, project, department, assignee, created_by, can_update, can_delete }]
 * Your own recurring tasks (assigned to or set up by you); read-all-recurring-tasks holders get all of them.
 */
export async function fetchRecurringTasks() {
    const payload = await requestJson('/api/recurring-tasks');
    return Array.isArray(payload) ? payload : [];
}

/** `status`: 'paused' or 'active' (resume). Returns the updated recurring task. */
export async function updateRecurringTaskStatus(id, status) {
    await ensureCsrfCookie();
    return requestJson(`/api/recurring-tasks/${id}/status`, {
        method: 'PATCH',
        body: JSON.stringify({ status }),
    });
}

/** Stops new copies; the copies already made stay. */
export async function deleteRecurringTask(id) {
    await ensureCsrfCookie();
    return requestJson(`/api/recurring-tasks/${id}`, { method: 'DELETE' });
}
