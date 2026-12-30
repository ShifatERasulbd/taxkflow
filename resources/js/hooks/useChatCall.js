import { useCallback, useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';

import useCallEvents from '@/hooks/useCallEvents';
import { startCallRingtone, stopCallRingtone } from '@/lib/messageSound';
import { addCallPeople, fetchCallStatus, signalCall } from '@/pages/Chat/api';

/**
 * Audio and video calls between up to 6 people (ChatCallController). Every browser has a "link" to each of the
 * others: { pc, session, stream }. The person with the lower id makes the offers of a link:
 *   - someone whose page is ready sends `join` to everyone, also after a reload;
 *   - the lower id answers a join with an offer on a new connection; the higher id answers with a join of its own.
 * The signals come through useCallEvents, with or without a websocket server.
 * `session` names a connection, so signals meant for one from before a reload are ignored.
 */

/**
 * This tab's call, kept in sessionStorage so a reload can bring it back:
 * { userId, state: 'incoming' | 'active', call, audioMuted, videoMuted }
 */
const CALL_KEY = 'chat:call';
const NOTICE_MS = 8_000;
// Candidates come in bursts; sent together they cost one request instead of ten
const ICE_BATCH_MS = 100;
// After this long without a connection, say so; it can still come about later
const CONNECT_LIMIT_MS = 20_000;
// How often to ask for call signals: while connecting, once everyone is connected, and then as a backup to a websocket
const PACE_CONNECTING_MS = 600;
const PACE_CONNECTED_MS = 2_000;
const PACE_WEBSOCKET_MS = 3_000;

const websocketUp = () => window.Echo?.connector?.pusher?.connection?.state === 'connected';

const readSavedCall = () => {
    try {
        return JSON.parse(window.sessionStorage.getItem(CALL_KEY));
    } catch {
        return null;
    }
};

const saveCall = (saved) => {
    try {
        if (saved) window.sessionStorage.setItem(CALL_KEY, JSON.stringify(saved));
        else window.sessionStorage.removeItem(CALL_KEY);
    } catch {
        // Storage is blocked: the call works, but won't survive a reload
    }
};

const updateSavedCall = (changes) => {
    const saved = readSavedCall();
    if (saved) saveCall({ ...saved, ...changes });
};

const normalizeSdp = ({ type, sdp }) => ({
    type,
    sdp: `${sdp.split(/\r\n|\r|\n/).filter((line) => line.trim()).join('\r\n')}\r\n`,
});

const pipeBytes = async (bytes, transform) =>
    new Uint8Array(await new Response(new Blob([bytes]).stream().pipeThrough(transform)).arrayBuffer());

/** A call description to send. Compressed: with video it is over 10 KB */
const packSdp = async (description) => {
    const { type, sdp } = normalizeSdp(description);
    if (typeof CompressionStream === 'undefined') return { type, sdp };
    const bytes = await pipeBytes(new TextEncoder().encode(sdp), new CompressionStream('deflate'));
    return { type, packed: btoa(String.fromCharCode(...bytes)) };
};

const unpackSdp = async (description) => {
    let sdp = description?.sdp;
    if (typeof description?.packed === 'string') {
        const bytes = Uint8Array.from(atob(description.packed), (char) => char.charCodeAt(0));
        sdp = new TextDecoder().decode(await pipeBytes(bytes, new DecompressionStream('deflate')));
    }
    if (!description?.type || typeof sdp !== 'string') throw new Error('The call connection was invalid.');
    return normalizeSdp({ type: description.type, sdp });
};

const lineOf = (pc, kind) => pc.getTransceivers().find((item) => item.receiver.track.kind === kind);
const wait = (ms) => new Promise((resolve) => window.setTimeout(resolve, ms));

/** The microphone, with the camera in a video call; whatever of the two there is. { stream, notice } */
async function openDevices(mode) {
    if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
        return { stream: new MediaStream(), notice: 'Microphone and camera access requires HTTPS or localhost.' };
    }
    const audio = { echoCancellation: true, noiseSuppression: true };
    const tries =
        mode === 'video'
            ? [
                  [{ audio, video: true }, ''],
                  [{ audio, video: false }, 'Your camera could not be used. You are in the call with sound only.'],
                  [{ audio: false, video: true }, 'Your microphone could not be used. The others can’t hear you.'],
              ]
            : [[{ audio, video: false }, '']];

    let failure;
    for (const [constraints, notice] of tries) {
        try {
            return { stream: await navigator.mediaDevices.getUserMedia(constraints), notice };
        } catch (error) {
            failure ??= error;
            // They said no: don't ask again
            if (error.name === 'NotAllowedError') break;
        }
    }
    const reason = failure.name === 'NotAllowedError' ? 'Microphone and camera access was denied.' : 'No working microphone or camera was found.';
    return { stream: new MediaStream(), notice: `${reason} You can still see and hear the others and share your screen.` };
}

