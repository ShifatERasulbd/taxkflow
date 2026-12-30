import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useAppContext } from '@/context/AppContext';
import { LoginForm } from '@/components/login-form';
import Preloader from '@/components/Preloader';

/**
 * Guest-only gate: signed-in visitors go to /dashboard; guests see the wrapped page (e.g. the
 * register form on /register) or, without one, the login form (/login).
 */
export default function RootRedirect({ children }) {
    const navigate = useNavigate();
    const { user, setUser } = useAppContext();
    const [authState, setAuthState] = useState('loading'); // 'loading' | 'authenticated' | 'unauthenticated'

    useEffect(() => {
        let ignore = false;

        async function checkAuth() {
            // If user is already loaded in context, skip the fetch
            if (user) {
                if (!ignore) {
                    setAuthState('authenticated');
                }
                return;
            }

            try {
                // /api/session answers 200 with {user: null} for guests, so a
                // logged-out visit doesn't show a 401 in the console.
                const response = await fetch('/api/session', {
                    credentials: 'include',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });

                const payload = response.ok ? await response.json() : null;

                if (ignore) return;

                if (payload?.user) {
                    setUser(payload.user);
                    setAuthState('authenticated');
                } else {
                    setAuthState('unauthenticated');
                }
            } catch {
                if (!ignore) {
                    setAuthState('unauthenticated');
                }
            }
        }

        checkAuth();

        return () => {
            ignore = true;
        };
    }, [user, setUser]);

    useEffect(() => {
        if (authState === 'authenticated') {
            navigate('/dashboard', { replace: true });
        }
    }, [authState, navigate]);

    if (authState === 'loading') {
        return <Preloader message="Checking authentication..." />;
    }

    if (authState === 'authenticated') {
        return <Preloader message="Redirecting..." />;
    }

    return (
        <main className="flex min-h-screen items-center justify-center bg-background text-foreground">
            {children ?? <LoginForm />}
        </main>
    );
}

