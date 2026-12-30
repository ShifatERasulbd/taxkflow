import { useEffect } from 'react';
import { useNavigate } from 'react-router-dom';
import { toast } from 'sonner';

import { useAppContext } from '@/context/AppContext';

/** Same-origin /api/... calls */
function isApiCall(input) {
    const url = new URL(typeof input === 'string' || input instanceof URL ? input : input.url, window.location.origin);
    return url.origin === window.location.origin && url.pathname.startsWith('/api/');
}

/**
 * Goes to Sign in once the server no longer knows the user: they signed out in another tab or the session ran out.
 * Without it the page stays open and every request fails with 401.
 *
 * It watches fetch, as each module has its own request helper. /api/session answers 200 either way, so it tells a
 * real sign-out from a late request that still carried the cookie from before signing in.
 */
export default function useSignedOutRedirect() {
    const { setUser } = useAppContext();
    const navigate = useNavigate();

    useEffect(() => {
        const originalFetch = window.fetch;
        let active = true;
        let checking = false;

        const check = async () => {
            if (checking) return;
            checking = true;
            try {
                const response = await originalFetch('/api/session', { credentials: 'include', headers: { Accept: 'application/json' } });
                const payload = response.ok ? await response.json() : null;
                if (active && payload && !payload.user) {
                    active = false;
                    toast.info('You have been signed out. Please sign in again.', { id: 'signed-out' });
                    setUser(null);
                    navigate('/login', { replace: true });
                }
            } catch {
                // Offline: the next 401 checks again
            } finally {
                checking = false;
            }
        };

        const watchedFetch = async (...args) => {
            const response = await originalFetch(...args);
            if (active && response.status === 401 && isApiCall(args[0])) check();
            return response;
        };
        window.fetch = watchedFetch;

        return () => {
            active = false;
            if (window.fetch === watchedFetch) window.fetch = originalFetch;
        };
    }, [navigate, setUser]);
}
