import { createContext, useCallback, useContext, useEffect, useRef, useState } from 'react';

/**
 * Online time tracking (App\Services\OnlineTimeTracker). While the signed-in user is using the app,
 * a heartbeat goes to the server every minute; the server adds up the minutes per user per day.
 * Mounted once in AppLayout, so every page counts and several tabs never count twice.
 *
 * No mouse, keyboard, scroll or touch anywhere in the app for IDLE_AFTER_MS → the heartbeats stop
 * (a tab left open overnight isn't "online"), and the next activity starts a new session.
 */
const HEARTBEAT_MS = 60_000;
export const IDLE_AFTER_MS = 15 * 60_000;
const ACTIVITY_EVENTS = ['pointerdown', 'pointermove', 'keydown', 'wheel', 'touchstart'];
const HEADERS = {
    Accept: 'application/json',
    'Content-Type': 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
};

const OnlineTimeContext = createContext(null);

export function browserTimezone() {
    try {
        return Intl.DateTimeFormat().resolvedOptions().timeZone || '';
    } catch {
        return '';
    }
}

export function OnlineTimeProvider({ userId, children }) {
    const [summary, setSummary] = useState(null);
    const [syncedAt, setSyncedAt] = useState(0);
    const [idle, setIdle] = useState(false);
    const [error, setError] = useState('');

    const lastActivity = useRef(Date.now());
    const lastBeat = useRef(0);
    const inFlight = useRef(false);
    const idleRef = useRef(false);

    const beat = useCallback(async () => {
        if (!userId || inFlight.current) return;
        inFlight.current = true;
        lastBeat.current = Date.now();

        try {
            const response = await fetch('/api/online-time/heartbeat', {
                method: 'POST',
                credentials: 'include',
                headers: HEADERS,
                // The card shows only today; the earlier days stay on the server
                body: JSON.stringify({ tz: browserTimezone(), days: 1 }),
            });
            const payload = await response.json().catch(() => null);
            if (!response.ok) throw new Error(payload?.message || 'Could not update your online time.');

            setSummary(payload);
            setSyncedAt(Date.now());
            setError('');
        } catch (e) {
            setError(e.message || 'Could not update your online time.');
        } finally {
            inFlight.current = false;
        }
    }, [userId]);

    useEffect(() => {
        if (!userId) return undefined;

        lastActivity.current = Date.now();
        idleRef.current = false;
        setIdle(false);
        beat();

        const tick = window.setInterval(() => {
            if (Date.now() - lastActivity.current < IDLE_AFTER_MS) {
                beat();
            } else if (!idleRef.current) {
                // Count up to this moment, then stop until the user is back
                idleRef.current = true;
                setIdle(true);
                beat();
            }
        }, HEARTBEAT_MS);

        const onActivity = () => {
            lastActivity.current = Date.now();
            if (idleRef.current) {
                idleRef.current = false;
                setIdle(false);
            }
            // Back from idle, sleep or a long-throttled background tab: tell the server right away
            if (Date.now() - lastBeat.current >= HEARTBEAT_MS) beat();
        };
        const onVisible = () => {
            if (document.visibilityState === 'visible') onActivity();
        };

        ACTIVITY_EVENTS.forEach((name) => window.addEventListener(name, onActivity, { passive: true }));
        window.addEventListener('scroll', onActivity, { passive: true, capture: true });
        window.addEventListener('focus', onActivity);
        document.addEventListener('visibilitychange', onVisible);

        return () => {
            window.clearInterval(tick);
            ACTIVITY_EVENTS.forEach((name) => window.removeEventListener(name, onActivity));
            window.removeEventListener('scroll', onActivity, { capture: true });
            window.removeEventListener('focus', onActivity);
            document.removeEventListener('visibilitychange', onVisible);
        };
    }, [userId, beat]);

    return (
        <OnlineTimeContext.Provider value={{ summary, syncedAt, idle, error }}>
            {children}
        </OnlineTimeContext.Provider>
    );
}

export function useOnlineTimeContext() {
    const ctx = useContext(OnlineTimeContext);
    if (!ctx) throw new Error('useOnlineTimeContext must be used within OnlineTimeProvider');
    return ctx;
}
