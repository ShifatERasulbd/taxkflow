import { useCallback, useEffect, useRef, useState } from 'react';
import { Maximize, Mic, MicOff, Minimize, MonitorOff, MonitorUp, Phone, PhoneOff, Search, UserPlus, Video, VideoOff, X } from 'lucide-react';

import { initialsOf } from '@/components/chat/ChatAvatar';
import { useAppContext } from '@/context/AppContext';
import { cn } from '@/lib/utils';
import { fetchContacts } from '@/pages/Chat/api';

const CONTROLS_MS = 3_000;
// ChatCallService::MAX_PEOPLE
const MAX_PEOPLE = 6;

/** The card that rings: who is calling, Decline and Join call */
export function IncomingCall({ call, userId, onJoin, onDecline }) {
    const others = (call.people?.list ?? []).filter((person) => person.id !== userId && person.id !== call.callerId);

    return (
        <div className="fixed bottom-5 right-5 z-[100] w-[min(360px,calc(100vw-2.5rem))] rounded-2xl border border-violet-200 bg-white p-4 shadow-2xl">
            <div className="flex items-center gap-3">
                <span className="flex size-11 shrink-0 items-center justify-center rounded-full bg-violet-600 text-white">
                    {call.mode === 'video' ? <Video className="size-5" /> : <Phone className="size-5" />}
                </span>
                <div className="min-w-0 flex-1">
                    <p className="font-semibold text-slate-900">{call.callerName}</p>
                    <p className="truncate text-sm text-muted-foreground">
                        Incoming {call.mode} call{others.length ? ` with ${others.map((person) => person.name).join(', ')}` : ''}
                    </p>
                </div>
            </div>
            <div className="mt-4 flex justify-end gap-2">
                <button type="button" className="rounded-lg border px-4 py-2 text-sm font-medium" onClick={onDecline}>
                    <PhoneOff className="mr-1.5 inline size-4" /> Decline
                </button>
                <button type="button" className="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-medium text-white" onClick={onJoin}>
                    Join call
                </button>
            </div>
        </div>
    );
}

const statusOf = (person, remote) => {
    if (!person.joined) return 'Ringing…';
    if (['failed', 'disconnected'].includes(remote?.connection)) return 'Connection lost';
    if (remote?.connection === 'blocked') return 'Couldn’t connect';
    return remote?.connection === 'connected' ? '' : 'Connecting…';
};

/** One of the others: their picture, or their initials. The video element stays, as it also plays their sound. */
function PersonTile({ person, remote, className, style, small = false, onDoubleClick }) {
    const videoRef = useRef(null);
    const stream = remote?.stream;
    const status = statusOf(person, remote);

    useEffect(() => {
        const video = videoRef.current;
        if (!video || !stream) return undefined;
        video.srcObject = stream;
        // After a reload the browser may refuse sound until the page is clicked
        const play = () => video.play().catch(() => {});
        video.play().catch((error) => {
            if (error.name === 'NotAllowedError') window.addEventListener('pointerdown', play, { once: true });
        });
        return () => window.removeEventListener('pointerdown', play);
    }, [stream]);

    return (
        <div data-person={person.id} className={cn('overflow-hidden bg-slate-900', className)} style={style} onDoubleClick={onDoubleClick}>
            <video ref={videoRef} autoPlay playsInline className={remote?.video ? 'size-full object-contain' : 'hidden'} />
            {!remote?.video && (
                <div className="flex size-full items-center justify-center">
                    <span
                        className={cn(
                            'flex items-center justify-center rounded-full bg-violet-600 font-semibold',
                            small ? 'size-12 text-base' : 'size-24 text-3xl',
                            !person.joined && 'animate-pulse',
                        )}
                    >
                        {initialsOf(person.name)}
                    </span>
                </div>
            )}
            {!remote?.screen && (
                <p className="absolute bottom-2 left-2 max-w-[calc(100%-1rem)] truncate rounded-md bg-slate-950/70 px-2 py-1 text-xs">
                    {person.name}
                    {status && <span className="text-slate-300"> · {status}</span>}
                </p>
            )}
        </div>
    );
}

