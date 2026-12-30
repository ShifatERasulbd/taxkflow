const HEADERS = {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
};

async function ensureCsrfCookie() {
    await fetch('/sanctum/csrf-cookie', { credentials: 'include', headers: HEADERS });
}

/** Throws an Error carrying `status` and the JSON `payload` (422s have `payload.errors`) */
async function requestJson(url, { method = 'GET', body } = {}) {
    if (method !== 'GET') {
        await ensureCsrfCookie();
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
        const error = new Error(payload?.message || 'Request failed');
        error.status = response.status;
        error.payload = payload;
        throw error;
    }

    return payload;
}

/** @returns {Promise<{organization: {id, name, size, owner_id}, members: Array<{id, name, email, is_owner, joined_at}>}>} */
export const fetchTeam = () => requestJson('/api/team');

export const createMember = (data) => requestJson('/api/team', { method: 'POST', body: data });

export const updateMember = (id, data) => requestJson(`/api/team/${id}`, { method: 'PUT', body: data });

export const deleteMember = (id) => requestJson(`/api/team/${id}`, { method: 'DELETE' });

/** A member's tasks: { user: { id, name, email, organization, department }, tasks: [...] } (as fetchAllTaskUser) */
export const fetchMemberTasks = async (id) => {
    const payload = await requestJson(`/api/team/${id}/tasks`);
    return { user: payload?.user, tasks: Array.isArray(payload?.tasks) ? payload.tasks : [] };
};

/** A member's work updates for the last `days` days, newest first (as fetchUserWorkUpdates) */
export const fetchMemberWorkUpdates = (id, days = 7, tz = '') => {
    const query = new URLSearchParams({ days: String(days), ...(tz ? { tz } : {}) }).toString();
    return requestJson(`/api/team/${id}/updates?${query}`);
};

/** A member's online time for the last `days` days, today first, with each day's login sessions (as fetchUserOnlineTime) */
export const fetchMemberOnlineTime = (id, days = 7, tz = '') => {
    const query = new URLSearchParams({ days: String(days), ...(tz ? { tz } : {}) }).toString();
    return requestJson(`/api/team/${id}/online-time?${query}`);
};
