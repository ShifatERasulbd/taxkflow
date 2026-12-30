import { createContext, useContext, useState } from 'react';
import { SUPER_ADMIN_PAGES, TEAM_PAGE, permissionsFor } from '@/lib/pageAccess';

const AppContext = createContext(null);

export function AppProvider({ children }) {
    const [user, setUser] = useState(null);
    const [pageTitle, setPageTitle] = useState('Dashboard');

    const isSuperAdmin = Boolean(
        (Array.isArray(user?.role_slugs) && user.role_slugs.includes('super-admin')) ||
            (Array.isArray(user?.roles) && user.roles.some((role) => role.slug === 'super-admin')),
    );
    // Owner of a customer company: may do everything on My Team (TeamController checks the same)
    const isOrganizationOwner = Boolean(user?.organization && user.organization.owner_id === user.id);

    /**
     * Check if the current user has the given permission slug.
     * Super-admins always return true.
     */
    function hasPermission(slug) {
        if (!user) return false;
        if (isSuperAdmin) return true;
        return Array.isArray(user.permission_slugs) && user.permission_slugs.includes(slug);
    }

    /**
     * Check if the current user can perform a CRUD action on a resource.
     * e.g. can('read', 'countries')
     */
    function can(action, resource) {
        return hasPermission(`${action}-${resource}`);
    }

    /** True when the user holds any of the given permission slugs. */
    function canAny(slugs = []) {
        return slugs.some((slug) => hasPermission(slug));
    }

    /**
     * May the user do `action` (create/read/update/delete) on My Team, i.e. with the users of their own
     * company? Its owner always may; any other member needs `${action}-team`. TeamController checks the same.
     */
    function canTeam(action) {
        if (!user?.organization) return false;
        return isOrganizationOwner || hasPermission(`${action}-team`);
    }

    /** May the user open this sidebar page? (lib/pageAccess.js; pages not listed there are open) */
    function canOpen(path) {
        if (SUPER_ADMIN_PAGES.includes(path)) return isSuperAdmin;
        if (path === TEAM_PAGE) return canTeam('read');

        const slugs = permissionsFor(path);
        return slugs === null ? Boolean(user) : canAny(slugs);
    }

    return (
        <AppContext.Provider
            value={{ user, setUser, pageTitle, setPageTitle, isSuperAdmin, isOrganizationOwner, hasPermission, can, canAny, canOpen, canTeam }}
        >
            {children}
        </AppContext.Provider>
    );
}

export function useAppContext() {
    const ctx = useContext(AppContext);
    if (!ctx) throw new Error('useAppContext must be used within AppProvider');
    return ctx;
}
