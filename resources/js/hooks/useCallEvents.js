import { useCallback, useEffect, useRef } from 'react';

import { fetchCallEvents } from '@/pages/Chat/api';

/**
 * Fetches what this user has to hear about calls (ChatCallInbox) and hands it on in order. Works without a websocket
 * server; with one (Reverb), `fetchNow` is called as soon as something is waiting.
 *   pace: ms between two requests while a call rings or is on; 0: only when `fetchNow` / `noteLatest` asks
 */
export default function useCallEvents({ userId, pace, onStarted, onSignal }) {
    // The number of the last event handled; null until the server's first answer
    const cursorRef = useRef(null);
    const iceServersRef = useRef([]);
    const runningRef = useRef(null);
    const againRef = useRef(false);
    const handlersRef = useRef({});
    handlersRef.current = { onStarted, onSignal };

    /** One request at a time; asked for during one, another follows */
    const fetchNow = useCallback(() => {
        if (!userId) return Promise.resolve();
        if (runningRef.current) {
            againRef.current = true;
            return runningRef.current;
        }
        const run = async () => {
            do {
                againRef.current = false;
                const answer = await fetchCallEvents(cursorRef.current);
                cursorRef.current = answer.cursor;
                if (answer.ice_servers) iceServersRef.current = answer.ice_servers;
                answer.events.forEach(({ type, data }) => {
                    if (type === 'started') handlersRef.current.onStarted(data);
                    else handlersRef.current.onSignal(data);
                });
            } while (againRef.current);
        };
        runningRef.current = run()
            .catch(() => {}) // Tried again by the next request
            .finally(() => { runningRef.current = null; });
        return runningRef.current;
    }, [userId]);

    /** `latest`: the newest event's number, which comes with the unread count */
    const noteLatest = useCallback(
        (latest) => {
            if (cursorRef.current === null || (latest !== undefined && latest !== cursorRef.current)) fetchNow();
        },
        [fetchNow],
    );

    /** Resolves once this page gets every event from now on; false when the server can't be reached */
    const ready = useCallback(async () => {
        for (let attempt = 0; attempt < 10 && cursorRef.current === null; attempt += 1) {
            if (attempt) await new Promise((resolve) => window.setTimeout(resolve, 500));
            await fetchNow();
        }
        return cursorRef.current !== null;
    }, [fetchNow]);

    useEffect(() => {
        cursorRef.current = null;
        fetchNow();
    }, [fetchNow]);

    useEffect(() => {
        if (!pace) return undefined;
        let timer;
        let stopped = false;
        const next = () => {
            timer = window.setTimeout(async () => {
                await fetchNow();
                if (!stopped) next();
            }, pace);
        };
        next();
        return () => {
            stopped = true;
            window.clearTimeout(timer);
        };
    }, [pace, fetchNow]);

    return { fetchNow, noteLatest, ready, iceServersRef };
}
