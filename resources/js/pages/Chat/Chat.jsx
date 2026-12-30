import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { MessageSquarePlus, MessagesSquare } from 'lucide-react';
import { toast } from 'sonner';

import ConversationList from '@/components/chat/ConversationList';
import MessageThread from '@/components/chat/MessageThread';
import NewChatDialog from '@/components/chat/NewChatDialog';
import { Button } from '@/components/ui/button';
import { TooltipProvider } from '@/components/ui/tooltip';
import { useAppContext } from '@/context/AppContext';
import { useChatUnread } from '@/context/ChatContext';
import { cn } from '@/lib/utils';
import { fetchConversation, fetchConversations } from './api';

/** The chat list is asked for this often while the page is open and visible */
const LIST_POLL_MS = 5000;

const byActivity = (a, b) => new Date(b.last_message_at) - new Date(a.last_message_at) || b.id - a.id;
const later = (a, b) => (!a ? b : !b ? a : new Date(a) > new Date(b) ? a : b);

/**
 * Chat: direct and group chats with the people of one's own company. The chat list on the left, the open chat
 * (/chat/:conversationId) on the right; on a phone one at a time. Messages arrive by asking the server every few
 * seconds (MessageThread), so no extra server is needed.
 */
export default function Chat() {
    const { conversationId } = useParams();
    const navigate = useNavigate();
    const { user, setPageTitle, hasPermission } = useAppContext();
    // Roles → Chat: Start Chats (a chat with one person) / Create Groups
    const canDirect = hasPermission('create-chat');
    const canGroup = hasPermission('group-chat');
    const openNew = canDirect || canGroup ? () => setNewOpen(true) : undefined;
    const { setUnread, noteIncoming } = useChatUnread();
    const [conversations, setConversations] = useState(null);
    const [listError, setListError] = useState('');
    const [newOpen, setNewOpen] = useState(false);
    // Chats just left: not looked up again while the page moves away from them
    const left = useRef(new Set());
    const activeId = conversationId ? Number(conversationId) : null;

    useEffect(() => {
        setPageTitle('Chat');
    }, [setPageTitle]);

    const upsert = useCallback((conversation) => {
        setConversations((prev) => [conversation, ...(prev ?? []).filter((c) => c.id !== conversation.id)].sort(byActivity));
    }, []);

    // The chat list, kept fresh
    useEffect(() => {
        let alive = true;
        const load = () =>
            fetchConversations()
                .then((list) => {
                    if (!alive) return;
                    setConversations(list);
                    list.forEach(({ last_message: m }) => m && !m.mine && m.kind === 'text' && !m.deleted && noteIncoming(m.id));
                    setListError('');
                })
                .catch((e) => alive && setListError(e.message || 'Failed to load your chats.'));

        load();
        const timer = window.setInterval(() => document.visibilityState === 'visible' && load(), LIST_POLL_MS);
        return () => {
            alive = false;
            window.clearInterval(timer);
        };
    }, [noteIncoming]);

    // A chat opened by its link that isn't in the list yet (or isn't the user's)
    useEffect(() => {
        if (!activeId || !conversations || left.current.has(activeId) || conversations.some((c) => c.id === activeId)) return;
        let alive = true;
        fetchConversation(activeId)
            .then((c) => alive && upsert(c))
            .catch(() => {
                if (!alive) return;
                toast.error('That chat was not found.');
                navigate('/chat', { replace: true });
            });
        return () => {
            alive = false;
        };
    }, [activeId, conversations, upsert, navigate]);

    // The open chat counts as read (MessageThread marks it so on the server)
    const shown = useMemo(
        () => conversations?.map((c) => (c.id === activeId && c.unread_count ? { ...c, unread_count: 0 } : c)) ?? null,
        [conversations, activeId],
    );

    // The sidebar badge follows the list while the page is open
    useEffect(() => {
        if (!shown) return;
        const withUnread = shown.filter((c) => c.unread_count > 0);
        setUnread({ total: withUnread.reduce((sum, c) => sum + c.unread_count, 0), conversations: withUnread.length });
    }, [shown, setUnread]);

    const active = shown?.find((c) => c.id === activeId) ?? null;

    const handleActivity = useCallback((id, message) => {
        setConversations((prev) =>
            prev
                ?.map((c) =>
                    c.id === id && (!c.last_message || message.id >= c.last_message.id)
                        ? { ...c, last_message: message, last_message_at: later(c.last_message_at, message.created_at) }
                        : c,
                )
                .sort(byActivity),
        );
    }, []);

    const handleRead = useCallback((id) => {
        setConversations((prev) => prev?.map((c) => (c.id === id ? { ...c, unread_count: 0 } : c)));
    }, []);

    const handleLeft = useCallback(
        (id) => {
            left.current.add(id);
            navigate('/chat', { replace: true });
            setConversations((prev) => prev?.filter((c) => c.id !== id));
        },
        [navigate],
    );

    const handleStarted = (conversation) => {
        setNewOpen(false);
        upsert(conversation);
        navigate(`/chat/${conversation.id}`);
    };

    if (!user) return null;

    return (
        <TooltipProvider>
            <div className="flex h-[calc(100svh-12.5rem)] min-h-[480px] overflow-hidden rounded-2xl border bg-card shadow-sm">
                <aside className={cn('w-full shrink-0 flex-col border-r md:flex md:w-80 lg:w-96', activeId ? 'hidden' : 'flex')}>
                    <ConversationList
                        conversations={shown}
                        error={listError}
                        activeId={activeId}
                        onSelect={(id) => navigate(`/chat/${id}`)}
                        onNew={openNew}
                    />
                </aside>

                <section className={cn('min-w-0 flex-1 flex-col', activeId ? 'flex' : 'hidden md:flex')}>
                    {active ? (
                        <MessageThread
                            key={active.id}
                            conversation={active}
                            me={user}
                            canManageGroup={canGroup}
                            onActivity={handleActivity}
                            onRead={handleRead}
                            onConversationChange={upsert}
                            onLeft={handleLeft}
                            onBack={() => navigate('/chat')}
                        />
                    ) : activeId ? null : (
                        <div className="flex h-full flex-col items-center justify-center gap-4 bg-muted/30 p-8 text-center">
                            <span className="flex size-16 items-center justify-center rounded-2xl bg-violet-100 text-violet-600">
                                <MessagesSquare className="size-8" />
                            </span>
                            <div>
                                <h2 className="text-lg font-semibold">Your messages</h2>
                                <p className="mt-1 max-w-sm text-sm text-muted-foreground">
                                    {openNew
                                        ? `Pick a chat on the left, or start a new one with someone from your company${canGroup ? ' or a group' : ''}.`
                                        : 'Pick a chat on the left. Chats others start with you show up there.'}
                                </p>
                            </div>
                            {openNew && (
                                <Button className="rounded-full bg-violet-600 text-white hover:bg-violet-700" onClick={openNew}>
                                    <MessageSquarePlus className="size-4" /> New chat
                                </Button>
                            )}
                        </div>
                    )}
                </section>
            </div>

            {openNew && (
                <NewChatDialog open={newOpen} onOpenChange={setNewOpen} onStarted={handleStarted} canDirect={canDirect} canGroup={canGroup} />
            )}
        </TooltipProvider>
    );
}
