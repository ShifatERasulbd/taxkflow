import { useEffect, useRef, useState } from 'react';
import { Bot, Globe, Loader2, MessageCircle, RotateCcw, Send, Sparkles, ThumbsDown, ThumbsUp, User } from 'lucide-react';

import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { useAppContext } from '@/context/AppContext';
import { getImage, sendFeedback, sendMessage } from './api';

const SUGGESTIONS = [
    'How do I create a task?',
    'Where can I see my tasks?',
    'Create a pencil sketch of an old tea shop on a rainy street',
    'Line art of a horse, coloring page style',
    'Typography poster that says "Eid Mubarak" in gold on black, serif font',
    'Create an image of a sunset over a calm lake, watercolour style',
];

/** The kinds of picture that can be asked for: a tap starts the message ("" is where the words to set go) */
const IMAGE_TYPES = [
    { label: 'Photo', text: 'Create a photo of ' },
    { label: 'Sketch', text: 'Create a pencil sketch of ' },
    { label: 'Line art', text: 'Create a line art drawing of ' },
    { label: 'Typography', text: 'Create a typography design that says "" in white on black' },
    { label: 'Logo', text: 'Create a typographic logo for ""' },
    { label: 'Poster', text: 'Create a poster of ' },
    { label: 'Watercolour', text: 'Create a watercolour painting of ' },
    { label: 'Anime', text: 'Create an anime illustration of ' },
    { label: 'Pixel art', text: 'Create pixel art of ' },
];

/** A picture's style, in words */
const STYLE_LABEL = {
    photo: 'Photo',
    product: 'Product shot',
    fashion: 'Fashion',
    poster: 'Poster',
    illustration: 'Illustration',
    '3d': '3D render',
    watercolour: 'Watercolour',
    cinematic: 'Cinematic',
    anime: 'Anime',
    logo: 'Logo',
    sketch: 'Pencil sketch',
    lineart: 'Line art',
    oil: 'Oil painting',
    pixel: 'Pixel art',
    vector: 'Flat vector',
    comic: 'Comic',
    typography: 'Typography',
};

/** Where a reply came from, in words */
const ENGINE_LABEL = {
    image: 'Image maker',
    ai: 'AI model',
    knowledge: 'Approved answer',
    web: 'From the web',
    rules: 'Basic help',
};

/** A web reply, by who wrote it from the findings */
const WEB_LABEL = {
    ai: 'AI answer · from the web',
    summary: 'From the web · summary',
    none: 'Web search',
};

/** How sure the web findings are, in words and colour */
const CONFIDENCE = {
    high: {
        label: 'High confidence',
        className: 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200',
    },
    medium: {
        label: 'Medium confidence',
        className: 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200',
    },
    low: {
        label: 'Low confidence',
        className: 'border-orange-200 bg-orange-50 text-orange-800 dark:border-orange-900 dark:bg-orange-950/40 dark:text-orange-200',
    },
    none: {
        label: 'Nothing relevant found',
        className: 'border-slate-200 bg-slate-50 text-slate-700 dark:border-slate-800 dark:bg-slate-900/60 dark:text-slate-300',
    },
};

/** What was looked up, in words */
const KIND_LABEL = {
    acronym: 'what an abbreviation stands for',
    person: 'who someone is',
    definition: 'what something is',
    general: 'a general question',
};

/** Who wrote a web answer, in words */
const ANSWERED_BY = {
    ai: 'Written by the AI model from the sources above, then checked against them.',
    summary: 'Summarised straight from the sources (the AI model was busy, or its answer did not match the sources).',
    none: 'Nothing found was about the question, so no answer was made up.',
};

/** The site of a link: "en.wikipedia.org" */
function hostOf(url) {
    try {
        return new URL(url).hostname.replace(/^www\./, '');
    } catch {
        return url;
    }
}

/** A reply's text, and the sources listed at its end ("Sources:\n[1] HTM – https://…", or "- https://…" in older answers) */
function splitSources(text) {
    const value = String(text ?? '');
    const at = value.search(/\n\s*Sources:\s*\n/);
    if (at < 0) return { body: value, sources: [] };

    const sources = value
        .slice(at)
        .split('\n')
        .map((line) => line.trim().match(/^(?:\[(\d+)\]\s*)?(?:-\s*)?(.*?)\s*(?:[–-]\s*)?(https?:\/\/\S+)$/))
        .filter(Boolean)
        .map(([, n, title, url]) => ({ n: n ?? null, title: title || hostOf(url), url }));

    return sources.length ? { body: value.slice(0, at).trimEnd(), sources } : { body: value, sources: [] };
}

