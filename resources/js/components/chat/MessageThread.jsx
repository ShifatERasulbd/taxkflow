import { useCallback, useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import { ArrowLeft, File as FileIcon, Info, Loader2, Paperclip, Pencil, Phone, Reply, SendHorizontal, Sparkles, Upload, Video, X } from 'lucide-react';
import { toast } from 'sonner';

import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';
import { deleteMessage, editMessage, fetchMessages, markRead, reactToMessage, sendMessage, startCall } from '@/pages/Chat/api';
import ChatAvatar from './ChatAvatar';
import { useChatUnread } from '@/context/ChatContext';
import ChatInfoSheet from './ChatInfoSheet';
import IntelligencePanel from './IntelligencePanel';
import {
    ATTACHMENT_EXTENSIONS,
    MAX_ATTACHMENT_BYTES,
    MAX_ATTACHMENTS,
    MAX_TOTAL_ATTACHMENT_BYTES,
    asQuote,
    dayLabel,
    extensionOf,
    fileSize,
    quoteText,
    sameDay,
} from './format';
import MessageBubble, { ImageViewer, SystemLine } from './MessageBubble';

/** New, edited, deleted and reacted-to messages are asked for this often while the chat is open and visible */
const POLL_MS = 3000;
const MAX_LENGTH = 5000;
/** Messages by the same person this close together run on without their name again */
const RUN_MS = 5 * 60_000;
/** Within this of the bottom, new messages scroll into view */
const NEAR_BOTTOM_PX = 120;
const PREVIEWABLE = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp', 'image/avif'];

const isSaved = (m) => typeof m.id === 'number';
const hasFiles = (e) => Array.from(e.dataTransfer?.types ?? []).includes('Files');

/** Adds or replaces by id, oldest first; messages still being sent stay last */
function merge(list, incoming) {
    if (!incoming.length) return list;
    const byId = new Map(list.map((m) => [m.id, m]));
    incoming.forEach((m) => byId.set(m.id, m));
    return [...byId.values()].sort((a, b) => Number(!isSaved(a)) - Number(!isSaved(b)) || (isSaved(a) ? a.id - b.id : 0));
}

/** The reactions after the user picks `emoji` (one each: another replaces theirs, the same one takes it off) */
function toggleReaction(reactions, emoji, myName) {
    const before = reactions.find((r) => r.mine)?.emoji;
    let next = reactions
        .map((r) => (r.mine ? { ...r, count: r.count - 1, mine: false, users: r.users.filter((u) => u !== myName) } : r))
        .filter((r) => r.count > 0);
    if (before !== emoji) {
        next = next.some((r) => r.emoji === emoji)
            ? next.map((r) => (r.emoji === emoji ? { ...r, count: r.count + 1, mine: true, users: [...r.users, myName] } : r))
            : [...next, { emoji, count: 1, mine: true, users: [myName] }];
    }
    return next;
}

/**
 * The right pane of Chat: one chat's messages and the box to write in. Loads the latest page, asks every few
 * seconds what changed, marks what's on screen as read, and shows "Seen" under the user's latest message.
 * Messages can carry files and images (paperclip, paste or drop), answer an earlier message, and get reactions.
 * `onActivity(conversationId, message)` and `onRead(conversationId)` keep the chat list current.
 */
export default function MessageThread({ conversation, me, canManageGroup = true, onActivity, onRead, onConversationChange, onLeft, onBack }) {
    const id = conversation.id;
    const isGroup = conversation.type === 'group';

    const [messages, setMessages] = useState([]);
    const [participants, setParticipants] = useState(conversation.participants ?? []);
    const [hasMore, setHasMore] = useState(false);
    const [loading, setLoading] = useState(true);
    const [loadingOlder, setLoadingOlder] = useState(false);
    const [loadError, setLoadError] = useState('');
    const [draft, setDraft] = useState('');
    const [files, setFiles] = useState([]); // [{ key, file, previewUrl }]
    const [replyTo, setReplyTo] = useState(null);
    const [editing, setEditing] = useState(null);
    const [toDelete, setToDelete] = useState(null);
    const [deleting, setDeleting] = useState(false);
    const [infoOpen, setInfoOpen] = useState(false);
    const [firstUnreadId, setFirstUnreadId] = useState(null);
    const [viewing, setViewing] = useState(null);
    const [dragging, setDragging] = useState(false);
    const [highlightId, setHighlightId] = useState(null);
    // Intelligence: writes a professional message from a topic, or improves the draft (IntelligencePanel)
    const [assistOpen, setAssistOpen] = useState(false);

    const { noteIncoming, openCall } = useChatUnread();
    const scrollRef = useRef(null);
    const inputRef = useRef(null);
    const fileInputRef = useRef(null);
    const since = useRef(null);
    const stick = useRef(true);
    const anchor = useRef(null);
    const lastMarked = useRef(0);
    const previews = useRef(new Set());

    // The parent's copy changes on rename / add / remove
    useEffect(() => {
        setParticipants(conversation.participants ?? []);
    }, [conversation.participants]);

    // Free the picked images' previews when the chat closes
    useEffect(() => {
        const urls = previews.current;
        return () => urls.forEach((url) => URL.revokeObjectURL(url));
    }, []);

    // The latest page
    useEffect(() => {
        let alive = true;
        fetchMessages(id)
            .then((d) => {
                if (!alive) return;
                const myRead = d.participants.find((p) => p.id === me.id)?.last_read_message_id ?? 0;
                setFirstUnreadId(d.messages.find((m) => m.id > myRead && !m.mine && m.kind === 'text')?.id ?? null);
                setMessages(d.messages);
                setHasMore(Boolean(d.has_more));
                setParticipants(d.participants);
                since.current = d.server_time;
            })
            .catch((e) => alive && setLoadError(e.message || 'Failed to load the messages.'))
            .finally(() => alive && setLoading(false));
        return () => {
            alive = false;
        };
    }, [id, me.id]);

    // What changed since the last answer
    const poll = useCallback(async () => {
        if (!since.current || document.visibilityState !== 'visible') return;
        try {
            const d = await fetchMessages(id, { since: since.current });
            since.current = d.server_time;
            setParticipants(d.participants);
            if (d.messages.length) {
                setMessages((prev) => merge(prev, d.messages));
                onActivity(id, d.messages[d.messages.length - 1]);
                d.messages.forEach((m) => !m.mine && m.kind === 'text' && !m.deleted && noteIncoming(m.id));
            }
        } catch {
            // Tried again on the next poll
        }
    }, [id, onActivity, noteIncoming]);

    useEffect(() => {
        if (loading || loadError) return undefined;
        let busy = false;
        const tick = async () => {
            if (busy) return;
            busy = true;
            await poll();
            busy = false;
        };
        const timer = window.setInterval(tick, POLL_MS);
        const onVisible = () => document.visibilityState === 'visible' && tick();
        document.addEventListener('visibilitychange', onVisible);
        const onRealtimeMessage = (event) => {
            if (event.detail?.conversation_id === id) tick();
        };
        window.addEventListener('chat:message-sent', onRealtimeMessage);
        return () => {
            window.clearInterval(timer);
            document.removeEventListener('visibilitychange', onVisible);
            window.removeEventListener('chat:message-sent', onRealtimeMessage);
        };
    }, [loading, loadError, poll, id]);

    // Keep the view at the bottom as messages come in (unless the user scrolled up to read), and in place
    // when older ones are added above
    useLayoutEffect(() => {
        const el = scrollRef.current;
        if (!el) return;
        if (anchor.current !== null) {
            el.scrollTop = el.scrollHeight - anchor.current;
            anchor.current = null;
        } else if (stick.current) {
            el.scrollTop = el.scrollHeight;
        }
    }, [messages, loading]);

    // Mark what's on screen as read
    useEffect(() => {
        const last = [...messages].reverse().find(isSaved);
        if (!last || last.id <= lastMarked.current || document.visibilityState !== 'visible') return;
        lastMarked.current = last.id;
        markRead(id, last.id)
            .then(() => onRead(id))
            .catch(() => {
                lastMarked.current = 0;
            });
    }, [messages, id, onRead]);

    const handleScroll = () => {
        const el = scrollRef.current;
        if (el) stick.current = el.scrollHeight - el.scrollTop - el.clientHeight < NEAR_BOTTOM_PX;
    };

    const focusInput = () => requestAnimationFrame(() => inputRef.current?.focus());

    const loadOlder = async () => {
        const oldest = messages.find(isSaved);
        if (!oldest) return;
        setLoadingOlder(true);
        try {
            const d = await fetchMessages(id, { before: oldest.id });
            anchor.current = scrollRef.current ? scrollRef.current.scrollHeight - scrollRef.current.scrollTop : null;
            setMessages((prev) => merge(prev, d.messages));
            setHasMore(Boolean(d.has_more));
        } catch (e) {
            toast.error(e.message || 'Could not load earlier messages.');
        } finally {
            setLoadingOlder(false);
        }
    };

    /* ---- files ---- */

    const previewOf = (file) => {
        if (!PREVIEWABLE.includes(file.type)) return null;
        const url = URL.createObjectURL(file);
        previews.current.add(url);
        return url;
    };

    const freePreviews = (list) =>
        list.forEach((f) => {
            if (f.previewUrl) {
                URL.revokeObjectURL(f.previewUrl);
                previews.current.delete(f.previewUrl);
            }
        });

    const addFiles = (fileList) => {
        const incoming = Array.from(fileList ?? []);
        if (!incoming.length) return;
        if (editing) {
            toast.error('Finish editing before attaching files.');
            return;
        }

        const problems = [];
        let total = files.reduce((sum, f) => sum + f.file.size, 0);
        const accepted = incoming.filter((file) => {
            if (!ATTACHMENT_EXTENSIONS.includes(extensionOf(file.name))) {
                problems.push(`${file.name}: this kind of file can't be sent (images, videos, audio, PDFs, Office files, text and zip files can).`);
                return false;
            }
            if (file.size > MAX_ATTACHMENT_BYTES) {
                problems.push(`${file.name}: larger than ${fileSize(MAX_ATTACHMENT_BYTES)}.`);
                return false;
            }
            if (total + file.size > MAX_TOTAL_ATTACHMENT_BYTES) {
                problems.push(`${file.name}: the files would be more than ${fileSize(MAX_TOTAL_ATTACHMENT_BYTES)} together.`);
                return false;
            }
            total += file.size;
            return true;
        });
        const room = Math.max(0, MAX_ATTACHMENTS - files.length);
        if (accepted.length > room) problems.push(`You can attach at most ${MAX_ATTACHMENTS} files at a time.`);

        const picked = accepted.slice(0, room).map((file, i) => ({ key: `${Date.now()}-${i}-${file.name}`, file, previewUrl: previewOf(file) }));
        if (picked.length) setFiles((prev) => [...prev, ...picked]);
        if (problems.length) toast.error(problems.join(' '));
        focusInput();
    };

    const removeFile = (key) =>
        setFiles((prev) => {
            freePreviews(prev.filter((f) => f.key === key));
            return prev.filter((f) => f.key !== key);
        });

    const handlePaste = (e) => {
        const pasted = e.clipboardData?.files;
        if (!pasted?.length) return;
        addFiles(pasted);
        if (!e.clipboardData.getData('text/plain')) e.preventDefault();
    };

    /* ---- reply / edit ---- */

    const startReply = (m) => {
        if (editing) {
            setEditing(null);
            setDraft('');
        }
        setReplyTo(m);
        focusInput();
    };

    const startEdit = (m) => {
        if (files.length) {
            toast.error('Send or remove the attached files first.');
            return;
        }
        setReplyTo(null);
        setEditing(m);
        setDraft(m.body ?? '');
        focusInput();
    };

    const cancelEdit = () => {
        setEditing(null);
        setDraft('');
    };

    /** Scroll to a replied-to message and flash it */
    const jumpTo = (messageId) => {
        const el = document.getElementById(`chat-msg-${messageId}`);
        if (!el) {
            toast.info('That message is further up: load earlier messages to see it.');
            return;
        }
        el.scrollIntoView({ behavior: 'smooth', block: 'center' });
        setHighlightId(messageId);
        window.setTimeout(() => setHighlightId((current) => (current === messageId ? null : current)), 1600);
    };

    /* ---- send, edit, delete, react ---- */

    const submit = async () => {
        const body = draft.trim();

        if (editing) {
            if (!body) return;
            const target = editing;
            setEditing(null);
            setDraft('');
            try {
                const saved = await editMessage(target.id, body);
                setMessages((prev) => merge(prev, [saved]));
                onActivity(id, saved);
            } catch (e) {
                toast.error(e.message || 'Could not edit the message.');
                setEditing(target);
                setDraft(body);
            }
            return;
        }

        if (!body && files.length === 0) return;

        const sending = files;
        const reply = replyTo;
        const temp = {
            id: `tmp-${Date.now()}`,
            kind: 'text',
            body,
            mine: true,
            pending: true,
            deleted: false,
            edited: false,
            sender: { id: me.id, name: me.name },
            reply_to: reply ? asQuote(reply) : null,
            attachments: sending.map((f) => ({
                id: f.key,
                name: f.file.name,
                size: f.file.size,
                is_image: Boolean(f.previewUrl),
                url: f.previewUrl,
            })),
            reactions: [],
            created_at: new Date().toISOString(),
        };
        stick.current = true;
        setMessages((prev) => [...prev, temp]);
        setDraft('');
        setFiles([]);
        setReplyTo(null);
        setFirstUnreadId(null);

        try {
            const saved = await sendMessage(id, { body, files: sending.map((f) => f.file), replyToId: reply?.id ?? null });
            lastMarked.current = Math.max(lastMarked.current, saved.id);
            setMessages((prev) => merge(prev.filter((m) => m.id !== temp.id), [saved]));
            onActivity(id, saved);
            freePreviews(sending);
        } catch (e) {
            setMessages((prev) => prev.filter((m) => m.id !== temp.id));
            setDraft(body);
            setFiles(sending);
            setReplyTo(reply);
            toast.error(e.message || 'Your message was not sent.');
        }
    };

    const react = async (m, emoji) => {
        const before = m.reactions ?? [];
        setMessages((prev) => prev.map((x) => (x.id === m.id ? { ...x, reactions: toggleReaction(before, emoji, me.name) } : x)));
        try {
            const saved = await reactToMessage(m.id, emoji);
            setMessages((prev) => merge(prev, [saved]));
        } catch (e) {
            setMessages((prev) => prev.map((x) => (x.id === m.id ? { ...x, reactions: before } : x)));
            toast.error(e.message || 'Could not react.');
        }
    };

    const confirmDelete = async () => {
        setDeleting(true);
        try {
            const saved = await deleteMessage(toDelete.id);
            setMessages((prev) => merge(prev, [saved]));
            onActivity(id, saved);
            if (replyTo?.id === saved.id) setReplyTo(null);
            setToDelete(null);
        } catch (e) {
            toast.error(e.message || 'Could not delete the message.');
        } finally {
            setDeleting(false);
        }
    };

    const handleKeyDown = (e) => {
        if (e.key === 'Enter' && !e.shiftKey && !e.nativeEvent.isComposing) {
            e.preventDefault();
            submit();
        } else if (e.key === 'Escape') {
            if (assistOpen) setAssistOpen(false);
            else if (editing) cancelEdit();
            else if (replyTo) setReplyTo(null);
        }
    };

    // "Seen" / "Seen by ..." / "Sent" under the user's latest message
    const status = useMemo(() => {
        const lastMine = [...messages].reverse().find((m) => m.mine && isSaved(m) && m.kind === 'text');
        if (!lastMine) return null;
        const seenBy = participants.filter((p) => p.id !== me.id && (p.last_read_message_id ?? 0) >= lastMine.id);
        let label = 'Sent';
        if (seenBy.length) {
            label = isGroup
                ? seenBy.length === participants.length - 1
                    ? 'Seen by everyone'
                    : `Seen by ${seenBy.map((p) => p.name.split(' ')[0]).join(', ')}`
                : 'Seen';
        }
        return { id: lastMine.id, label };
    }, [messages, participants, me.id, isGroup]);

    const rows = useMemo(() => {
        const list = [];
        messages.forEach((m, i) => {
            const prev = messages[i - 1];
            if (!prev || !sameDay(prev.created_at, m.created_at)) list.push({ type: 'day', key: `day-${m.created_at}`, label: dayLabel(m.created_at) });
            if (m.id === firstUnreadId) list.push({ type: 'unread', key: 'unread' });
            const continued =
                Boolean(prev) &&
                prev.kind !== 'system' &&
                m.kind !== 'system' &&
                prev.sender?.id === m.sender?.id &&
                sameDay(prev.created_at, m.created_at) &&
                new Date(m.created_at) - new Date(prev.created_at) < RUN_MS &&
                m.id !== firstUnreadId &&
                !m.reply_to;
            list.push({ type: m.kind === 'system' ? 'system' : 'message', key: m.id, message: m, continued });
        });
        return list;
    }, [messages, firstUnreadId]);

    const other = participants.find((p) => p.id !== me.id);
    const onlineCount = participants.filter((p) => p.online && p.id !== me.id).length;
    const subtitle = isGroup
        ? `${participants.length} members${onlineCount ? ` · ${onlineCount} online` : ''}`
        : other?.online
          ? 'Online'
          : 'Offline';
    const canSend = Boolean(draft.trim()) || (!editing && files.length > 0);

    const beginCall = async (mode) => {
        if (isGroup) {
            toast.info('Calling is available in direct chats.');
            return;
        }
        if (!isGroup && !other?.online) {
            toast.info(`${other?.name ?? 'This person'} is offline.`);
            return;
        }
        try {
            const call = await startCall(id, mode);
            openCall({
                conversationId: id,
                roomName: call.room_name,
                mode,
                people: call.people,
            });
        } catch (error) {
            toast.error(error.message || 'Could not start the call.');
        }
    };

    const handleConversationChange = (updated) => {
        setParticipants(updated.participants);
        onConversationChange(updated);
        poll();
    };

    return (
        <div
            className="relative flex h-full min-h-0 flex-col"
            onDragOver={(e) => {
                if (!hasFiles(e) || loading) return;
                e.preventDefault();
                setDragging(true);
            }}
            onDragLeave={(e) => {
                if (!e.currentTarget.contains(e.relatedTarget)) setDragging(false);
            }}
            onDrop={(e) => {
                if (!hasFiles(e)) return;
                e.preventDefault();
                setDragging(false);
                addFiles(e.dataTransfer.files);
            }}
        >
            {/* Header */}
            <header className="flex items-center gap-3 border-b px-3 py-2.5 md:px-4">
                <Button variant="ghost" size="icon" className="md:hidden" onClick={onBack} aria-label="Back to chats">
                    <ArrowLeft className="size-5" />
                </Button>
                <button type="button" onClick={() => setInfoOpen(true)} className="flex min-w-0 flex-1 items-center gap-3 text-left">
                    <ChatAvatar name={conversation.name} id={other?.id ?? id} group={isGroup} online={!isGroup && other?.online} />
                    <span className="min-w-0">
                        <span className="block truncate font-semibold">{conversation.name}</span>
                        <span className={cn('block truncate text-xs', !isGroup && other?.online ? 'text-emerald-600' : 'text-muted-foreground')}>{subtitle}</span>
                    </span>
                </button>
                <Button variant="ghost" size="icon" onClick={() => beginCall('audio')} aria-label="Start audio call" title="Audio call">
                    <Phone className="size-5" />
                </Button>
                <Button variant="ghost" size="icon" onClick={() => beginCall('video')} aria-label="Start video call" title="Video call">
                    <Video className="size-5" />
                </Button>
                <Button variant="ghost" size="icon" onClick={() => setInfoOpen(true)} aria-label={isGroup ? 'Group info' : 'Contact info'}>
                    <Info className="size-5" />
                </Button>
            </header>

            {/* Messages */}
            <div ref={scrollRef} onScroll={handleScroll} className="min-h-0 flex-1 overflow-y-auto bg-muted/30 px-3 py-4 md:px-6">
                {loading && (
                    <div className="flex h-full items-center justify-center text-sm text-muted-foreground">
                        <Loader2 className="mr-2 size-4 animate-spin" /> Loading messages...
                    </div>
                )}
                {loadError && <p className="py-10 text-center text-sm text-destructive">{loadError}</p>}

                {!loading && !loadError && (
                    <>
                        {hasMore && (
                            <div className="flex justify-center pb-2">
                                <Button variant="outline" size="sm" className="rounded-full" onClick={loadOlder} disabled={loadingOlder}>
                                    {loadingOlder ? 'Loading...' : 'Load earlier messages'}
                                </Button>
                            </div>
                        )}

                        {messages.length === 0 && (
                            <div className="flex h-full flex-col items-center justify-center gap-3 text-center">
                                <ChatAvatar name={conversation.name} id={other?.id ?? id} group={isGroup} size="lg" />
                                <p className="text-sm text-muted-foreground">
                                    {isGroup ? 'No messages yet. Say hello to the group.' : `This is the start of your chat with ${conversation.name}.`}
                                </p>
                            </div>
                        )}

                        {rows.map((row) => {
                            if (row.type === 'day') {
                                return (
                                    <div key={row.key} className="my-4 flex items-center gap-3">
                                        <span className="h-px flex-1 bg-border" />
                                        <span className="text-[11px] font-medium text-muted-foreground">{row.label}</span>
                                        <span className="h-px flex-1 bg-border" />
                                    </div>
                                );
                            }
                            if (row.type === 'unread') {
                                return (
                                    <div key={row.key} className="my-3 flex items-center gap-3">
                                        <span className="h-px flex-1 bg-violet-300" />
                                        <span className="text-[11px] font-semibold text-violet-600">Unread messages</span>
                                        <span className="h-px flex-1 bg-violet-300" />
                                    </div>
                                );
                            }
                            if (row.type === 'system') return <SystemLine key={row.key} message={row.message} />;
                            return (
                                <MessageBubble
                                    key={row.key}
                                    message={row.message}
                                    isGroup={isGroup}
                                    continued={row.continued}
                                    highlighted={highlightId === row.message.id}
                                    onEdit={startEdit}
                                    onDelete={setToDelete}
                                    onReply={startReply}
                                    onReact={react}
                                    onJump={jumpTo}
                                    onOpenImage={setViewing}
                                    status={status?.id === row.message.id ? status.label : null}
                                />
                            );
                        })}
                    </>
                )}
            </div>

            {/* Composer */}
            <div className="border-t bg-background p-3">
                {editing && (
                    <div className="mb-2 flex items-center gap-2 rounded-lg bg-violet-50 px-3 py-1.5 text-xs text-violet-800">
                        <Pencil className="size-3.5 shrink-0" />
                        <span className="shrink-0 font-semibold">Editing</span>
                        <span className="min-w-0 flex-1 truncate opacity-80">{editing.body}</span>
                        <button type="button" onClick={cancelEdit} aria-label="Cancel editing" className="rounded p-0.5 hover:bg-violet-100">
                            <X className="size-3.5" />
                        </button>
                    </div>
                )}

                {replyTo && !editing && (
                    <div className="mb-2 flex items-center gap-2 rounded-lg border-l-4 border-violet-500 bg-violet-50 px-3 py-1.5 text-xs text-violet-900">
                        <Reply className="size-3.5 shrink-0" />
                        <span className="min-w-0 flex-1">
                            <span className="block font-semibold">Replying to {replyTo.mine ? 'yourself' : (replyTo.sender?.name ?? 'Deleted user')}</span>
                            <span className="block truncate opacity-80">{quoteText(asQuote(replyTo))}</span>
                        </span>
                        <button type="button" onClick={() => setReplyTo(null)} aria-label="Cancel reply" className="rounded p-0.5 hover:bg-violet-100">
                            <X className="size-3.5" />
                        </button>
                    </div>
                )}

                {files.length > 0 && (
                    <div className="mb-2 flex gap-2 overflow-x-auto pt-1.5 pb-1">
                        {files.map((f) => (
                            <div key={f.key} className="relative shrink-0">
                                {f.previewUrl ? (
                                    <img src={f.previewUrl} alt={f.file.name} className="size-16 rounded-lg border object-cover" />
                                ) : (
                                    <div className="flex h-16 w-44 items-center gap-2 rounded-lg border bg-muted/50 px-2">
                                        <FileIcon className="size-5 shrink-0 text-violet-600" />
                                        <span className="min-w-0">
                                            <span className="block truncate text-xs font-medium">{f.file.name}</span>
                                            <span className="text-[10px] text-muted-foreground">{fileSize(f.file.size)}</span>
                                        </span>
                                    </div>
                                )}
                                <button
                                    type="button"
                                    onClick={() => removeFile(f.key)}
                                    aria-label={`Remove ${f.file.name}`}
                                    className="absolute -top-1.5 -right-1.5 rounded-full bg-foreground p-0.5 text-background shadow"
                                >
                                    <X className="size-3" />
                                </button>
                            </div>
                        ))}
                    </div>
                )}

                {assistOpen && (
                    <IntelligencePanel
                        conversationId={id}
                        draft={draft}
                        isGroup={isGroup}
                        onUse={(text) => {
                            setDraft(text.slice(0, MAX_LENGTH));
                            setAssistOpen(false);
                            focusInput();
                        }}
                        onClose={() => {
                            setAssistOpen(false);
                            focusInput();
                        }}
                    />
                )}

                <form
                    className="flex items-end gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        submit();
                    }}
                >
                    {/* No accept filter: every file shows in the picker, and ones that can't be sent are explained (addFiles) */}
                    <input
                        ref={fileInputRef}
                        type="file"
                        multiple
                        className="hidden"
                        onChange={(e) => {
                            addFiles(e.target.files);
                            e.target.value = '';
                        }}
                    />
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        className="size-10 shrink-0 rounded-full text-muted-foreground hover:text-violet-700"
                        onClick={() => fileInputRef.current?.click()}
                        disabled={loading || Boolean(loadError) || Boolean(editing)}
                        aria-label="Attach files or images"
                        title="Attach files or images"
                    >
                        <Paperclip className="size-5" />
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        className={cn(
                            'size-10 shrink-0 rounded-full text-muted-foreground hover:text-violet-700',
                            assistOpen && 'bg-violet-100 text-violet-700 hover:bg-violet-100 dark:bg-violet-900/50 dark:text-violet-200',
                        )}
                        onClick={() => setAssistOpen((open) => !open)}
                        disabled={loading || Boolean(loadError)}
                        aria-expanded={assistOpen}
                        aria-label="Intelligence: write a professional message"
                        title="Intelligence: write a professional message from a topic, or improve your draft"
                    >
                        <Sparkles className="size-5" />
                    </Button>
                    <Textarea
                        ref={inputRef}
                        rows={1}
                        value={draft}
                        onChange={(e) => setDraft(e.target.value)}
                        onKeyDown={handleKeyDown}
                        onPaste={handlePaste}
                        maxLength={MAX_LENGTH}
                        autoFocus
                        placeholder={
                            files.length
                                ? 'Add a caption...'
                                : `Message ${isGroup ? conversation.name : (other?.name ?? conversation.name).split(' ')[0]}...`
                        }
                        aria-label="Message"
                        className="max-h-40 min-h-10 resize-none rounded-2xl bg-muted/40 py-2.5"
                        disabled={loading || Boolean(loadError)}
                    />
                    <Button
                        type="submit"
                        size="icon"
                        className="size-10 shrink-0 rounded-full bg-violet-600 text-white hover:bg-violet-700"
                        disabled={!canSend || loading}
                        aria-label={editing ? 'Save edit' : 'Send'}
                    >
                        <SendHorizontal className="size-4" />
                    </Button>
                </form>
                <p className="mt-1.5 hidden px-1 text-[11px] text-muted-foreground sm:block">
                    Enter to send · Shift + Enter for a new line · 📎 attach, paste or drop files (up to 10, 50 MB each) · ✨ write it professionally
                </p>
            </div>

            {dragging && (
                <div className="pointer-events-none absolute inset-2 z-20 flex flex-col items-center justify-center gap-2 rounded-2xl border-2 border-dashed border-violet-400 bg-violet-50/90 text-violet-700">
                    <Upload className="size-8" />
                    <p className="text-sm font-semibold">Drop files to attach them</p>
                </div>
            )}

            <ImageViewer image={viewing} onClose={() => setViewing(null)} />

            <ChatInfoSheet
                open={infoOpen}
                onOpenChange={setInfoOpen}
                conversation={conversation}
                participants={participants}
                me={me}
                canManageGroup={canManageGroup}
                onConversationChange={handleConversationChange}
                onLeft={onLeft}
            />

            <AlertDialog open={Boolean(toDelete)} onOpenChange={(next) => !next && !deleting && setToDelete(null)}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Delete this message?</AlertDialogTitle>
                        <AlertDialogDescription>
                            Everyone in the chat will see "This message was deleted" instead
                            {toDelete?.attachments?.length ? ', and its files will be removed' : ''}.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel disabled={deleting}>Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            variant="destructive"
                            disabled={deleting}
                            onClick={(e) => {
                                e.preventDefault();
                                confirmDelete();
                            }}
                        >
                            {deleting ? 'Deleting...' : 'Delete'}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </div>
    );
}
