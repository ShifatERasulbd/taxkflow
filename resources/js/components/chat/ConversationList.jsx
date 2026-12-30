import { useMemo, useState } from 'react';
import { MessageSquarePlus, Search, Volume2, VolumeX } from 'lucide-react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { ScrollArea } from '@/components/ui/scroll-area';
import { Skeleton } from '@/components/ui/skeleton';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { useChatUnread } from '@/context/ChatContext';
import { cn } from '@/lib/utils';
import ChatAvatar from './ChatAvatar';
import { listTime, previewOf } from './format';

function ConversationRow({ conversation: c, active, onSelect }) {
    const unread = c.unread_count > 0;

    return (
        <button
            type="button"
            onClick={() => onSelect(c.id)}
            aria-current={active ? 'page' : undefined}
            className={cn(
                'flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left transition-colors',
                active ? 'bg-violet-100/80' : 'hover:bg-muted/70',
            )}
        >
            <ChatAvatar name={c.name} id={c.other?.id ?? c.id} group={c.type === 'group'} online={c.other?.online} />
            <span className="min-w-0 flex-1">
                <span className="flex items-baseline gap-2">
                    <span className={cn('min-w-0 flex-1 truncate text-sm', unread ? 'font-semibold text-foreground' : 'font-medium')}>{c.name}</span>
                    <span className={cn('shrink-0 text-[11px]', unread ? 'font-semibold text-violet-600' : 'text-muted-foreground')}>
                        {listTime(c.last_message_at)}
                    </span>
                </span>
                <span className="mt-0.5 flex items-center gap-2">
                    <span
                        className={cn(
                            'min-w-0 flex-1 truncate text-xs',
                            unread ? 'text-foreground' : 'text-muted-foreground',
                            (c.last_message?.kind === 'system' || c.last_message?.deleted) && 'italic',
                        )}
                    >
                        {previewOf(c.last_message, c)}
                    </span>
                    {unread && (
                        <span className="flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full bg-violet-600 px-1.5 text-[10px] font-semibold text-white">
                            {c.unread_count > 99 ? '99+' : c.unread_count}
                        </span>
                    )}
                </span>
            </span>
        </button>
    );
}

/** The left pane of Chat: the user's chats, newest activity first, with a search and "New chat" (`onNew`; left out without Start Chats / Create Groups) */
export default function ConversationList({ conversations, error, activeId, onSelect, onNew }) {
    const [search, setSearch] = useState('');
    const { soundOn, toggleSound } = useChatUnread();
    const soundLabel = soundOn ? 'Turn message sound off' : 'Turn message sound on';

    const shown = useMemo(() => {
        const q = search.trim().toLowerCase();
        if (!conversations || !q) return conversations;
        return conversations.filter(
            (c) => c.name.toLowerCase().includes(q) || c.participants.some((p) => p.name.toLowerCase().includes(q)),
        );
    }, [conversations, search]);

    return (
        <div className="flex h-full min-h-0 flex-col">
            <div className="flex items-center justify-between gap-2 px-4 pt-4 pb-3">
                <h2 className="mr-auto text-lg font-semibold">Chats</h2>
                <Tooltip>
                    <TooltipTrigger asChild>
                        <Button size="icon" variant="ghost" className="size-9 rounded-full text-muted-foreground" onClick={toggleSound} aria-label={soundLabel}>
                            {soundOn ? <Volume2 className="size-4" /> : <VolumeX className="size-4" />}
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent side="bottom">{soundLabel}</TooltipContent>
                </Tooltip>
                {onNew && (
                    <Tooltip>
                        <TooltipTrigger asChild>
                            <Button size="icon" className="size-9 rounded-full bg-violet-600 text-white hover:bg-violet-700" onClick={onNew} aria-label="New chat">
                                <MessageSquarePlus className="size-4" />
                            </Button>
                        </TooltipTrigger>
                        <TooltipContent side="bottom">New chat</TooltipContent>
                    </Tooltip>
                )}
            </div>

            <div className="px-4 pb-3">
                <div className="relative">
                    <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input
                        type="search"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Search chats..."
                        aria-label="Search chats"
                        className="h-9 rounded-full bg-muted/50 pl-9"
                    />
                </div>
            </div>

            <ScrollArea className="min-h-0 flex-1">
                <div className="space-y-0.5 px-2 pb-3">
                    {error && !conversations && <p className="px-3 py-6 text-center text-sm text-destructive">{error}</p>}

                    {!error &&
                        !conversations &&
                        Array.from({ length: 6 }, (_, i) => (
                            <div key={i} className="flex items-center gap-3 px-3 py-2.5">
                                <Skeleton className="size-10 rounded-full" />
                                <div className="flex-1 space-y-2">
                                    <Skeleton className="h-3.5 w-1/2" />
                                    <Skeleton className="h-3 w-3/4" />
                                </div>
                            </div>
                        ))}

                    {conversations && conversations.length === 0 && (
                        <div className="px-4 py-10 text-center">
                            <p className="text-sm font-medium">No chats yet</p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {onNew ? 'Start one with the people of your company.' : 'Chats others start with you will show up here.'}
                            </p>
                            {onNew && (
                                <Button variant="outline" size="sm" className="mt-4 rounded-full" onClick={onNew}>
                                    <MessageSquarePlus className="size-4" /> New chat
                                </Button>
                            )}
                        </div>
                    )}

                    {shown && conversations?.length > 0 && shown.length === 0 && (
                        <p className="px-3 py-6 text-center text-sm text-muted-foreground">No chat matches "{search}".</p>
                    )}

                    {shown?.map((c) => (
                        <ConversationRow key={c.id} conversation={c} active={c.id === activeId} onSelect={onSelect} />
                    ))}
                </div>
            </ScrollArea>
        </div>
    );
}
