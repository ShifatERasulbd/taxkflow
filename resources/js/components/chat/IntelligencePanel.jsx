import { useEffect, useRef, useState } from 'react';
import { Check, Copy, Cpu, Loader2, PenLine, RefreshCw, Sparkles, Wand2, X } from 'lucide-react';
import { toast } from 'sonner';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { copyText } from '@/lib/copyText';
import { cn } from '@/lib/utils';
import { composeMessage, intelligenceStatus } from '@/pages/Chat/api';

const TONES = [
    { value: 'professional', label: 'Professional' },
    { value: 'formal', label: 'Formal' },
    { value: 'friendly', label: 'Friendly' },
];
const LENGTHS = [
    { value: 'short', label: 'Short' },
    { value: 'standard', label: 'Standard' },
    { value: 'detailed', label: 'Detailed' },
];
const DIRECT_IDEAS = [
    'Sick leave tomorrow',
    'Meeting tomorrow at 3pm about the new collection',
    'Running late today due to traffic',
    'Please send the sales report by Friday',
    'Follow up on the invoice',
    'Thank you for your help',
    'Sorry for the late reply',
];
const GROUP_IDEAS = [
    'Meeting tomorrow at 3pm about the new collection',
    'Office closed on Friday',
    'Remind the team to submit timesheets by Friday',
    'Team lunch on Friday at 1pm',
    'Status update on the project',
    'Teamwork',
    'Eid Mubarak',
];
const STORE = 'chat-intelligence';

/** The tone and length the user picked last time (only a convenience: it may not be stored at all) */
function remembered() {
    try {
        const saved = JSON.parse(window.localStorage.getItem(STORE) || '{}');
        return {
            tone: TONES.some((t) => t.value === saved.tone) ? saved.tone : 'professional',
            length: LENGTHS.some((l) => l.value === saved.length) ? saved.length : 'standard',
        };
    } catch {
        return { tone: 'professional', length: 'standard' };
    }
}

function remember(choice) {
    try {
        window.localStorage.setItem(STORE, JSON.stringify(choice));
    } catch {
        // Not stored: the defaults come back next time
    }
}

/** A short draft without sentences reads as a topic ("leave tomorrow"); anything longer is a draft to improve */
const looksLikeTopic = (text) => {
    const t = text.trim();
    return t !== '' && t.split(/\s+/).length <= 12 && !/[.!?]\s+\S/.test(t) && !t.includes('\n');
};

function Segmented({ label, options, value, onChange, disabled }) {
    return (
        <div className="flex items-center gap-2">
            <span className="text-[11px] font-medium text-muted-foreground">{label}</span>
            <div role="radiogroup" aria-label={label} className="inline-flex rounded-full border bg-background p-0.5">
                {options.map((o) => (
                    <button
                        key={o.value}
                        type="button"
                        role="radio"
                        aria-checked={value === o.value}
                        disabled={disabled}
                        onClick={() => onChange(o.value)}
                        className={cn(
                            'rounded-full px-2.5 py-1 text-xs font-medium transition-colors disabled:opacity-50',
                            value === o.value ? 'bg-violet-600 text-white shadow-sm' : 'text-muted-foreground hover:text-foreground',
                        )}
                    >
                        {o.label}
                    </button>
                ))}
            </div>
        </div>
    );
}

/** Which writer is ready: the on-device AI model, or (while it's off) the app's basic rule-based writer */
function EngineBadge({ status }) {
    if (!status) {
        return (
            <span className="inline-flex items-center gap-1 rounded-full bg-muted px-2 py-0.5 text-[10px] font-medium text-muted-foreground">
                <Loader2 className="size-3 animate-spin" /> Starting AI…
            </span>
        );
    }
    return status.engine === 'ai' ? (
        <span
            className="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-medium text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200"
            title={`${status.model} runs on this server: nothing you type leaves it.`}
        >
            <Cpu className="size-3" /> On-device AI{status.model ? ` · ${status.model}` : ''}
        </span>
    ) : (
        <span
            className="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-medium text-amber-800 dark:bg-amber-900/50 dark:text-amber-200"
            title="The on-device AI model isn't running, so the app's basic writer is used. It knows common work messages only."
        >
            Basic writer
        </span>
    );
}

