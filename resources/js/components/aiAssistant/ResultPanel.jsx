import { useState } from 'react';
import { ChevronDown, Download, ImageIcon, Loader2, RotateCcw, Shuffle, Sparkles, ThumbsDown, ThumbsUp, Timer, Trash2, Wand2 } from 'lucide-react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { enhancerLabel, ratio } from './bits';

const QUICK_CHANGES = ['Brighter', 'Warmer colours', 'Closer view', 'More minimal', 'Plain background', 'More vibrant'];

function Waiting({ busy, elapsed, wait, aspect, onCancel }) {
    return (
        <div
            className="relative mx-auto flex max-h-[68vh] w-full max-w-[680px] items-center justify-center overflow-hidden rounded-2xl bg-gradient-to-br from-violet-100 via-fuchsia-50 to-sky-100 dark:from-violet-950 dark:via-slate-900 dark:to-sky-950"
            style={{ aspectRatio: ratio(aspect) }}
        >
            <div className="absolute inset-0 animate-pulse bg-white/30 dark:bg-white/5" />
            <div className="relative z-10 flex max-w-xs flex-col items-center gap-3 px-6 text-center">
                {wait > 0 ? (
                    <>
                        <span className="flex size-14 items-center justify-center rounded-full bg-white/80 text-violet-600 shadow-sm dark:bg-slate-800">
                            <Timer className="size-7" />
                        </span>
                        <p className="text-[15px] font-semibold text-violet-900 dark:text-violet-100">Starting in {wait} s</p>
                        <p className="text-[12px] text-violet-900/70 dark:text-violet-200/70">
                            The free image service makes one image every 45 seconds for this server. Yours starts by itself; the prompt is ready.
                        </p>
                        <Button type="button" variant="outline" size="sm" onClick={onCancel}>
                            Cancel
                        </Button>
                    </>
                ) : (
                    <>
                        <span className="flex size-14 items-center justify-center rounded-full bg-white/80 text-violet-600 shadow-sm dark:bg-slate-800">
                            <Loader2 className="size-7 animate-spin" />
                        </span>
                        <p className="text-[15px] font-semibold text-violet-900 dark:text-violet-100">
                            {busy === 'refine' ? 'Making your change…' : busy === 'enhance' ? 'Improving your prompt…' : 'Creating your image…'}
                        </p>
                        <p className="text-[12px] text-violet-900/70 dark:text-violet-200/70">
                            {elapsed} s · usually 10–30 s
                        </p>
                    </>
                )}
            </div>
        </div>
    );
}

function Empty() {
    const steps = [
        ['Describe it', 'A few words are enough: the AI fills in the details.'],
        ['Check the prompt', 'See and edit what the AI wrote before the image is made.'],
        ['Rate the result', 'Your likes and dislikes teach it your taste for next time.'],
    ];
    return (
        <div className="flex min-h-[420px] flex-col items-center justify-center gap-5 px-6 py-10 text-center">
            <span className="flex size-16 items-center justify-center rounded-2xl bg-violet-100 text-violet-600 dark:bg-violet-950 dark:text-violet-300">
                <ImageIcon className="size-8" />
            </span>
            <div>
                <h2 className="text-lg font-semibold">Your images appear here</h2>
                <p className="mt-1 text-[13px] text-muted-foreground">Describe an image on the left and press Create image.</p>
            </div>
            <ol className="grid w-full max-w-2xl gap-3 sm:grid-cols-3">
                {steps.map(([title, text], i) => (
                    <li key={title} className="rounded-xl border bg-background p-3 text-left">
                        <span className="mb-1 flex size-6 items-center justify-center rounded-full bg-violet-600 text-[11px] font-semibold text-white">{i + 1}</span>
                        <span className="block text-[13px] font-semibold">{title}</span>
                        <span className="block text-[11px] text-muted-foreground">{text}</span>
                    </li>
                ))}
            </ol>
        </div>
    );
}

/**
 * The right card: the image being made (or the free tier's countdown), else the chosen image with its rating,
 * download, variation, reuse and delete buttons, and "refine" (say what to change; the same start is kept).
 */