export default function useChatCall(userId) {
    const [incomingCall, setIncomingCall] = useState(null);
    const [activeCall, setActiveCall] = useState(null);
    // Everyone in the call, oneself included: [{ id, name, joined }]
    const [people, setPeople] = useState([]);
    // What the others send, by id: { stream, video, screen: when they began sharing (0: not), connection }
    const [remotes, setRemotes] = useState({});
    // What one's own preview shows: { stream, audio, video }
    const [local, setLocal] = useState({ stream: null, audio: false, video: false });
    const [screenStream, setScreenStream] = useState(null);
    const [audioMuted, setAudioMuted] = useState(false);
    const [videoMuted, setVideoMuted] = useState(false);
    const [callError, setCallError] = useState('');

    const activeCallRef = useRef(null);
    const incomingCallRef = useRef(null);
    const peopleRef = useRef({ rev: 0, list: [] });
    const localStreamRef = useRef(null);
    const screenStreamRef = useRef(null);
    const linksRef = useRef(new Map());
    // Candidates that came before the connection they belong to, by person
    const pendingIceRef = useRef(new Map());
    // One person's signals are handled one after the other
    const queuesRef = useRef(new Map());
    // True once this page's `join` went out: before it, there's no sound or picture to connect
    const joinedRef = useRef(false);
    // Set below, as the signals' handlers need the functions in between
    const eventsRef = useRef(null);

    useEffect(() => {
        if (!callError) return undefined;
        const id = window.setTimeout(() => setCallError(''), NOTICE_MS);
        return () => window.clearTimeout(id);
    }, [callError]);

    const send = useCallback((signal, payload = {}, to = null) => {
        const call = activeCallRef.current;
        if (!call) return Promise.resolve(null);
        return signalCall(call.conversationId, call.roomName, signal, payload, to);
    }, []);

    const patchRemote = useCallback((id, changes) => {
        setRemotes((current) => ({ ...current, [id]: { ...current[id], ...changes } }));
    }, []);

    const dropLink = useCallback((id) => {
        linksRef.current.get(id)?.pc.close();
        linksRef.current.delete(id);
        pendingIceRef.current.delete(id);
        setRemotes(({ [id]: _gone, ...rest }) => rest);
    }, []);

    /** Takes a list from the server, unless a newer one came first */
    const applyPeople = useCallback(
        (latest) => {
            if (!latest || latest.rev <= peopleRef.current.rev) return;
            peopleRef.current = latest;
            setPeople(latest.list);
            const ids = latest.list.map((person) => person.id);
            [...linksRef.current.keys()].filter((id) => !ids.includes(id)).forEach(dropLink);
        },
        [dropLink],
    );

    const dismissIncoming = useCallback(() => {
        stopCallRingtone();
        incomingCallRef.current = null;
        setIncomingCall(null);
        if (!activeCallRef.current) saveCall(null);
    }, []);

    /** Closes everything on this side */
    const tearDown = useCallback(() => {
        activeCallRef.current = null;
        joinedRef.current = false;
        saveCall(null);
        [...linksRef.current.keys()].forEach(dropLink);
        pendingIceRef.current.clear();
        queuesRef.current.clear();
        peopleRef.current = { rev: 0, list: [] };
        [screenStreamRef, localStreamRef].forEach((ref) => {
            ref.current?.getTracks().forEach((track) => track.stop());
            ref.current = null;
        });
        setScreenStream(null);
        setLocal({ stream: null, audio: false, video: false });
        setPeople([]);
        setRemotes({});
        setActiveCall(null);
        dismissIncoming();
    }, [dropLink, dismissIncoming]);

    const closeCall = useCallback(() => {
        send('end').catch(() => {});
        tearDown();
    }, [send, tearDown]);

    const declineCall = useCallback(() => {
        const call = incomingCallRef.current;
        if (call) signalCall(call.conversationId, call.roomName, 'end').catch(() => {});
        dismissIncoming();
    }, [dismissIncoming]);

    /** A new connection to `id`, in place of any older one */
    const makeLink = useCallback(
        (id, session) => {
            linksRef.current.get(id)?.pc.close();
            const pc = new RTCPeerConnection({ iceServers: eventsRef.current?.iceServersRef.current ?? [] });
            const link = { pc, session, stream: null };
            linksRef.current.set(id, link);

            const screenTrack = screenStreamRef.current?.getVideoTracks()[0];
            const mine = localStreamRef.current;
            mine?.getAudioTracks().forEach((track) => pc.addTrack(track, mine));
            const picture = screenTrack ?? mine?.getVideoTracks()[0];
            if (picture) pc.addTrack(picture, mine ?? screenStreamRef.current);

            pc.ontrack = ({ track }) => {
                if (linksRef.current.get(id) !== link || link.stream?.getTracks().includes(track)) return;
                // A new stream each time: a player given an empty one doesn't start when only sound is added to it
                link.stream = new MediaStream([...(link.stream?.getTracks() ?? []), track]);
                patchRemote(id, { stream: link.stream });
            };
            let candidates = [];
            pc.onicecandidate = ({ candidate }) => {
                if (!candidate) return;
                if (!candidates.length) {
                    window.setTimeout(() => {
                        const batch = candidates;
                        candidates = [];
                        if (linksRef.current.get(id) === link) send('ice', { session, candidates: batch }, id).catch(() => {});
                    }, ICE_BATCH_MS);
                }
                candidates.push(candidate.toJSON());
            };
            pc.onconnectionstatechange = () => {
                if (linksRef.current.get(id) === link) patchRemote(id, { connection: pc.connectionState });
            };
            patchRemote(id, { stream: null, connection: 'connecting' });
            window.setTimeout(() => {
                if (linksRef.current.get(id) === link && ['new', 'connecting'].includes(pc.connectionState)) patchRemote(id, { connection: 'blocked' });
            }, CONNECT_LIMIT_MS);
            return link;
        },
        [patchRemote, send],
    );

    /** What goes with every offer and answer: which connection, and what the picture is */
    const describe = useCallback(
        async ({ pc, session }) => ({
            session,
            video: pc.getSenders().some((sender) => sender.track?.kind === 'video'),
            screen: Boolean(screenStreamRef.current),
            sdp: await packSdp(pc.localDescription),
        }),
        [],
    );

    const showPicture = useCallback((id, { video, screen }) => {
        setRemotes((current) => ({
            ...current,
            [id]: { ...current[id], video: video === true, screen: screen === true ? current[id]?.screen || Date.now() : 0 },
        }));
    }, []);

    const sendOffer = useCallback(
        async (id, link) => {
            const { pc } = link;
            const isCurrent = () => linksRef.current.get(id) === link;
            try {
                // After an earlier offer: its answer first
                for (let attempt = 0; attempt < 100 && pc.signalingState !== 'stable' && isCurrent(); attempt += 1) await wait(100);
                if (!isCurrent()) return;
                if (pc.signalingState !== 'stable') throw new Error('The call is still connecting. Please try again.');
                // Always both lines, so the other side can answer with sound or a screen this side doesn't have
                ['audio', 'video'].forEach((kind) => {
                    if (!lineOf(pc, kind)) pc.addTransceiver(kind, { direction: 'recvonly' });
                });
                await pc.setLocalDescription(await pc.createOffer());
                if (!isCurrent()) return;
                await send('offer', await describe(link), id);
            } catch (error) {
                if (isCurrent()) setCallError(error.message || 'Could not create the call connection.');
            }
        },
        [describe, send],
    );

    const addPendingIce = useCallback(async (id, { pc, session }) => {
        const waiting = (pendingIceRef.current.get(id) ?? []).filter((item) => item.session === session);
        pendingIceRef.current.delete(id);
        for (const { candidate } of waiting) await pc.addIceCandidate(candidate);
    }, []);

    const handleSignal = useCallback(
        async (id, signal, payload) => {
            if (signal === 'join') {
                // Not ready here yet: this side's own join will start it
                if (!joinedRef.current) return;
                if (userId < id) await sendOffer(id, makeLink(id, `${Date.now()}-${Math.random().toString(36).slice(2)}`));
                else await send('join', {}, id);
                return;
            }

            let link = linksRef.current.get(id);
            try {
                if (signal === 'offer') {
                    if (link?.session !== payload.session) link = makeLink(id, payload.session);
                    const { pc } = link;
                    // Both sides changed something at once: the lower id's offer goes first, then the other's again
                    const collided = pc.signalingState !== 'stable';
                    if (collided && userId < id) return;
                    await pc.setRemoteDescription(await unpackSdp(payload.sdp));
                    showPicture(id, payload);
                    await addPendingIce(id, link);
                    await pc.setLocalDescription(await pc.createAnswer());
                    if (linksRef.current.get(id) !== link) return;
                    await send('answer', await describe(link), id);
                    if (collided) sendOffer(id, link);
                } else if (signal === 'answer') {
                    if (link?.session !== payload.session || link.pc.signalingState !== 'have-local-offer') return;
                    await link.pc.setRemoteDescription(await unpackSdp(payload.sdp));
                    showPicture(id, payload);
                    await addPendingIce(id, link);
                } else if (signal === 'ice') {
                    const items = (payload.candidates ?? []).map((candidate) => ({ session: payload.session, candidate }));
                    pendingIceRef.current.set(id, [...(pendingIceRef.current.get(id) ?? []), ...items]);
                    if (link?.session === payload.session && link.pc.remoteDescription) await addPendingIce(id, link);
                }
            } catch (error) {
                // Replaced by a newer connection meanwhile
                if (linksRef.current.get(id) === link) setCallError(error.message || 'The call connection failed.');
            }
        },
        [userId, makeLink, sendOffer, send, showPicture, addPendingIce, describe],
    );

    const onCallSignal = useCallback(
        ({ room_name: room, sender_id: id, signal, payload = {} }) => {
            const call = activeCallRef.current;
            if (incomingCallRef.current?.roomName === room) {
                // The call is over, or was answered or declined in another tab
                if (payload.ended || (id === userId && ['join', 'end'].includes(signal))) dismissIncoming();
            }
            if (call?.roomName !== room || id === userId) return;

            if (signal === 'end') {
                const person = peopleRef.current.list.find((item) => item.id === id);
                if (person) toast.info(`${person.name} ${person.joined ? 'left the call' : 'declined the call'}.`);
            }
            if (payload.ended) {
                tearDown();
                return;
            }
            applyPeople(payload.people);
            const before = queuesRef.current.get(id) ?? Promise.resolve();
            queuesRef.current.set(
                id,
                before.then(() => (activeCallRef.current?.roomName === room ? handleSignal(id, signal, payload) : null)).catch(() => {}),
            );
        },
        [userId, dismissIncoming, tearDown, applyPeople, handleSignal],
    );

    const onCallStarted = useCallback(
        (payload) => {
            if (!payload?.room_name || payload.caller_id === userId) return;
            const call = {
                conversationId: payload.conversation_id,
                roomName: payload.room_name,
                mode: payload.mode,
                callerId: payload.caller_id,
                callerName: payload.caller_name,
                people: payload.people,
            };
            const saved = readSavedCall();
            // Being brought back after a reload
            if (saved?.state === 'active' && saved.call?.roomName === call.roomName) return;
            if (activeCallRef.current) {
                if (activeCallRef.current.roomName === call.roomName) return;
                // Busy in another call
                toast.info(`${call.callerName} tried to call you.`);
                signalCall(call.conversationId, call.roomName, 'end').catch(() => {});
                return;
            }
            incomingCallRef.current = call;
            setIncomingCall(call);
            saveCall({ userId, state: 'incoming', call });
            startCallRingtone();
        },
        [userId],
    );

    const connecting = people.some((person) => person.id !== userId && remotes[person.id]?.connection !== 'connected');
    const pace = !activeCall && !incomingCall ? 0 : connecting ? PACE_CONNECTING_MS : websocketUp() ? PACE_WEBSOCKET_MS : PACE_CONNECTED_MS;
    const events = useCallEvents({ userId, pace, onStarted: onCallStarted, onSignal: onCallSignal });
    eventsRef.current = events;

    /** `restored`: the saved call, when a reload brings it back */
    const openCall = useCallback(
        (call, restored = null) => {
            stopCallRingtone();
            incomingCallRef.current = null;
            setIncomingCall(null);
            activeCallRef.current = call;
            joinedRef.current = false;
            const audioOff = restored?.audioMuted ?? false;
            const videoOff = restored?.videoMuted ?? false;
            saveCall({ userId, state: 'active', call, audioMuted: audioOff, videoMuted: videoOff });
            setCallError('');
            setAudioMuted(audioOff);
            setVideoMuted(videoOff);
            peopleRef.current = { rev: 0, list: [] };
            applyPeople(call.people);
            setActiveCall(call);
        },
        [userId, applyPeople],
    );

    // Opens the microphone and camera, then tells the others this side is ready
    useEffect(() => {
        const call = activeCallRef.current;
        if (!activeCall || !call) return undefined;
        let cancelled = false;

        const join = async () => {
            const { stream, notice } = await openDevices(call.mode);
            if (cancelled) {
                stream.getTracks().forEach((track) => track.stop());
                return;
            }
            const saved = readSavedCall();
            stream.getAudioTracks().forEach((track) => { track.enabled = !saved?.audioMuted; });
            stream.getVideoTracks().forEach((track) => { track.enabled = !saved?.videoMuted; });
            localStreamRef.current = stream;
            setLocal({ stream, audio: stream.getAudioTracks().length > 0, video: stream.getVideoTracks().length > 0 });
            if (notice) setCallError(notice);

            // From here on this page gets every signal
            await eventsRef.current.ready();
            if (cancelled) return;
            joinedRef.current = true;
            try {
                const answer = await send('join');
                if (!cancelled) applyPeople(answer?.people);
            } catch (error) {
                if (cancelled) return;
                if (error.status === 410) {
                    toast.info('The call has ended.');
                    tearDown();
                } else {
                    setCallError(error.message);
                }
            }
        };
        join();

        return () => {
            cancelled = true;
        };
    }, [activeCall, send, applyPeople, tearDown]);

    // Brings back the call this tab was in, or was being rung for, before a reload
    useEffect(() => {
        const saved = readSavedCall();
        if (!userId || !saved?.call || saved.userId !== userId) return undefined;
        let cancelled = false;

        const restore = async () => {
            // If the server can't be asked now: joining asks it again
            let status = { active: true, joined: false, people: saved.call.people };
            try {
                status = await fetchCallStatus(saved.call.conversationId, saved.call.roomName);
            } catch (error) {
                if ([403, 404].includes(error.status)) status.active = false;
            }
            // Left alone if another call started or this one was declined meanwhile
            if (cancelled || activeCallRef.current || readSavedCall()?.call?.roomName !== saved.call.roomName) return;
            const call = { ...saved.call, people: status.people };
            if (status.active && saved.state === 'active') {
                openCall(call, saved);
            } else if (status.active && !status.joined) {
                incomingCallRef.current = call;
                setIncomingCall(call);
                startCallRingtone();
            } else {
                saveCall(null);
            }
        };
        restore();

        return () => {
            cancelled = true;
        };
    }, [userId, openCall]);

    /** Sends `track` (null: nothing) as this side's picture to everyone */
    const sendPicture = useCallback(
        async (track) => {
            await Promise.all(
                [...linksRef.current].map(async ([id, link]) => {
                    const { pc } = link;
                    const line = lineOf(pc, 'video');
                    if (line) {
                        await line.sender.replaceTrack(track);
                        if (track && !line.direction.includes('send')) line.direction = 'sendrecv';
                    } else if (track) {
                        pc.addTrack(track, localStreamRef.current);
                    }
                    await sendOffer(id, link);
                }),
            );
        },
        [sendOffer],
    );

    const stopScreenShare = useCallback(async () => {
        if (!screenStreamRef.current) return;
        screenStreamRef.current.getTracks().forEach((track) => track.stop());
        screenStreamRef.current = null;
        setScreenStream(null);
        try {
            await sendPicture(localStreamRef.current?.getVideoTracks()[0] ?? null);
        } catch (error) {
            setCallError(error.message || 'Could not stop screen sharing.');
        }
    }, [sendPicture]);

    const startScreenShare = useCallback(async () => {
        if (!window.isSecureContext || !navigator.mediaDevices?.getDisplayMedia) {
            setCallError('Screen sharing requires HTTPS or localhost.');
            return;
        }
        const room = activeCallRef.current?.roomName;
        setCallError('');
        try {
            const stream = await navigator.mediaDevices.getDisplayMedia({
                video: { frameRate: { ideal: 30, max: 60 } },
                audio: false,
            });
            // The call ended while they were choosing
            if (!room || activeCallRef.current?.roomName !== room) {
                stream.getTracks().forEach((track) => track.stop());
                return;
            }
            const track = stream.getVideoTracks()[0];
            screenStreamRef.current = stream;
            setScreenStream(stream);
            track.onended = () => {
                if (screenStreamRef.current === stream) stopScreenShare();
            };
            await sendPicture(track);
        } catch (error) {
            setCallError(
                error.name === 'NotAllowedError'
                    ? 'Screen sharing was cancelled or permission was denied.'
                    : error.message || 'Could not start screen sharing.',
            );
        }
    }, [sendPicture, stopScreenShare]);

    const toggleAudio = useCallback(() => {
        const muted = !audioMuted;
        localStreamRef.current?.getAudioTracks().forEach((track) => { track.enabled = !muted; });
        setAudioMuted(muted);
        updateSavedCall({ audioMuted: muted });
    }, [audioMuted]);

    const toggleVideo = useCallback(() => {
        const muted = !videoMuted;
        localStreamRef.current?.getVideoTracks().forEach((track) => { track.enabled = !muted; });
        setVideoMuted(muted);
        updateSavedCall({ videoMuted: muted });
    }, [videoMuted]);

    /** Rings someone else into the call; throws the server's reason when it can't */
    const addPerson = useCallback(
        async (id) => {
            const call = activeCallRef.current;
            if (!call) return;
            const { people: latest } = await addCallPeople(call.conversationId, call.roomName, [id]);
            if (activeCallRef.current?.roomName === call.roomName) applyPeople(latest);
        },
        [applyPeople],
    );

    return {
        incomingCall,
        activeCall,
        people,
        remotes,
        local,
        screenStream,
        audioMuted,
        videoMuted,
        callError,
        setCallError,
        openCall,
        closeCall,
        declineCall,
        fetchCallEvents: events.fetchNow,
        noteLatestCallEvent: events.noteLatest,
        startScreenShare,
        stopScreenShare,
        toggleAudio,
        toggleVideo,
        addPerson,
    };
}