/**
 * Chat → Intelligence, above the message box: writes a professional message from a topic, or improves the
 * user's draft, in the tone and length they pick. An AI model on this server writes it (ChatWritingController,
 * LocalModelWriter), or the app's own rules while that model is off: no outside AI service either way.
 * "Use this" puts the text in the message box to edit and send.
 */
export default function IntelligencePanel({ conversationId, draft, isGroup, onUse, onClose }) {
    const initial = useRef(remembered());
    const [mode, setMode] = useState(() => (draft.trim() && !looksLikeTopic(draft) ? 'improve' : 'write'));
    const [topic, setTopic] = useState(() => (looksLikeTopic(draft) ? draft.trim() : ''));
    const [tone, setTone] = useState(initial.current.tone);
    const [length, setLength] = useState(initial.current.length);
    const [result, setResult] = useState(null);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');
    const [status, setStatus] = useState(null);
    const [seconds, setSeconds] = useState(0);
    const variant = useRef(0);
    const latest = useRef(0);
    const topicRef = useRef(null);

    // Is the AI ready? (Asking also loads the model, so the first message doesn't wait for it)
    useEffect(() => {
        let alive = true;
        intelligenceStatus()
            .then((s) => alive && setStatus(s))
            .catch(() => alive && setStatus({ engine: 'rules', model: null }));
        return () => {
            alive = false;
        };
    }, []);

    // The AI takes a few seconds: count them, so the wait is visible
    useEffect(() => {
        if (!loading) return undefined;
        setSeconds(0);
        const timer = window.setInterval(() => setSeconds((s) => s + 1), 1000);
        return () => window.clearInterval(timer);
    }, [loading]);

    const source = mode === 'write' ? topic : draft;
    const ideas = isGroup ? GROUP_IDEAS : DIRECT_IDEAS;

    const run = async ({ text = source, nextMode = mode, nextTone = tone, nextLength = length, nextVariant = variant.current } = {}) => {
        if (!text.trim()) {
            setError(nextMode === 'improve' ? 'Type your message in the box below first, then improve it here.' : 'Type what the message is about first.');
            return;
        }
        const call = ++latest.current;
        variant.current = nextVariant;
        setLoading(true);
        setError('');
        try {
            const r = await composeMessage(conversationId, { mode: nextMode, text, tone: nextTone, length: nextLength, variant: nextVariant });
            if (call === latest.current) {
                setResult({ ...r, mode: nextMode });
                // The answer says which writer was really used (the AI may have stopped since the panel opened)
                setStatus((s) => (r.engine === 'ai' ? { engine: 'ai', model: s?.model ?? null } : { engine: 'rules', model: null }));
            }
        } catch (e) {
            if (call === latest.current) setError(e.message || 'Could not write the message. Please try again.');
        } finally {
            if (call === latest.current) setLoading(false);
        }
    };

    const changeMode = (next) => {
        setMode(next);
        setResult(null);
        setError('');
        variant.current = 0;
        if (next === 'write') requestAnimationFrame(() => topicRef.current?.focus());
    };

    const changeTone = (next) => {
        setTone(next);
        remember({ tone: next, length });
        if (result) run({ nextTone: next });
    };

    const changeLength = (next) => {
        setLength(next);
        remember({ tone, length: next });
        if (result) run({ nextLength: next });
    };

    const pickIdea = (idea) => {
        setTopic(idea);
        run({ text: idea, nextMode: 'write', nextVariant: 0 });
    };

    const copy = async () => {
        try {
            await copyText(result.text);
            toast.success('Copied.');
        } catch {
            toast.error('Could not copy. Select the text and copy it instead.');
        }
    };

    return (
        <section
            aria-label="Intelligence"
            onKeyDown={(e) => {
                if (e.key === 'Escape') {
                    e.stopPropagation();
                    onClose();
                }
            }}
            className="mb-2 overflow-hidden rounded-2xl border border-violet-200 bg-gradient-to-b from-violet-50 to-background shadow-sm dark:border-violet-900/60 dark:from-violet-950/40"
        >
            <header className="flex items-center gap-2.5 border-b border-violet-100 px-3 py-2 dark:border-violet-900/60">
                <span className="flex size-7 shrink-0 items-center justify-center rounded-lg bg-violet-600 text-white">
                    <Sparkles className="size-4" />
                </span>
                <span className="min-w-0 flex-1">
                    <span className="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                        <span className="text-sm leading-tight font-semibold">Intelligence</span>
                        <EngineBadge status={status} />
                    </span>
                    <span className="block truncate text-[11px] text-muted-foreground">
                        Any topic → a professional message. Runs on your own server; nothing is sent outside.
                    </span>
                </span>
                <button type="button" onClick={onClose} aria-label="Close Intelligence" className="rounded-full p-1 text-muted-foreground hover:bg-violet-100 hover:text-foreground dark:hover:bg-violet-900/50">
                    <X className="size-4" />
                </button>
            </header>

            <div className="max-h-[52vh] space-y-3 overflow-y-auto p-3">
                <div role="tablist" aria-label="What to do" className="grid grid-cols-2 gap-1 rounded-xl bg-muted/60 p-1">
                    {[
                        { value: 'write', label: 'Write from a topic', icon: Wand2 },
                        { value: 'improve', label: 'Improve my draft', icon: PenLine },
                    ].map(({ value, label, icon: Icon }) => (
                        <button
                            key={value}
                            type="button"
                            role="tab"
                            aria-selected={mode === value}
                            onClick={() => changeMode(value)}
                            className={cn(
                                'flex items-center justify-center gap-1.5 rounded-lg px-2 py-1.5 text-xs font-medium transition-colors',
                                mode === value ? 'bg-background text-violet-700 shadow-sm dark:text-violet-300' : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            <Icon className="size-3.5" /> {label}
                        </button>
                    ))}
                </div>

                {mode === 'write' ? (
                    <div className="space-y-2">
                        <form
                            className="flex gap-2"
                            onSubmit={(e) => {
                                e.preventDefault();
                                run({ nextVariant: 0 });
                            }}
                        >
                            <Input
                                ref={topicRef}
                                autoFocus
                                value={topic}
                                onChange={(e) => setTopic(e.target.value)}
                                maxLength={500}
                                placeholder='What is it about? e.g. "sick leave tomorrow"'
                                aria-label="Topic"
                                className="h-9 rounded-full bg-background"
                            />
                            <Button type="submit" size="sm" disabled={loading || !topic.trim()} className="h-9 shrink-0 rounded-full bg-violet-600 px-4 text-white hover:bg-violet-700">
                                {loading ? <Loader2 className="animate-spin" /> : <Sparkles />} Write
                            </Button>
                        </form>
                        {!result && (
                            <div className="flex flex-wrap gap-1.5">
                                {ideas.map((idea) => (
                                    <button
                                        key={idea}
                                        type="button"
                                        onClick={() => pickIdea(idea)}
                                        disabled={loading}
                                        className="rounded-full border bg-background px-2.5 py-1 text-[11px] text-muted-foreground transition-colors hover:border-violet-300 hover:text-violet-700 disabled:opacity-50"
                                    >
                                        {idea}
                                    </button>
                                ))}
                            </div>
                        )}
                    </div>
                ) : (
                    <div className="flex items-start gap-2">
                        <div className="min-w-0 flex-1 rounded-xl border bg-background px-3 py-2 text-xs">
                            {draft.trim() ? (
                                <p className="line-clamp-3 whitespace-pre-wrap break-words">{draft}</p>
                            ) : (
                                <p className="text-muted-foreground">Type your message in the box below, then improve it here.</p>
                            )}
                        </div>
                        <Button
                            type="button"
                            size="sm"
                            onClick={() => run({ nextVariant: 0 })}
                            disabled={loading || !draft.trim()}
                            className="h-9 shrink-0 rounded-full bg-violet-600 px-4 text-white hover:bg-violet-700"
                        >
                            {loading ? <Loader2 className="animate-spin" /> : <Wand2 />} Improve
                        </Button>
                    </div>
                )}

                <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
                    <Segmented label="Tone" options={TONES} value={tone} onChange={changeTone} disabled={loading} />
                    <Segmented label="Length" options={LENGTHS} value={length} onChange={changeLength} disabled={loading} />
                </div>

                {error && <p className="text-xs text-destructive">{error}</p>}

                {loading && !result && (
                    <div className="space-y-2 rounded-xl border bg-background px-3 py-3" aria-live="polite">
                        <p className="flex items-center gap-2 text-xs text-muted-foreground">
                            <Loader2 className="size-3.5 animate-spin text-violet-600" />
                            {status?.engine === 'ai' ? 'The on-device AI is writing your message' : 'Writing your message'}
                            {seconds > 0 ? ` · ${seconds}s` : '…'}
                        </p>
                        <div className="h-2.5 w-11/12 animate-pulse rounded bg-muted" />
                        <div className="h-2.5 w-4/5 animate-pulse rounded bg-muted" />
                        <div className="h-2.5 w-2/3 animate-pulse rounded bg-muted" />
                    </div>
                )}

                {result && (
                    <div className={cn('space-y-2 transition-opacity', loading && 'opacity-60')} aria-live="polite">
                        {loading && (
                            <p className="flex items-center gap-2 text-xs text-muted-foreground">
                                <Loader2 className="size-3.5 animate-spin text-violet-600" /> Rewriting{seconds > 0 ? ` · ${seconds}s` : '…'}
                            </p>
                        )}
                        {result.understood?.length > 0 && (
                            <div className="flex flex-wrap items-center gap-1">
                                <span className="text-[11px] text-muted-foreground">
                                    {result.mode === 'improve' ? 'Changes:' : 'Understood:'}
                                </span>
                                {result.understood.map((label) => (
                                    <span key={label} className="rounded-full bg-violet-100 px-2 py-0.5 text-[11px] font-medium text-violet-800 dark:bg-violet-900/60 dark:text-violet-200">
                                        {label}
                                    </span>
                                ))}
                            </div>
                        )}
                        <div className="rounded-xl border bg-background px-3 py-2.5 text-sm leading-relaxed whitespace-pre-wrap break-words">{result.text}</div>
                        {result.tip && <p className="text-[11px] text-amber-700 dark:text-amber-400">{result.tip}</p>}
                        <div className="flex flex-wrap items-center gap-2">
                            <Button type="button" size="sm" onClick={() => onUse(result.text)} disabled={loading} className="rounded-full bg-violet-600 text-white hover:bg-violet-700">
                                <Check /> Use this
                            </Button>
                            <Button type="button" size="sm" variant="outline" className="rounded-full" onClick={() => run({ nextVariant: variant.current + 1 })} disabled={loading}>
                                <RefreshCw className={cn(loading && 'animate-spin')} /> Try another
                            </Button>
                            <Button type="button" size="sm" variant="ghost" className="rounded-full" onClick={copy} disabled={loading}>
                                <Copy /> Copy
                            </Button>
                            <span className="ml-auto hidden text-[11px] text-muted-foreground sm:inline">You can edit it before sending.</span>
                        </div>
                    </div>
                )}
            </div>
        </section>
    );
}
