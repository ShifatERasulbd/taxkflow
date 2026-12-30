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

/**
 * The role form only shows `name` and `permissions` errors. The slug is derived from the name
 * (so a duplicate name fails on `slug`), and bad ids fail on `permission_ids.N`; move those over.
 */
export function roleFormErrors(errors = {}) {
    const mapped = { ...errors };

    if (mapped.slug && !mapped.name) {
        mapped.name = mapped.slug;
    }

    const permissionError = Object.keys(mapped).find((key) => key === 'permission_ids' || key.startsWith('permission_ids.'));
    if (permissionError && !mapped.permissions) {
        mapped.permissions = mapped[permissionError];
    }

    const userError = Object.keys(mapped).find((key) => key.startsWith('user_ids.'));
    if (userError && !mapped.user_ids) {
        mapped.user_ids = mapped[userError];
    }

    return mapped;
}

/**
 * The role form's pickers: { can_pick_organization, organization, organizations, departments, users,
 * locked_user_ids }. A super admin picks the company (empty = shared); anyone else always gets their own.
 */
export async function fetchRoleFormOptions(organizationId = '') {
    const query = organizationId ? `?organization_id=${encodeURIComponent(organizationId)}` : '';
    return requestJson(`/api/roles/form-options${query}`);
}

export async function fetchRoles() {
    const payload = await requestJson('/api/roles');
    return Array.isArray(payload) ? payload : [];
}

export async function fetchRole(id) {
    return requestJson(`/api/roles/${id}`);
}

export async function fetchPermissions() {
    const payload = await requestJson('/api/permissions');
    return Array.isArray(payload) ? payload : [];
}

export async function fetchPermissionsByCategory() {
    const payload = await requestJson('/api/permissions/by-category');
    return Array.isArray(payload) ? payload : [];
}

export async function createRole(data) {
    await ensureCsrfCookie();
    return requestJson('/api/roles', {
        method: 'POST',
        body: JSON.stringify(data),
    });
}

export async function updateRole(id, data) {
    await ensureCsrfCookie();
    return requestJson(`/api/roles/${id}`, {
        method: 'PUT',
        body: JSON.stringify(data),
    });
}

export async function deleteRole(id) {
    await ensureCsrfCookie();
    return requestJson(`/api/roles/${id}`, {
        method: 'DELETE',
    });
}
