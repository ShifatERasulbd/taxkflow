import { Fragment, useState } from 'react';
import {
    Clock,
    Copy,
    Download,
    FileArchive,
    FileSpreadsheet,
    FileText,
    File as FileIcon,
    Film,
    Image as ImageIcon,
    MoreVertical,
    Music,
    Pencil,
    Reply,
    SmilePlus,
    Trash2,
} from 'lucide-react';
import { toast } from 'sonner';

import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { copyText } from '@/lib/copyText';
import { cn } from '@/lib/utils';
import ChatAvatar from './ChatAvatar';
import { REACTION_EMOJIS, extensionOf, fileSize, quoteText, timeOf } from './format';

const URL_RE = /(https?:\/\/[^\s<]+[^\s<.,;:!?)\]'"])/g;

/** Text with its web addresses as links */
function Linkified({ text, mine }) {
    return text.split(URL_RE).map((part, i) =>
        i % 2 === 1 ? (
            <a
                key={i}
                href={part}
                target="_blank"
                rel="noopener noreferrer"
                className={cn('break-all underline underline-offset-2', mine ? 'text-white' : 'text-violet-700')}
            >
                {part}
            </a>
        ) : (
            <Fragment key={i}>{part}</Fragment>
        ),
    );
}

/** A group event: "Shifat added Tanvie" */
export function SystemLine({ message }) {
    return (
        <div className="flex justify-center py-1">
            <span className="max-w-[85%] rounded-full bg-muted px-3 py-1 text-center text-xs text-muted-foreground">
                {message.body} · {timeOf(message.created_at)}
            </span>
        </div>
    );
}

const FILE_ICONS = {
    pdf: FileText,
    doc: FileText,
    docx: FileText,
    odt: FileText,
    rtf: FileText,
    txt: FileText,
    xls: FileSpreadsheet,
    xlsx: FileSpreadsheet,
    ods: FileSpreadsheet,
    csv: FileSpreadsheet,
    md: FileText,
    json: FileText,
    zip: FileArchive,
    rar: FileArchive,
    '7z': FileArchive,
    // Images the browser can't show (or that aren't really images) come as files
    heic: ImageIcon,
    heif: ImageIcon,
    tif: ImageIcon,
    tiff: ImageIcon,
    jpg: ImageIcon,
    jpeg: ImageIcon,
    jfif: ImageIcon,
    png: ImageIcon,
    bmp: ImageIcon,
    mp4: Film,
    mov: Film,
    m4v: Film,
    webm: Film,
    avi: Film,
    mkv: Film,
    '3gp': Film,
    mp3: Music,
    m4a: Music,
    wav: Music,
    ogg: Music,
    aac: Music,
    opus: Music,
};

/** The message this one answers; a click scrolls up to it */
function Quote({ quote, mine, onJump }) {
    return (
        <button
            type="button"
            onClick={() => onJump?.(quote.id)}
            className={cn(
                'mb-1.5 block w-full min-w-0 rounded-lg border-l-4 px-2.5 py-1.5 text-left text-xs',
                mine ? 'border-violet-200 bg-violet-700/50 text-violet-50 hover:bg-violet-700/70' : 'border-violet-400 bg-violet-50 text-slate-700 hover:bg-violet-100',
            )}
        >
            <span className={cn('block font-semibold', mine ? 'text-white' : 'text-violet-700')}>{quote.sender}</span>
            <span className={cn('line-clamp-2 break-words', quote.deleted && 'italic opacity-80')}>{quoteText(quote)}</span>
        </button>
    );
}

/** Images in a grid (a click opens them big), other files as download cards */
function Attachments({ attachments, mine, pending, onOpenImage }) {
    const images = attachments.filter((a) => a.is_image);
    const files = attachments.filter((a) => !a.is_image);

    return (
        <div className="space-y-1.5">
            {images.length > 0 && (
                <div className={cn('grid gap-1', images.length === 1 ? 'grid-cols-1' : 'grid-cols-2')}>
                    {images.map((a) => (
                        <button
                            key={a.id}
                            type="button"
                            onClick={() => !pending && onOpenImage(a)}
                            className="block overflow-hidden rounded-lg bg-black/5"
                            aria-label={`Open ${a.name}`}
                        >
                            <img
                                src={a.url}
                                alt={a.name}
                                loading="lazy"
                                className={cn('w-full object-cover', images.length === 1 ? 'max-h-72' : 'h-32')}
                                style={images.length === 1 && a.width && a.height ? { aspectRatio: `${a.width} / ${a.height}` } : undefined}
                            />
                        </button>
                    ))}
                </div>
            )}
            {files.map((a) => {
                const Icon = FILE_ICONS[extensionOf(a.name)] ?? FileIcon;
                const card = (
                    <>
                        <span className={cn('flex size-9 shrink-0 items-center justify-center rounded-lg', mine ? 'bg-white/20' : 'bg-violet-100 text-violet-700')}>
                            <Icon className="size-4" />
                        </span>
                        <span className="min-w-0 flex-1">
                            <span className="block truncate text-sm font-medium">{a.name}</span>
                            <span className={cn('block text-[11px]', mine ? 'text-violet-100' : 'text-muted-foreground')}>
                                {extensionOf(a.name).toUpperCase()} · {fileSize(a.size)}
                            </span>
                        </span>
                        {!pending && <Download className="size-4 shrink-0 opacity-70" />}
                    </>
                );
                const cls = cn('flex w-60 max-w-full items-center gap-2.5 rounded-xl p-2', mine ? 'bg-violet-700/50' : 'bg-muted/70', !pending && 'hover:opacity-90');
                return pending ? (
                    <div key={a.id} className={cls}>
                        {card}
                    </div>
                ) : (
                    <a key={a.id} href={a.download_url} className={cls} download={a.name}>
                        {card}
                    </a>
                );
            })}
        </div>
    );
}

