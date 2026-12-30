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

export async function fetchUsers() {
    const payload = await requestJson('/api/users');
    return Array.isArray(payload) ? payload : [];
}

export async function fetchUser(id) {
    return requestJson(`/api/users/${id}`);
}

/**
 * The user form shows errors per field; a bad role or page permission id fails on `role_ids.N` /
 * `permission_ids.N`, so move those onto `role_ids` / `permission_ids`.
 */
export function userFormErrors(errors = {}) {
    const mapped = { ...errors };

    for (const field of ['role_ids', 'permission_ids']) {
        const key = Object.keys(mapped).find((k) => k.startsWith(`${field}.`));
        if (key && !mapped[field]) {
            mapped[field] = mapped[key];
        }
    }

    return mapped;
}

/**
 * Roles for the user form's picker (needs only the Users page; Super Admin is listed for super admins
 * only), each with the page permission_ids it gives.
 */
export async function fetchRoleOptions() {
    const payload = await requestJson('/api/users/role-options');
    return Array.isArray(payload) ? payload : [];
}

/** Companies for the user form's Company picker (all for a super admin, otherwise the user's own). */
export async function fetchOrganizationOptions() {
    const payload = await requestJson('/api/users/organization-options');
    return Array.isArray(payload) ? payload : [];
}

export async function createUser(data) {
    await ensureCsrfCookie();
    return requestJson('/api/users', {
        method: 'POST',
        body: JSON.stringify(data),
    });
}

export async function updateUser(id, data) {
    await ensureCsrfCookie();
    return requestJson(`/api/users/${id}`, {
        method: 'PUT',
        body: JSON.stringify(data),
    });
}

export async function deleteUser(id) {
    await ensureCsrfCookie();
    return requestJson(`/api/users/${id}`, {
        method: 'DELETE',
    });
}