/** The sources a web answer cites, as links */
function SourceLinks({ sources }) {
    return (
        <div className="mt-3 border-t pt-2">
            <span className="text-[11px] font-medium uppercase tracking-wide text-muted-foreground">Sources</span>
            <ul className="mt-1 space-y-1">
                {sources.map((source) => (
                    <li key={source.url}>
                        <a
                            href={source.url}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="flex min-w-0 items-center gap-2 text-[12px] text-violet-700 hover:underline dark:text-violet-300"
                        >
                            {source.n && (
                                <span className="shrink-0 rounded bg-violet-100 px-1.5 font-mono text-[10px] text-violet-800 dark:bg-violet-950/60 dark:text-violet-200">
                                    {source.n}
                                </span>
                            )}
                            <span className="truncate">{source.title}</span>
                            <span className="shrink-0 text-muted-foreground">{hostOf(source.url)}</span>
                        </a>
                    </li>
                ))}
            </ul>
        </div>
    );
}

/** A relevance score's bar colour: about the question, partly, or not at all */
function scoreColour(score) {
    if (score >= 75) return 'bg-emerald-500';
    if (score >= 40) return 'bg-violet-500';
    return 'bg-slate-300 dark:bg-slate-600';
}

/** What the web research did for a reply: how sure it is, what was searched, and how each result scored */
function ResearchPanel({ research }) {
    const confidence = CONFIDENCE[research.confidence] ?? CONFIDENCE.none;
    const seconds = Math.max(0.1, (research.ms ?? 0) / 1000).toFixed(1);
    const queries = research.queries ?? [];

    return (
        <details className="group mt-1.5 w-full max-w-lg rounded-xl border bg-background/60 text-[11px] text-muted-foreground">
            <summary className="flex cursor-pointer list-none flex-wrap items-center gap-1.5 px-2.5 py-1.5 [&::-webkit-details-marker]:hidden">
                <Globe className="size-3.5 text-violet-600 dark:text-violet-300" aria-hidden="true" />
                <span className={`rounded-full border px-2 py-0.5 font-medium ${confidence.className}`}>{confidence.label}</span>
                {research.failed ? (
                    <span>The web search could not be reached</span>
                ) : (
                    <span>
                        Checked {research.checked} web {research.checked === 1 ? 'result' : 'results'} · used {research.relevant}
                    </span>
                )}
                <span className="ml-auto font-medium text-violet-700 group-open:hidden dark:text-violet-300">How I found this</span>
                <span className="ml-auto hidden font-medium text-violet-700 group-open:inline dark:text-violet-300">Hide</span>
            </summary>
            <div className="space-y-2 border-t px-2.5 py-2 leading-relaxed">
                <p>
                    <span className="font-medium text-foreground">Looked up:</span> {research.subject || 'the question'} (
                    {KIND_LABEL[research.kind] ?? KIND_LABEL.general})
                    {queries.length > 0 && (
                        <>
                            {' · searched '}
                            {queries.map((q) => `“${q}”`).join(', ')}
                            {research.planned_by === 'ai' ? ' (search words chosen by the AI model)' : ''}
                        </>
                    )}
                    {` · ${seconds}s`}
                </p>
                {research.sources?.length > 0 && (
                    <ul className="space-y-1" aria-label="Web results and how relevant each was">
                        {research.sources.map((source) => (
                            <li key={source.url || source.title} className="flex min-w-0 items-center gap-2">
                                <span
                                    className={`w-12 shrink-0 font-medium ${
                                        source.cited ? 'text-emerald-700 dark:text-emerald-300' : source.n ? 'text-violet-700 dark:text-violet-300' : ''
                                    }`}
                                >
                                    {source.cited ? 'Cited' : source.n ? 'Read' : 'Skipped'}
                                </span>
                                <div
                                    className="h-1.5 w-14 shrink-0 overflow-hidden rounded-full bg-muted"
                                    role="img"
                                    aria-label={`Relevance ${source.score}%`}
                                >
                                    <div className={`h-full rounded-full ${scoreColour(source.score)}`} style={{ width: `${source.score}%` }} />
                                </div>
                                <span className="w-8 shrink-0 text-right tabular-nums">{source.score}%</span>
                                <a
                                    href={source.url}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className={`truncate hover:underline ${source.n ? 'text-foreground' : 'line-through decoration-muted-foreground/40'}`}
                                >
                                    {source.title}
                                </a>
                            </li>
                        ))}
                    </ul>
                )}
                <p>
                    {research.failed ? 'Answered from the AI model’s own knowledge.' : ANSWERED_BY[research.answered_by] ?? ''}
                    {research.kept ? ' Saved as an answer for the next person who asks.' : ''}
                </p>
            </div>
        </details>
    );
}

