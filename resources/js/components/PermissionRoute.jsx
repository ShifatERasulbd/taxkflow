import { Outlet } from 'react-router-dom';
import Redirect from '@/components/Redirect';

import Preloader from '@/components/Preloader';
import { useAppContext } from '@/context/AppContext';

/**
 * A page that needs a permission: the user must hold ANY of `anyOf` (a super admin always may), or,
 * with `superAdminOnly`, be a super admin. Everyone else goes to /dashboard, which picks the first
 * page they can open. The API enforces the same rules (routes/web.php); this just avoids a page full
 * of 403s. Use as a layout route, or wrap a single element.
 */
export default function PermissionRoute({ anyOf = [], superAdminOnly = false, children }) {
    const { user, canAny, isSuperAdmin } = useAppContext();

    // AppLayout is still loading the signed-in user
    if (!user) {
        return <Preloader message="Loading..." fullScreen={false} />;
    }

    if (superAdminOnly ? !isSuperAdmin : !canAny(anyOf)) {
        return <Redirect to="/dashboard" />;
    }

    return children ?? <Outlet />;
}
