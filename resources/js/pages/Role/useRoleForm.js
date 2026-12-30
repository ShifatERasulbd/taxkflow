import { useCallback, useEffect, useState } from 'react';

import { fetchRoleFormOptions } from './api';

/** Permission ids of pages a company's role can't open (Users manages every company: RoleController) */
const NOT_FOR_COMPANIES = ['users'];

export const companyPages = (pages, isCompanyRole) =>
    isCompanyRole ? pages.filter((page) => !NOT_FOR_COMPANIES.includes(page.category)) : pages;

const idsOfPages = (pages, categories) =>
    pages.filter((page) => categories.includes(page.category)).flatMap((page) => page.permissions.map((p) => p.id));

/** The role's company, department and people pickers (GET /api/roles/form-options); reloads when a super admin switches company */
export function useRoleFormOptions(organizationId, enabled = true) {
    const [options, setOptions] = useState(null);
    const [error, setError] = useState('');

    useEffect(() => {
        if (!enabled) return undefined;
        let ignore = false;

        fetchRoleFormOptions(organizationId)
            .then((data) => {
                if (ignore) return;
                setOptions(data);
                setError('');
            })
            .catch((e) => !ignore && setError(e.message || 'Failed to load the departments and people.'));

        return () => {
            ignore = true;
        };
    }, [organizationId, enabled]);

    return { options, error };
}

/**
 * Form state helpers shared by Add / Edit Role: field changes (switching company clears the department and
 * people, and unticks pages a company's role can't have), people ticks, and the request body.
 */
export function useRoleFormState(initialForm, permissionsByCategory) {
    const [form, setForm] = useState(initialForm);
    const [errors, setErrors] = useState({});

    const clearError = useCallback((...keys) => {
        setErrors((previous) => {
            if (!keys.some((key) => previous[key])) return previous;
            const next = { ...previous };
            keys.forEach((key) => delete next[key]);
            return next;
        });
    }, []);

    const handleChange = (event) => {
        const { name, value } = event.target;
        setForm((previous) => {
            const next = { ...previous, [name]: value };
            if (name === 'organization_id') {
                next.department_id = '';
                next.user_ids = [];
                if (value) {
                    const blocked = idsOfPages(permissionsByCategory, NOT_FOR_COMPANIES);
                    next.permissions = previous.permissions.filter((id) => !blocked.includes(id));
                }
            }
            return next;
        });
        clearError(name, ...(name === 'organization_id' ? ['department_id', 'user_ids'] : []));
    };

    // The form works out the page rules (e.g. ticking Create also ticks Read) and sends the full list
    const handlePermissionsChange = (permissions) => {
        setForm((previous) => ({ ...previous, permissions }));
        clearError('permissions');
    };

    const handleUserToggle = (id) => {
        setForm((previous) => ({
            ...previous,
            user_ids: previous.user_ids.includes(id) ? previous.user_ids.filter((u) => u !== id) : [...previous.user_ids, id],
        }));
        clearError('user_ids');
    };

    /** The POST / PUT body; the Super Admin role keeps its people and has no department */
    const payload = (options, allAccess = false) => {
        const name = form.name.trim();
        return {
            name,
            slug: name.toLowerCase().replace(/\s+/g, '-').replace(/[^a-z0-9-]/g, ''),
            permission_ids: form.permissions,
            ...(allAccess
                ? {}
                : {
                      department_id: form.department_id === '' ? null : Number(form.department_id),
                      user_ids: form.user_ids,
                  }),
            ...(options?.can_pick_organization && !allAccess
                ? { organization_id: form.organization_id === '' ? null : Number(form.organization_id) }
                : {}),
        };
    };

    return { form, setForm, errors, setErrors, handleChange, handlePermissionsChange, handleUserToggle, payload };
}