/** Inside the call window, not a dialog: a dialog wouldn't show in full screen */
function AddPeoplePanel({ people, onAdd, onClose }) {
    const [contacts, setContacts] = useState(null);
    const [search, setSearch] = useState('');
    const [adding, setAdding] = useState(null);
    const [error, setError] = useState('');
    const full = people.length >= MAX_PEOPLE;

    useEffect(() => {
        let cancelled = false;
        fetchContacts()
            .then((list) => !cancelled && setContacts(list))
            .catch((failure) => {
                if (cancelled) return;
                setContacts([]);
                setError(failure.message);
            });
        return () => {
            cancelled = true;
        };
    }, []);

    const add = async (id) => {
        setAdding(id);
        setError('');
        try {
            await onAdd(id);
        } catch (failure) {
            setError(failure.message || 'Could not add this person.');
        } finally {
            setAdding(null);
        }
    };

    const term = search.trim().toLowerCase();
    const shown = (contacts ?? [])
        .filter((person) => !term || `${person.name} ${person.email} ${person.department ?? ''}`.toLowerCase().includes(term))
        .sort((a, b) => Number(b.online) - Number(a.online));

    return (
        <aside
            role="dialog"
            aria-label="Add people"
            className="absolute inset-y-4 right-4 z-30 flex w-[min(340px,calc(100vw-2rem))] flex-col rounded-2xl border border-slate-700 bg-slate-900 shadow-2xl"
            onKeyDown={(event) => event.key === 'Escape' && onClose()}
        >
            <div className="flex items-center justify-between px-4 pt-4">
                <div>
                    <p className="font-semibold">Add people</p>
                    <p className="text-xs text-slate-400">{people.length} of {MAX_PEOPLE} in this call</p>
                </div>
                <button type="button" aria-label="Close" className="flex size-8 items-center justify-center rounded-full hover:bg-slate-800" onClick={onClose}>
                    <X className="size-4" />
                </button>
            </div>
            <label className="mx-4 mt-3 flex items-center gap-2 rounded-full border border-slate-700 bg-slate-950 px-3 focus-within:border-violet-500">
                <Search className="size-4 text-slate-400" />
                <input
                    autoFocus
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                    placeholder="Search people…"
                    aria-label="Search people"
                    className="h-10 min-w-0 flex-1 border-0 bg-transparent text-sm text-white outline-none placeholder:text-slate-500 focus:ring-0"
                />
            </label>
            {error && <p role="alert" className="mx-4 mt-3 rounded-lg bg-red-950 px-3 py-2 text-xs text-red-200">{error}</p>}
            <ul className="mt-2 min-h-0 flex-1 overflow-y-auto px-2 pb-3">
                {contacts === null && <li className="px-2 py-6 text-center text-sm text-slate-400">Loading…</li>}
                {contacts !== null && !shown.length && <li className="px-2 py-6 text-center text-sm text-slate-400">No one found.</li>}
                {shown.map((person) => {
                    const inCall = people.find((item) => item.id === person.id);
                    return (
                        <li key={person.id} className="flex items-center gap-3 rounded-xl px-2 py-2">
                            <span className="relative flex size-9 shrink-0 items-center justify-center rounded-full bg-violet-600 text-xs font-semibold">
                                {initialsOf(person.name)}
                                {person.online && <span className="absolute -bottom-0.5 -right-0.5 size-3 rounded-full border-2 border-slate-900 bg-emerald-500" />}
                            </span>
                            <div className="min-w-0 flex-1">
                                <p className="truncate text-sm font-medium">{person.name}</p>
                                <p className="truncate text-xs text-slate-400">{person.department || person.email}</p>
                            </div>
                            {inCall || !person.online ? (
                                <span className="shrink-0 text-xs text-slate-400">{!inCall ? 'Offline' : inCall.joined ? 'In call' : 'Ringing…'}</span>
                            ) : (
                                <button
                                    type="button"
                                    aria-label={`Add ${person.name}`}
                                    disabled={full || adding !== null}
                                    className="shrink-0 rounded-full bg-violet-600 px-3 py-1.5 text-xs font-medium hover:bg-violet-700 disabled:opacity-50"
                                    onClick={() => add(person.id)}
                                >
                                    {adding === person.id ? 'Adding…' : 'Add'}
                                </button>
                            )}
                        </li>
                    );
                })}
            </ul>
            {full && <p className="border-t border-slate-800 px-4 py-3 text-xs text-slate-400">The call is full.</p>}
        </aside>
    );
}