/** The emojis under a message: a click adds or takes off one's own; hover lists who reacted */
function Reactions({ reactions, mine, onReact }) {
    return (
        <div className={cn('-mt-1.5 flex flex-wrap gap-1 px-1', mine ? 'justify-end' : 'justify-start')}>
            {reactions.map((r) => (
                <Tooltip key={r.emoji}>
                    <TooltipTrigger asChild>
                        <button
                            type="button"
                            onClick={() => onReact(r.emoji)}
                            aria-label={`${r.emoji} ${r.count}${r.mine ? ', yours' : ''}`}
                            className={cn(
                                'inline-flex items-center gap-1 rounded-full border bg-background px-1.5 py-0.5 text-xs shadow-xs transition hover:bg-muted',
                                r.mine && 'border-violet-300 bg-violet-50',
                            )}
                        >
                            <span>{r.emoji}</span>
                            {r.count > 1 && <span className="font-medium text-muted-foreground tabular-nums">{r.count}</span>}
                        </button>
                    </TooltipTrigger>
                    <TooltipContent>{r.users.join(', ')}</TooltipContent>
                </Tooltip>
            ))}
        </div>
    );
}

/** The emoji row that opens from the 😊+ button */
function ReactionPicker({ onPick }) {
    const [open, setOpen] = useState(false);

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger asChild>
                <button type="button" aria-label="React" className="rounded-full p-1 text-muted-foreground hover:bg-muted data-[state=open]:bg-muted">
                    <SmilePlus className="size-4" />
                </button>
            </PopoverTrigger>
            <PopoverContent side="top" className="flex w-auto gap-0.5 rounded-full p-1">
                {REACTION_EMOJIS.map((emoji) => (
                    <button
                        key={emoji}
                        type="button"
                        onClick={() => {
                            setOpen(false);
                            onPick(emoji);
                        }}
                        className="rounded-full p-1.5 text-xl leading-none transition hover:scale-125 hover:bg-muted"
                        aria-label={`React with ${emoji}`}
                    >
                        {emoji}
                    </button>
                ))}
            </PopoverContent>
        </Popover>
    );
}

/** An image of the chat, full size, with a download button */
export function ImageViewer({ image, onClose }) {
    return (
        <Dialog open={Boolean(image)} onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-w-[min(92vw,1100px)] gap-3 p-3 sm:max-w-[min(92vw,1100px)]">
                <DialogTitle className="truncate pr-8 text-sm">{image?.name}</DialogTitle>
                <DialogDescription className="sr-only">The image, full size</DialogDescription>
                {image && (
                    <>
                        <img src={image.url} alt={image.name} className="max-h-[75vh] w-full rounded-lg object-contain" />
                        <a
                            href={image.download_url}
                            download={image.name}
                            className="inline-flex w-fit items-center gap-2 self-end rounded-lg border px-3 py-1.5 text-sm hover:bg-muted"
                        >
                            <Download className="size-4" /> Download · {fileSize(image.size)}
                        </a>
                    </>
                )}
            </DialogContent>
        </Dialog>
    );
}

/**
 * One message: what it answers, its text, its files and images, and its reactions. `continued`: same sender just
 * before, so no name or avatar again. Hover: React, Reply, and a menu with Copy (+ Edit and Delete on one's own).
 * `status`: "Seen" / "Sent" under the user's latest message. `highlighted`: just jumped to from a reply.
 */