export default function ResultPanel({ image, busy, elapsed, wait, pendingAspect, onCancelWait, onRate, onDownload, onVariation, onReuse, onDelete, onRefine, styleLabel }) {
    const [instruction, setInstruction] = useState('');
    const [showPrompt, setShowPrompt] = useState(false);
    const making = (busy && busy !== 'enhance') || wait > 0;

    function submitRefine(text) {
        const value = (text ?? instruction).trim();
        if (!value) return;
        onRefine(value);
        setInstruction('');
    }

    return (
        <section className="rounded-2xl border bg-card p-4 shadow-sm md:p-5" aria-label="Your image" aria-busy={making}>
            {making ? (
                <Waiting busy={busy} elapsed={elapsed} wait={wait} aspect={pendingAspect} onCancel={onCancelWait} />
            ) : !image ? (
                <Empty />
            ) : (
                <>
                    <div className="flex justify-center rounded-2xl bg-[repeating-conic-gradient(#f4f3f8_0%_25%,#ffffff_0%_50%)] bg-[length:20px_20px] dark:bg-[repeating-conic-gradient(#1e1b2e_0%_25%,#15131f_0%_50%)]">
                        <img
                            key={image.id}
                            src={image.url}
                            alt={image.idea}
                            className="max-h-[68vh] w-auto max-w-full rounded-2xl object-contain shadow-sm"
                            style={{ aspectRatio: ratio(image.aspect) }}
                        />
                    </div>

                    <div className="mt-4 flex flex-wrap items-center gap-2">
                        <div className="flex items-center gap-1 rounded-full border bg-background p-1">
                            <button
                                type="button"
                                onClick={() => onRate(image, image.rating === 1 ? 0 : 1)}
                                aria-pressed={image.rating === 1}
                                title="I like this: more like it"
                                className={cn(
                                    'flex items-center gap-1.5 rounded-full px-3 py-1.5 text-[12px] font-medium transition-colors',
                                    image.rating === 1 ? 'bg-emerald-600 text-white' : 'text-muted-foreground hover:bg-emerald-50 hover:text-emerald-700 dark:hover:bg-emerald-950',
                                )}
                            >
                                <ThumbsUp className="size-4" /> Like
                            </button>
                            <button
                                type="button"
                                onClick={() => onRate(image, image.rating === -1 ? 0 : -1)}
                                aria-pressed={image.rating === -1}
                                title="Not for me: less like it"
                                className={cn(
                                    'flex items-center gap-1.5 rounded-full px-3 py-1.5 text-[12px] font-medium transition-colors',
                                    image.rating === -1 ? 'bg-rose-600 text-white' : 'text-muted-foreground hover:bg-rose-50 hover:text-rose-700 dark:hover:bg-rose-950',
                                )}
                            >
                                <ThumbsDown className="size-4" /> Dislike
                            </button>
                        </div>
                        <Button asChild variant="outline" size="sm">
                            <a href={image.download_url} onClick={() => onDownload(image)}>
                                <Download /> Download
                            </a>
                        </Button>
                        <Button type="button" variant="outline" size="sm" onClick={() => onVariation(image)} title="The same prompt, drawn again differently">
                            <Shuffle /> Variation
                        </Button>
                        <Button type="button" variant="outline" size="sm" onClick={() => onReuse(image)} title="Put this idea, style, size and prompt back on the left">
                            <RotateCcw /> Reuse
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={() => onDelete(image)}
                            className="ml-auto text-muted-foreground hover:bg-rose-50 hover:text-rose-600"
                            title="Delete this image"
                        >
                            <Trash2 />
                        </Button>
                    </div>

                    <form
                        className="mt-4 rounded-xl border border-violet-200 bg-violet-50/50 p-3 dark:border-violet-900 dark:bg-violet-950/30"
                        onSubmit={(e) => {
                            e.preventDefault();
                            submitRefine();
                        }}
                    >
                        <label htmlFor="ai-refine" className="mb-2 flex items-center gap-1.5 text-[12px] font-semibold text-violet-800 dark:text-violet-200">
                            <Wand2 className="size-3.5" /> Refine this image
                        </label>
                        <div className="flex gap-2">
                            <Input
                                id="ai-refine"
                                value={instruction}
                                maxLength={300}
                                onChange={(e) => setInstruction(e.target.value)}
                                placeholder="What should change? e.g. brighter, add a city skyline behind"
                                className="bg-background text-[13px]"
                            />
                            <Button type="submit" disabled={!instruction.trim()} className="bg-violet-600 text-white hover:bg-violet-700">
                                <Sparkles /> Apply
                            </Button>
                        </div>
                        <div className="mt-2 flex flex-wrap gap-1.5">
                            {QUICK_CHANGES.map((c) => (
                                <button
                                    key={c}
                                    type="button"
                                    onClick={() => submitRefine(c)}
                                    className="rounded-full border bg-background px-2.5 py-1 text-[11px] text-foreground/80 transition-colors hover:border-violet-300 hover:text-violet-700"
                                >
                                    {c}
                                </button>
                            ))}
                        </div>
                        <p className="mt-2 text-[11px] text-muted-foreground">Keeps the same start, so only what you ask for changes. What you ask for here also teaches your taste.</p>
                    </form>

                    <div className="mt-4 text-[12px]">
                        <p className="font-medium text-foreground">{image.idea}</p>
                        {image.instruction && <p className="mt-0.5 text-muted-foreground">Refined: “{image.instruction}”</p>}
                        <p className="mt-1 text-[11px] text-muted-foreground">
                            {[styleLabel(image.style), `${image.aspect} · ${image.width}×${image.height}`, image.model, `seed ${image.seed}`, enhancerLabel(image.enhancer)]
                                .filter(Boolean)
                                .join(' · ')}
                        </p>
                        <button
                            type="button"
                            onClick={() => setShowPrompt((v) => !v)}
                            className="mt-2 inline-flex items-center gap-1 text-[11px] font-medium text-violet-700 hover:underline dark:text-violet-300"
                            aria-expanded={showPrompt}
                        >
                            <ChevronDown className={cn('size-3 transition-transform', showPrompt && 'rotate-180')} /> Prompt used
                        </button>
                        {showPrompt && <p className="mt-1 rounded-lg bg-muted/60 p-2 text-[12px] leading-relaxed text-foreground/80">{image.prompt}</p>}
                    </div>
                </>
            )}
        </section>
    );
}
