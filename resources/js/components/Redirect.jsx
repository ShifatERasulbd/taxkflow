import { Navigate } from 'react-router-dom';

import Preloader from '@/components/Preloader';

/**
 * <Navigate replace> for pages inside AppLayout, with the loader behind it. The router keeps the old page on
 * screen until the next page's file has loaded, and a bare <Navigate> draws nothing, so on a slow connection
 * or a busy server the content panel would stay blank.
 */
export default function Redirect({ to }) {
    return (
        <>
            <Preloader message="Loading..." fullScreen={false} />
            <Navigate to={to} replace />
        </>
    );
}
