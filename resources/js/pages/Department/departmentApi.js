// Department API (User Access → Departments). Same fetch + Sanctum pattern as customerApi.
const JSON_HEADERS = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };

async function csrf() {
    await fetch('/sanctum/csrf-cookie', { credentials: 'include', headers: JSON_HEADERS });
}

async function request(url, { method = 'GET', body, fallback = 'Request failed' } = {}) {
    if (method !== 'GET') await csrf();

    const response = await fetch(url, {
        method,
        credentials: 'include',
        headers: { ...JSON_HEADERS, 'Content-Type': 'application/json' },
        body: body === undefined ? undefined : JSON.stringify(body),
    });

    const isJson = (response.headers.get('content-type') || '').includes('application/json');
    const payload = isJson ? await response.json() : null;

    if (!response.ok) {
        const first = payload?.errors ? Object.values(payload.errors)[0]?.[0] : null;
        const error = new Error(first || payload?.message || fallback);
        error.status = response.status;
        error.errors = payload?.errors;
        throw error;
    }

    return payload;
}

export async function fetchDepartments() {
    const payload = await request('/api/departments', { fallback: 'Failed to load departments.' });
    return Array.isArray(payload) ? payload : [];
}

// Users that can be added as members: [{ id, name, email, department_id, department }]
export async function fetchAssignableUsers() {
    const payload = await request('/api/departments/users', { fallback: 'Failed to load users.' });
    return Array.isArray(payload) ? payload : [];
}

export const fetchDepartment = (id) => request(`/api/departments/${id}`, { fallback: 'Failed to load department.' });

export const createDepartment = (data) =>
    request('/api/departments', { method: 'POST', body: data, fallback: 'Failed to create department.' });

export const updateDepartment = (id, data) =>
    request(`/api/departments/${id}`, { method: 'PUT', body: data, fallback: 'Failed to update department.' });

export const updateDepartmentStatus = (id, status) =>
    request(`/api/departments/${id}/status`, { method: 'PATCH', body: { status }, fallback: 'Failed to update status.' });

export const deleteDepartment = (id) =>
    request(`/api/departments/${id}`, { method: 'DELETE', fallback: 'Failed to delete department.' });