export default function MessageBubble({ message: m, isGroup, continued, highlighted, onEdit, onDelete, onReply, onReact, onJump, onOpenImage, status }) {
    const mine = m.mine;
    const canChange = mine && !m.deleted && !m.pending;
    const canAct = !m.deleted && !m.pending;
    const showSender = isGroup && !mine && !continued;
    const attachments = m.attachments ?? [];
    const reactions = m.reactions ?? [];

    const copy = () => {
        copyText(m.body ?? '').then(
            () => toast.success('Copied.'),
            () => toast.error('Could not copy.'),
        );
    };

    return (
        <div id={`chat-msg-${m.id}`} className={cn('group flex items-end gap-2 scroll-mt-24', mine ? 'justify-end' : 'justify-start', continued ? 'mt-0.5' : 'mt-3')}>
            {isGroup && !mine && (
                <span className="w-8 shrink-0">{!continued && <ChatAvatar name={m.sender?.name} id={m.sender?.id} size="sm" />}</span>
            )}

            <div className={cn('flex max-w-[78%] min-w-0 flex-col', mine ? 'items-end' : 'items-start')}>
                <div className={cn('flex min-w-0 max-w-full items-center gap-0.5', mine && 'flex-row-reverse')}>
                    <div
                        className={cn(
                            'min-w-0 rounded-2xl px-3 py-2 text-sm shadow-xs transition-shadow',
                            attachments.length > 0 && 'w-72 max-w-full',
                            mine ? 'bg-violet-600 text-white' : 'border bg-background text-foreground',
                            !continued && (mine ? 'rounded-br-md' : 'rounded-bl-md'),
                            m.deleted && (mine ? 'bg-violet-300' : 'bg-muted'),
                            m.pending && 'opacity-70',
                            highlighted && 'ring-4 ring-amber-300',
                        )}
                    >
                        {showSender && <p className="mb-0.5 text-xs font-semibold text-violet-700">{m.sender?.name ?? 'Deleted user'}</p>}
                        {m.reply_to && !m.deleted && <Quote quote={m.reply_to} mine={mine} onJump={onJump} />}
                        {m.deleted ? (
                            <p className="italic opacity-80">{mine ? 'You deleted this message' : 'This message was deleted'}</p>
                        ) : (
                            <>
                                {attachments.length > 0 && (
                                    <Attachments attachments={attachments} mine={mine} pending={m.pending} onOpenImage={onOpenImage} />
                                )}
                                {m.body && (
                                    <p className={cn('break-words whitespace-pre-wrap', attachments.length > 0 && 'mt-1.5')}>
                                        <Linkified text={m.body} mine={mine} />
                                    </p>
                                )}
                            </>
                        )}
                        <p className={cn('mt-0.5 flex items-center justify-end gap-1 text-[10px]', mine ? 'text-violet-100' : 'text-muted-foreground')}>
                            {m.edited && <span>edited ·</span>}
                            {m.pending ? (
                                <>
                                    <Clock className="size-3" aria-hidden="true" />
                                    {attachments.length > 0 ? 'Uploading...' : 'Sending...'}
                                </>
                            ) : (
                                timeOf(m.created_at)
                            )}
                        </p>
                    </div>

                    {canAct && (
                        <div
                            className={cn(
                                'flex shrink-0 items-center opacity-0 transition group-hover:opacity-100 focus-within:opacity-100 has-[[data-state=open]]:opacity-100',
                                mine && 'flex-row-reverse',
                            )}
                        >
                            <ReactionPicker onPick={(emoji) => onReact(m, emoji)} />
                            <button type="button" onClick={() => onReply(m)} aria-label="Reply" className="rounded-full p-1 text-muted-foreground hover:bg-muted">
                                <Reply className="size-4" />
                            </button>
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <button type="button" aria-label="Message options" className="rounded-full p-1 text-muted-foreground hover:bg-muted data-[state=open]:bg-muted">
                                        <MoreVertical className="size-4" />
                                    </button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align={mine ? 'end' : 'start'} className="w-36">
                                    <DropdownMenuItem onSelect={() => onReply(m)}>
                                        <Reply className="size-4" /> Reply
                                    </DropdownMenuItem>
                                    {m.body && (
                                        <DropdownMenuItem onSelect={copy}>
                                            <Copy className="size-4" /> Copy text
                                        </DropdownMenuItem>
                                    )}
                                    {canChange && (
                                        <>
                                            <DropdownMenuItem onSelect={() => onEdit(m)}>
                                                <Pencil className="size-4" /> Edit
                                            </DropdownMenuItem>
                                            <DropdownMenuSeparator />
                                            <DropdownMenuItem variant="destructive" onSelect={() => onDelete(m)}>
                                                <Trash2 className="size-4" /> Delete
                                            </DropdownMenuItem>
                                        </>
                                    )}
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </div>
                    )}
                </div>
                {reactions.length > 0 && !m.deleted && <Reactions reactions={reactions} mine={mine} onReact={(emoji) => onReact(m, emoji)} />}
                {status && <p className="mt-1 px-1 text-[11px] text-muted-foreground">{status}</p>}
            </div>
        </div>
    );
}
