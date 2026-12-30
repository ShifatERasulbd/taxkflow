import { createContext, useCallback, useContext, useEffect, useRef, useState } from 'react';

import CallWindow, { IncomingCall } from '@/components/chat/CallWindow';
import useChatCall from '@/hooks/useChatCall';
import {
    isSoundMuted,
    playUnlockedMessageSound,
    ringForMessage,
    saveSoundMuted,
    stopCallRingtone,
    unlockSound,
} from '@/lib/messageSound';
import { fetchUnread } from '@/pages/Chat/api';

/**
 * The unread chat count for the sidebar's Chat badge and the header's messages button. Mounted once in
 * AppLayout; asks the server every POLL_MS, and the Chat page keeps it current while it's open.
 *
 * It also plays the new-message sound, on every page: `noteIncoming(id)` rings when someone else's message `id` is
 * newer than any seen so far. What was already there when the app opened stays silent.
 *
 * Calls ring and stay open on every page too: useChatCall.
 */
const POLL_MS = 3_000;
const EMPTY = { total: 0, conversations: 0 };

const ChatContext = createContext(null);

/** setInterval on a worker: browsers slow a background tab's own timers down to one a minute, too late for a call */
function everyMs(ms, run) {
    try {
        const url = URL.createObjectURL(new Blob([`setInterval(() => postMessage(0), ${ms})`], { type: 'text/javascript' }));
        const worker = new Worker(url);
        worker.onmessage = run;
        return () => {
            worker.terminate();
            URL.revokeObjectURL(url);
        };
    } catch {
        const id = window.setInterval(run, ms);
        return () => window.clearInterval(id);
    }
}

export function ChatProvider({ userId, children }) {
    const [unread, setUnread] = useState(EMPTY);
    const [soundOn, setSoundOn] = useState(() => !isSoundMuted());
    const call = useChatCall(userId);
    const { openCall, fetchCallEvents, noteLatestCallEvent } = call;
    // The newest message from someone else; null until the server's first answer
    const lastIncoming = useRef(null);

    const noteIncoming = useCallback(
        (id) => {
            if (lastIncoming.current === null || !id || id <= lastIncoming.current) return;
            lastIncoming.current = id;
            ringForMessage(id, userId);
        },
        [userId],
    );

    const toggleSound = useCallback(() => {
        const on = isSoundMuted();
        saveSoundMuted(!on);
        setSoundOn(on);
        // Lets them hear what they turned on
        if (on) playUnlockedMessageSound();
    }, []);

    const refreshUnread = useCallback(async () => {
        try {
            const latest = await fetchUnread();
            setUnread(latest);
            noteLatestCallEvent(latest.call_cursor);
            if (lastIncoming.current === null) lastIncoming.current = latest.last_incoming_id ?? 0;
            else noteIncoming(latest.last_incoming_id);
        } catch {
            // Tried again on the next poll
        }
    }, [noteIncoming, noteLatestCallEvent]);

    useEffect(() => {
        if (!userId) return undefined;

        window.addEventListener('pointerdown', unlockSound);
        window.addEventListener('pointerup', unlockSound);
        window.addEventListener('touchstart', unlockSound, { passive: true });
        window.addEventListener('mousemove', unlockSound, { passive: true });
        window.addEventListener('keydown', unlockSound);
        return () => {
            window.removeEventListener('pointerdown', unlockSound);
            window.removeEventListener('pointerup', unlockSound);
            window.removeEventListener('touchstart', unlockSound);
            window.removeEventListener('mousemove', unlockSound);
            window.removeEventListener('keydown', unlockSound);
        };
    }, [userId]);

    useEffect(() => {
        if (!userId) return undefined;

        lastIncoming.current = null;
        refreshUnread();
        const stopTimer = everyMs(POLL_MS, refreshUnread);
        const onVisible = () => document.visibilityState === 'visible' && refreshUnread();
        document.addEventListener('visibilitychange', onVisible);
        const channel = window.Echo?.private(`App.Models.User.${userId}`);
        channel?.listen('.chat.message.sent', (payload) => {
            if (!payload?.id || payload.sender_id === userId) return;
            noteIncoming(payload.id);
            refreshUnread();
            window.dispatchEvent(new CustomEvent('chat:message-sent', { detail: payload }));
        });
        channel?.listen('.chat.call.waiting', fetchCallEvents);

        return () => {
            stopCallRingtone();
            stopTimer();
            document.removeEventListener('visibilitychange', onVisible);
            window.Echo?.leave(`App.Models.User.${userId}`);
        };
    }, [userId, refreshUnread, noteIncoming, fetchCallEvents]);

    return (
        <ChatContext.Provider value={{ unread, setUnread, refreshUnread, noteIncoming, soundOn, toggleSound, openCall }}>
            {children}

            {call.incomingCall && !call.activeCall && (
                <IncomingCall
                    call={call.incomingCall}
                    userId={userId}
                    onJoin={() => openCall(call.incomingCall)}
                    onDecline={call.declineCall}
                />
            )}
            {call.activeCall && <CallWindow key={call.activeCall.roomName} call={call} userId={userId} />}
        </ChatContext.Provider>
    );
}

const NO_CHAT = { unread: EMPTY, setUnread: () => {}, refreshUnread: () => {}, noteIncoming: () => {}, soundOn: false, toggleSound: () => {}, openCall: () => {} };

/** { unread: { total, conversations }, setUnread, refreshUnread, noteIncoming, soundOn, toggleSound }; harmless outside the provider */
export function useChatUnread() {
    return useContext(ChatContext) ?? NO_CHAT;
}
