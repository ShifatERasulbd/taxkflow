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

export async function fetchOrganizations() {
    const payload = await requestJson('/api/organization');

    // Keep UI stable even if the backend/auth layer returns an unexpected payload.
    return Array.isArray(payload) ? payload : [];
}

export async function fetchOrganization(id) {
    return requestJson(`/api/organization/${id}`);
}

export async function createOrganization(data) {
    await ensureCsrfCookie();
    return requestJson('/api/organization', {
        method: 'POST',
        body: JSON.stringify(data),
    });
}

export async function changeOrganizationOwner(id, ownerId) {
    await ensureCsrfCookie();
    return requestJson(`/api/organization/${id}/owner`, {
        method: 'PUT',
        body: JSON.stringify({ owner_id: ownerId }),
    });
}

export async function fetchOrganizationDetails(id) {
    return requestJson(`/api/organization/${id}/details`);
}

export async function updateOrganization(id, data) {
    await ensureCsrfCookie();
    return requestJson(`/api/organization/${id}`, {
        method: 'PUT',
        body: JSON.stringify(data),
    });
}

export async function deleteOrganization(id) {
    await ensureCsrfCookie();
    return requestJson(`/api/organization/${id}`, {
        method: 'DELETE',
    });
}