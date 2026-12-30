import { Outlet } from 'react-router-dom';
import Redirect from '@/components/Redirect';

import Preloader from '@/components/Preloader';
import { useAppContext } from '@/context/AppContext';

/**
 * Pages only a super admin may open (Users, Roles). Everyone else is sent to the dashboard;
 * the API (super-admin middleware) enforces the same rule, this just avoids a page full of 403s.
 * Use as a layout route, or wrap a single element.
 */
export default function SuperAdminRoute({ children }) {
    const { user, isSuperAdmin } = useAppContext();

    // AppLayout is still loading the signed-in user
    if (!user) {
        return <Preloader message="Loading..." fullScreen={false} />;
    }

    if (!isSuperAdmin) {
        return <Redirect to="/dashboard" />;
    }

    return children ?? <Outlet />;
}