/** How many earlier messages go with a new question, so follow-ups make sense */
const HISTORY_TURNS = 12;

/** How often a picture being drawn is checked on */
const POLL_MS = 4000;

/** Where the drawing of a picture is, in words */
function drawingLabel(progress) {
    if (!progress || progress.status === 'unreachable') return 'Waiting for the image engine…';
    if (progress.status === 'queued') {
        return progress.position > 0
            ? `Waiting in line: ${progress.position} ${progress.position === 1 ? 'picture' : 'pictures'} ahead…`
            : 'Starting…';
    }
    if (progress.step <= 0) return 'Getting ready to draw…';
    if (progress.step >= progress.steps) return 'Finishing touches…';
    return `Drawing… step ${progress.step} of ${progress.steps}`;
}

/** A picture still being drawn: its shape, with how far it got */
function DrawingPlaceholder({ image, progress }) {
    const percent = progress?.steps ? Math.min(100, Math.round((progress.step / progress.steps) * 100)) : 0;

    return (
        <div
            className="mt-2 flex w-72 max-w-full flex-col items-center justify-center gap-3 rounded-2xl border border-dashed border-violet-300 bg-violet-50/60 p-4 text-center text-[13px] text-violet-800 dark:border-violet-800 dark:bg-violet-950/30 dark:text-violet-200"
            style={{ aspectRatio: `${image.width || 1} / ${image.height || 1}`, maxHeight: '24rem' }}
            role="status"
        >
            <Loader2 className="size-6 animate-spin" aria-hidden="true" />
            <span>{drawingLabel(progress)}</span>
            <div className="h-1.5 w-4/5 overflow-hidden rounded-full bg-violet-200 dark:bg-violet-900">
                <div className="h-full rounded-full bg-violet-600 transition-all duration-700" style={{ width: `${percent}%` }} />
            </div>
        </div>
    );
}