const GRID = { 1: 'grid-cols-1', 2: 'grid-cols-1 sm:grid-cols-2', 3: 'grid-cols-2', 4: 'grid-cols-2', 5: 'grid-cols-2 lg:grid-cols-3' };
const ROUND = 'flex size-12 items-center justify-center rounded-full disabled:opacity-40';

/**
 * The call. `call` is useChatCall()'s result. A shared screen fills the window; the controls and the other people then
 * hide while the mouse rests.
 */
export default function CallWindow({ call, userId }) {
    const { activeCall, people, remotes, local, screenStream, audioMuted, videoMuted, callError, setCallError } = call;
    const { hasPermission } = useAppContext();
    const [controlsShown, setControlsShown] = useState(true);
    const [fullscreen, setFullscreen] = useState(false);
    const [adding, setAdding] = useState(false);
    const rootRef = useRef(null);
    const timerRef = useRef(null);
    const localVideoRef = useRef(null);

    const others = people.filter((person) => person.id !== userId);
    // Whoever began sharing last
    const sharer = others.filter((person) => remotes[person.id]?.screen).sort((a, b) => remotes[b.id].screen - remotes[a.id].screen)[0];
    const watching = Boolean(sharer);
    const small = others.filter((person) => person !== sharer);

    const showControls = useCallback(() => {
        setControlsShown(true);
        window.clearTimeout(timerRef.current);
        timerRef.current = window.setTimeout(() => setControlsShown(false), CONTROLS_MS);
    }, []);

    const toggleFullscreen = () => {
        const change = document.fullscreenElement ? document.exitFullscreen() : rootRef.current?.requestFullscreen?.();
        change?.catch(() => setCallError('The browser did not allow full screen.'));
    };

    useEffect(() => {
        const onChange = () => setFullscreen(Boolean(rootRef.current) && document.fullscreenElement === rootRef.current);
        document.addEventListener('fullscreenchange', onChange);
        return () => document.removeEventListener('fullscreenchange', onChange);
    }, []);

    useEffect(() => {
        if (!watching) return undefined;
        const root = rootRef.current;
        showControls();
        return () => {
            window.clearTimeout(timerRef.current);
            // Nobody shares any more
            if (root && document.fullscreenElement === root) document.exitFullscreen().catch(() => {});
        };
    }, [watching, showControls]);

    // One's own picture: the shared screen, else the camera
    const preview = screenStream ?? (local.video ? local.stream : null);
    useEffect(() => {
        if (localVideoRef.current) localVideoRef.current.srcObject = preview;
    }, [preview]);

    const hidden = watching && !controlsShown && !callError && !adding;
    const fade = cn('transition-opacity duration-300', hidden && 'pointer-events-none opacity-0');
    const wake = watching ? showControls : undefined;

    return (
        <div
            ref={rootRef}
            className={cn('fixed inset-0 z-[110] flex flex-col bg-slate-950 text-white', hidden && 'cursor-none')}
            onPointerMove={wake}
            onPointerDown={wake}
            onFocus={wake}
        >
            <header
                className={cn(
                    'flex h-16 shrink-0 items-center justify-between gap-4 px-5',
                    watching && ['absolute inset-x-0 top-0 z-20 bg-gradient-to-b from-slate-950/90 to-transparent', fade],
                )}
            >
                <div className="min-w-0">
                    <p className="truncate font-semibold">{others.map((person) => person.name).join(', ') || 'Call'}</p>
                    <p className="text-xs text-slate-400">
                        {watching ? `${sharer.name} is sharing their screen` : activeCall.mode === 'video' ? 'Video call' : 'Voice call'}
                    </p>
                </div>
                {callError && <p role="alert" className="rounded-lg bg-red-950 px-3 py-2 text-xs text-red-200">{callError}</p>}
            </header>

            {!window.isSecureContext && (
                <p role="note" className="mx-5 shrink-0 rounded-lg bg-amber-950 px-3 py-2 text-xs text-amber-200">
                    Your browser blocks the microphone, camera and screen sharing on this page because its address starts with http://.
                    The others can’t hear or see you, and the call may not connect. Open the site with https:// to talk.
                </p>
            )}

            {/* The same tiles in both layouts, so the sound carries on when someone starts or stops sharing */}
            <div className={cn('relative min-h-0 flex-1', !watching && ['grid auto-rows-fr gap-3 p-4', GRID[others.length] ?? GRID[5]])}>
                {others.map((person) => {
                    const isSharer = person === sharer;
                    const isSmall = watching && !isSharer;
                    return (
                        <PersonTile
                            key={person.id}
                            person={person}
                            remote={remotes[person.id]}
                            small={isSmall}
                            onDoubleClick={isSharer ? toggleFullscreen : undefined}
                            className={cn(
                                isSharer && 'absolute inset-0 bg-black',
                                isSmall && ['absolute right-5 z-10 h-24 w-40 rounded-xl border border-slate-700 shadow-xl', fade],
                                !watching && 'relative min-h-0 rounded-2xl',
                            )}
                            style={isSmall ? { top: `${4.5 + small.indexOf(person) * 6.5}rem` } : undefined}
                        />
                    );
                })}
                {preview && (
                    <video
                        ref={localVideoRef}
                        autoPlay
                        muted
                        playsInline
                        aria-label="Your picture"
                        className={cn(
                            'absolute bottom-8 right-8 z-10 h-36 w-56 rounded-xl border-2 border-slate-700 bg-slate-900 shadow-xl',
                            screenStream ? 'object-contain' : 'object-cover',
                            fade,
                        )}
                    />
                )}
            </div>

            <footer
                className={cn(
                    'flex h-24 shrink-0 items-center justify-center gap-4',
                    watching && ['absolute inset-x-0 bottom-0 z-20 bg-gradient-to-t from-slate-950/90 to-transparent', fade],
                )}
            >
                <button
                    type="button"
                    disabled={!local.audio}
                    aria-label={audioMuted ? 'Unmute microphone' : 'Mute microphone'}
                    title={local.audio ? undefined : 'No microphone'}
                    className={cn(ROUND, 'bg-slate-800 hover:bg-slate-700')}
                    onClick={call.toggleAudio}
                >
                    {audioMuted || !local.audio ? <MicOff className="size-5" /> : <Mic className="size-5" />}
                </button>
                {activeCall.mode === 'video' && (
                    <button
                        type="button"
                        disabled={!local.video}
                        aria-label={videoMuted ? 'Turn camera on' : 'Turn camera off'}
                        title={local.video ? undefined : 'No camera'}
                        className={cn(ROUND, 'bg-slate-800 hover:bg-slate-700')}
                        onClick={call.toggleVideo}
                    >
                        {videoMuted || !local.video ? <VideoOff className="size-5" /> : <Video className="size-5" />}
                    </button>
                )}
                <button
                    type="button"
                    aria-label={screenStream ? 'Stop screen sharing' : 'Share screen'}
                    title={screenStream ? 'Stop sharing' : 'Share screen'}
                    className={cn(ROUND, screenStream ? 'bg-violet-600 hover:bg-violet-700' : 'bg-slate-800 hover:bg-slate-700')}
                    onClick={screenStream ? call.stopScreenShare : call.startScreenShare}
                >
                    {screenStream ? <MonitorOff className="size-5" /> : <MonitorUp className="size-5" />}
                </button>
                {hasPermission('create-chat') && (
                    <button
                        type="button"
                        aria-label="Add people"
                        aria-expanded={adding}
                        title="Add people"
                        className={cn(ROUND, adding ? 'bg-violet-600 hover:bg-violet-700' : 'bg-slate-800 hover:bg-slate-700')}
                        onClick={() => setAdding((open) => !open)}
                    >
                        <UserPlus className="size-5" />
                    </button>
                )}
                {watching && (
                    <button
                        type="button"
                        aria-label={fullscreen ? 'Exit full screen' : 'Full screen'}
                        title={fullscreen ? 'Exit full screen' : 'Full screen'}
                        className={cn(ROUND, 'bg-slate-800 hover:bg-slate-700')}
                        onClick={toggleFullscreen}
                    >
                        {fullscreen ? <Minimize className="size-5" /> : <Maximize className="size-5" />}
                    </button>
                )}
                <button
                    type="button"
                    aria-label="End call"
                    title="Leave the call"
                    className="flex size-14 items-center justify-center rounded-full bg-red-600 hover:bg-red-700"
                    onClick={call.closeCall}
                >
                    <PhoneOff className="size-6" />
                </button>
            </footer>

            {adding && <AddPeoplePanel people={people} onAdd={call.addPerson} onClose={() => setAdding(false)} />}
        </div>
    );
}
