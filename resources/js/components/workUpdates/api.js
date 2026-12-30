// Work updates at the company's Update Timing (App\Services\WorkUpdateSchedule)
const HEADERS = {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
};

async function requestJson(url, { method = 'GET', body } = {}) {
    if (method !== 'GET') {
        await fetch('/sanctum/csrf-cookie', { credentials: 'include', headers: HEADERS });
    }

    const response = await fetch(url, {
        method,
        credentials: 'include',
        headers: body === undefined ? HEADERS : { ...HEADERS, 'Content-Type': 'application/json' },
        body: body === undefined ? undefined : JSON.stringify(body),
    });

    const contentType = response.headers.get('content-type') || '';
    const payload = contentType.includes('application/json') ? await response.json() : null;

    if (!response.ok) {
        const first = payload?.errors ? Object.values(payload.errors)[0]?.[0] : null;
        const error = new Error(first || payload?.message || 'Request failed');
        error.status = response.status;
        error.payload = payload;
        throw error;
    }

    return payload;
}

/**
 * The signed-in user's prompt: { required, server_time, last_update_at } and, when required,
 * { interval_seconds, interval_label, due, due_at, tasks: [{ id, name, project }] }
 */
export const fetchWorkUpdateStatus = () => requestJson('/api/work-updates/status');

/** { body, task_id } → the new status */
export const giveWorkUpdate = (data) => requestJson('/api/work-updates', { method: 'POST', body: data });