export default function AiAssistant() {
    const { setPageTitle } = useAppContext();
    const [messages, setMessages] = useState([]);
    const [draft, setDraft] = useState('');
    const [sending, setSending] = useState(false);
    const [error, setError] = useState('');
    const bottomRef = useRef(null);
    const inputRef = useRef(null);

    useEffect(() => {
        setPageTitle('AI Assistant');
    }, [setPageTitle]);

    useEffect(() => {
        bottomRef.current?.scrollIntoView({ behavior: 'smooth', block: 'end' });
    }, [messages.length, sending]);

    // Pictures still being drawn are checked on every few seconds, until each is ready or failed
    const pendingIds = messages
        .filter((m) => m.image?.status === 'pending')
        .map((m) => m.image.id)
        .join(',');

    useEffect(() => {
        if (!pendingIds) return undefined;
        let stopped = false;
        let timer;

        async function check() {
            for (const id of pendingIds.split(',').map(Number)) {
                let update;
                try {
                    const result = await getImage(id);
                    update = (m) => ({ ...m, image: result.image, progress: result.progress, text: result.message ?? m.text });
                } catch (e) {
                    // Gone (deleted): stop asking. Anything else: asked again next time.
                    if (e.status !== 404) continue;
                    update = (m) => ({ ...m, image: { ...m.image, status: 'failed' }, text: 'This picture is no longer available.' });
                }
                if (stopped) return;
                setMessages((items) => items.map((m) => (m.image?.id === id ? update(m) : m)));
            }
            if (!stopped) timer = setTimeout(check, POLL_MS);
        }

        timer = setTimeout(check, POLL_MS);
        return () => {
            stopped = true;
            clearTimeout(timer);
        };
    }, [pendingIds]);

    async function submitMessage(text = draft) {
        const message = text.trim();
        if (!message || sending) return;

        // The earlier turns, each cut to what the server accepts; a turn with no text is left out
        const history = messages
            .slice(-HISTORY_TURNS)
            .map((m) => ({ role: m.role, content: String(m.text ?? '').slice(0, 2000) }))
            .filter((turn) => turn.content.trim() !== '');
        // The image made last in this chat: "make it brighter" changes it
        const lastImage = [...messages].reverse().find((m) => m.image)?.image;
        const userMessage = { id: `${Date.now()}-user`, role: 'user', text: message };

        setDraft('');
        setError('');
        setMessages((items) => [...items, userMessage]);
        setSending(true);

        try {
            const result = await sendMessage(message, history, lastImage?.id ?? null);
            setMessages((items) => [
                ...items,
                {
                    id: `${Date.now()}-assistant`,
                    role: 'assistant',
                    text: result.reply,
                    questionId: result.question_id,
                    engine: result.engine,
                    research: result.research ?? null,
                    image: result.image ?? null,
                    rating: null,
                },
            ]);
        } catch (e) {
            setMessages((items) => items.filter((item) => item.id !== userMessage.id));
            setDraft(message);
            setError(e.message || 'The assistant could not reply. Please try again.');
        } finally {
            setSending(false);
        }
    }

    /** Rates a reply; tapping the same rating again takes it back */
    async function rate(id, rating) {
        const message = messages.find((m) => m.id === id);
        if (!message?.questionId) return;

        const next = message.rating === rating ? 0 : rating;
        setMessages((items) => items.map((m) => (m.id === id ? { ...m, rating: next || null } : m)));

        try {
            await sendFeedback(message.questionId, next);
        } catch {
            setMessages((items) => items.map((m) => (m.id === id ? { ...m, rating: message.rating } : m)));
        }
    }

    function handleSubmit(event) {
        event.preventDefault();
        submitMessage();
    }

    function handleKeyDown(event) {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            submitMessage();
        }
    }

    /** Starts a message for a kind of picture, with the cursor where the words or the subject go */
    function pickType(type) {
        setDraft(type.text);
        setError('');
        requestAnimationFrame(() => {
            const field = inputRef.current;
            if (!field) return;
            const quotes = type.text.indexOf('""');
            const at = quotes >= 0 ? quotes + 1 : type.text.length;
            field.focus();
            field.setSelectionRange?.(at, at);
        });
    }

    function startOver() {
        setMessages([]);
        setDraft('');
        setError('');
    }

    return (
        <div className="mx-auto flex min-h-[calc(100vh-9rem)] max-w-4xl flex-col gap-4">
            <header className="flex flex-col gap-3 rounded-2xl border bg-card p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between sm:p-5">
                <div className="flex items-center gap-3">
                    <span className="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-violet-500 to-fuchsia-500 text-white shadow-md shadow-violet-300/50 dark:shadow-none">
                        <Sparkles className="size-6" />
                    </span>
                    <div>
                        <h1 className="text-xl font-semibold leading-tight">AI Assistant</h1>
                        <p className="mt-1 text-[13px] text-muted-foreground">Ask about this app, ask anything, or have an image made.</p>
                    </div>
                </div>
                <div className="flex items-center gap-2 self-start rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-[11px] font-medium text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200 sm:self-auto">
                    <span className="size-2 rounded-full bg-emerald-500" />
                    AI model · on this server
                </div>
            </header>

            <section className="flex min-h-[28rem] flex-1 flex-col overflow-hidden rounded-2xl border bg-card shadow-sm" aria-label="Assistant conversation">
                <div className="flex items-center justify-between border-b px-4 py-3 sm:px-5">
                    <div className="flex items-center gap-2 text-sm font-medium">
                        <MessageCircle className="size-4 text-violet-600" />
                        Conversation
                    </div>
                    {messages.length > 0 && (
                        <Button type="button" variant="ghost" size="sm" onClick={startOver} disabled={sending}>
                            <RotateCcw />
                            Start over
                        </Button>
                    )}
                </div>

                <div className="flex-1 space-y-5 overflow-y-auto p-4 sm:p-6" aria-live="polite">
                    {messages.length === 0 ? (
                        <div className="mx-auto flex min-h-72 max-w-xl flex-col items-center justify-center text-center">
                            <span className="mb-4 flex size-14 items-center justify-center rounded-2xl bg-violet-100 text-violet-700 dark:bg-violet-950/60 dark:text-violet-200">
                                <Bot className="size-7" />
                            </span>
                            <h2 className="text-lg font-semibold">Hi! How can I help?</h2>
                            <p className="mt-2 max-w-md text-sm leading-relaxed text-muted-foreground">
                                I can help with TaxkFlow, answer general questions, and make pictures on this server: photos, pencil
                                sketches, line art, watercolour, anime, posters, logos and typography (a drawn picture takes a few minutes; words
                                set as typography are instant). Then ask me to change it, for example "make it brighter" or "make it line art". I can
                                be wrong, so check important details. Your questions and ratings may be reviewed by your administrator to improve my
                                answers.
                            </p>
                            <div className="mt-6 grid w-full gap-2 sm:grid-cols-2">
                                {SUGGESTIONS.map((suggestion) => (
                                    <button
                                        key={suggestion}
                                        type="button"
                                        onClick={() => submitMessage(suggestion)}
                                        disabled={sending}
                                        className="rounded-xl border bg-background px-3 py-2.5 text-left text-[13px] transition-colors hover:border-violet-300 hover:bg-violet-50 disabled:opacity-60 dark:hover:bg-violet-950/30"
                                    >
                                        {suggestion}
                                    </button>
                                ))}
                            </div>
                        </div>
                    ) : (
                        messages.map((message) => {
                            const isUser = message.role === 'user';
                            const { body, sources } = isUser ? { body: message.text, sources: [] } : splitSources(message.text);
                            const engineLabel =
                                message.engine === 'web' && message.research ? WEB_LABEL[message.research.answered_by] : ENGINE_LABEL[message.engine];
                            return (
                                <div key={message.id} className={`flex gap-3 ${isUser ? 'justify-end' : 'justify-start'}`}>
                                    {!isUser && (
                                        <span className="flex size-8 shrink-0 items-center justify-center rounded-full bg-violet-100 text-violet-700 dark:bg-violet-950/60 dark:text-violet-200">
                                            <Bot className="size-4" />
                                        </span>
                                    )}
                                    <div className={`flex max-w-[85%] flex-col ${isUser ? 'items-end' : 'items-start'}`}>
                                        <div
                                            className={`rounded-2xl px-4 py-3 text-sm leading-relaxed ${
                                                isUser ? 'rounded-br-md bg-violet-600 text-white' : 'rounded-bl-md border bg-background text-foreground'
                                            }`}
                                        >
                                            <p className="whitespace-pre-wrap">{body}</p>
                                            {sources.length > 0 && <SourceLinks sources={sources} />}
                                        </div>
                                        {!isUser && message.research && <ResearchPanel research={message.research} />}
                                        {!isUser && message.image?.status === 'pending' && (
                                            <DrawingPlaceholder image={message.image} progress={message.progress} />
                                        )}
                                        {!isUser && message.image && (message.image.status ?? 'ready') === 'ready' && (
                                            <figure className="mt-2 overflow-hidden rounded-2xl border bg-muted">
                                                <img
                                                    src={message.image.url}
                                                    alt={message.image.idea}
                                                    loading="lazy"
                                                    className="max-h-96 w-auto max-w-full object-contain"
                                                />
                                                <figcaption className="flex flex-wrap items-center justify-between gap-2 px-3 py-2 text-[11px] text-muted-foreground">
                                                    {STYLE_LABEL[message.image.style] && (
                                                        <span className="rounded-full bg-violet-100 px-2 py-0.5 font-medium text-violet-700 dark:bg-violet-950/60 dark:text-violet-200">
                                                            {STYLE_LABEL[message.image.style]}
                                                        </span>
                                                    )}
                                                    <details className="min-w-0">
                                                        <summary className="cursor-pointer font-medium text-violet-700 dark:text-violet-300">Prompt used</summary>
                                                        <p className="mt-1 leading-relaxed">{message.image.prompt}</p>
                                                    </details>
                                                    <a
                                                        href={message.image.download_url}
                                                        className="font-medium text-violet-700 hover:underline dark:text-violet-300"
                                                    >
                                                        Download
                                                    </a>
                                                </figcaption>
                                            </figure>
                                        )}
                                        {!isUser && message.questionId && (
                                            <div className="mt-1.5 flex items-center gap-1 text-[11px] text-muted-foreground">
                                                <span className="mr-1">{engineLabel ?? ''}</span>
                                                <button
                                                    type="button"
                                                    onClick={() => rate(message.id, 1)}
                                                    aria-pressed={message.rating === 1}
                                                    aria-label="Helpful"
                                                    title="Helpful"
                                                    className={`rounded-md p-1 transition-colors hover:bg-emerald-50 hover:text-emerald-700 ${
                                                        message.rating === 1 ? 'text-emerald-700' : ''
                                                    }`}
                                                >
                                                    <ThumbsUp className="size-3.5" />
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => rate(message.id, -1)}
                                                    aria-pressed={message.rating === -1}
                                                    aria-label="Not helpful"
                                                    title="Not helpful"
                                                    className={`rounded-md p-1 transition-colors hover:bg-rose-50 hover:text-rose-700 ${
                                                        message.rating === -1 ? 'text-rose-700' : ''
                                                    }`}
                                                >
                                                    <ThumbsDown className="size-3.5" />
                                                </button>
                                            </div>
                                        )}
                                    </div>
                                    {isUser && (
                                        <span className="flex size-8 shrink-0 items-center justify-center rounded-full bg-muted text-muted-foreground">
                                            <User className="size-4" />
                                        </span>
                                    )}
                                </div>
                            );
                        })
                    )}

                    {sending && (
                        <div className="flex items-center gap-3 text-sm text-muted-foreground">
                            <span className="flex size-8 items-center justify-center rounded-full bg-violet-100 text-violet-700 dark:bg-violet-950/60 dark:text-violet-200">
                                <Bot className="size-4" />
                            </span>
                            <span className="flex items-center gap-2">
                                <Loader2 className="size-4 animate-spin" />
                                Thinking…
                            </span>
                        </div>
                    )}
                    <div ref={bottomRef} />
                </div>

                <div className="border-t bg-muted/20 p-3 sm:p-4">
                    {error && (
                        <p role="alert" className="mb-2 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-[13px] text-rose-800 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-200">
                            {error}
                        </p>
                    )}
                    <div className="mb-2 flex flex-wrap items-center gap-1.5" role="group" aria-label="Kinds of picture">
                        <span className="mr-1 text-[11px] text-muted-foreground">Make a</span>
                        {IMAGE_TYPES.map((type) => (
                            <button
                                key={type.label}
                                type="button"
                                onClick={() => pickType(type)}
                                disabled={sending}
                                className="rounded-full border bg-background px-2.5 py-1 text-[11px] font-medium text-foreground/80 transition-colors hover:border-violet-300 hover:bg-violet-50 hover:text-violet-700 disabled:opacity-60 dark:hover:bg-violet-950/30"
                            >
                                {type.label}
                            </button>
                        ))}
                    </div>
                    <form onSubmit={handleSubmit} className="flex items-end gap-2">
                        <Textarea
                            ref={inputRef}
                            value={draft}
                            onChange={(event) => setDraft(event.target.value)}
                            onKeyDown={handleKeyDown}
                            placeholder="Ask the AI Assistant, or describe a picture: a sketch, line art, typography…"
                            aria-label="Message the AI Assistant"
                            maxLength={2000}
                            rows={2}
                            disabled={sending}
                            className="min-h-12 max-h-36 resize-y bg-background text-sm"
                        />
                        <Button
                            type="submit"
                            disabled={sending || !draft.trim()}
                            aria-label="Send message"
                            className="size-12 shrink-0 bg-violet-600 text-white hover:bg-violet-700"
                        >
                            {sending ? <Loader2 className="animate-spin" /> : <Send />}
                        </Button>
                    </form>
                    <p className="mt-2 text-center text-[11px] text-muted-foreground">
                        Enter to send · Shift + Enter for a new line · Rate replies with 👍 or 👎 to help it improve
                    </p>
                </div>
            </section>
        </div>
    );
}
