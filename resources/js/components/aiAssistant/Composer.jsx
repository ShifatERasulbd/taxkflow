import { Check, Copy, Heart, Loader2, RefreshCw, Sparkles, Wand2, X } from 'lucide-react';
import { toast } from 'sonner';

import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { copyText } from '@/lib/copyText';
import { cn } from '@/lib/utils';
import { Toggle, enhancerLabel, ratio } from './bits';

const IDEAS = [
    'A summer linen dress on a mannequin in a bright boutique window',
    'Flat lay of folded denim jackets and white sneakers',
    'Eid sale poster with lanterns and a crescent moon',
    'Our team celebrating a product launch in a modern office',
    'Minimal logo for a modern fashion brand',
];

const MAX_IDEA = 1000;

function SectionLabel({ children, aside }) {
    return (
        <div className="mb-2 flex items-center justify-between gap-2">
            <span className="text-[12px] font-semibold uppercase tracking-wide text-muted-foreground">{children}</span>
            {aside}
        </div>
    );
}

/**
 * The left card: the idea, its style and size, whether to improve it with AI and with the person's taste, and
 * the improved prompt (shown and editable before the image is made).
 */
export default function Composer({
    options,
    taste,
    form,
    setForm,
    preview,
    setPreview,
    busy,
    waitLeft,
    onEnhance,
    onCreate,
}) {
    const styles = options?.styles ?? [];
    const aspects = options?.aspects ?? [];
    const models = options?.image?.models ?? [];
    const favourite = taste?.favourite_style;
    const working = Boolean(busy);
    const set = (patch) => setForm((f) => ({ ...f, ...patch }));

    function copy() {
        copyText(preview.prompt)
            .then(() => toast.success('Prompt copied.'))
            .catch(() => toast.error('Could not copy the prompt.'));
    }

    return (
        <section className="rounded-2xl border bg-card p-4 shadow-sm md:p-5" aria-label="Create an image">
            <SectionLabel aside={<span className="text-[11px] text-muted-foreground">{form.idea.length}/{MAX_IDEA}</span>}>
                Describe your image
            </SectionLabel>
            <Textarea
                value={form.idea}
                maxLength={MAX_IDEA}
                rows={4}
                disabled={working}
                onChange={(e) => {
                    set({ idea: e.target.value });
                    // A new idea: the improved prompt of the old one no longer fits
                    if (preview) setPreview(null);
                }}
                onKeyDown={(e) => {
                    if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) {
                        e.preventDefault();
                        onCreate();
                    }
                }}
                placeholder="e.g. A summer linen dress on a mannequin in a bright boutique window"
                className="min-h-24 resize-y bg-background text-[14px]"
            />
            {form.idea.trim() === '' && (
                <div className="mt-2 flex flex-wrap gap-1.5">
                    {IDEAS.map((idea) => (
                        <button
                            key={idea}
                            type="button"
                            onClick={() => set({ idea })}
                            className="rounded-full border border-violet-200 bg-violet-50 px-2.5 py-1 text-left text-[11px] text-violet-700 transition-colors hover:bg-violet-100 dark:border-violet-800 dark:bg-violet-950/40 dark:text-violet-200"
                        >
                            {idea}
                        </button>
                    ))}
                </div>
            )}

            <div className="mt-5">
                <SectionLabel>Style</SectionLabel>
                <div className="grid grid-cols-3 gap-1.5 sm:grid-cols-4 xl:grid-cols-3">
                    {styles.map((s) => (
                        <button
                            key={s.key}
                            type="button"
                            disabled={working}
                            aria-pressed={form.style === s.key}
                            onClick={() => {
                                set({ style: s.key });
                                if (preview) setPreview(null);
                            }}
                            className={cn(
                                'relative truncate rounded-xl border px-2 py-2 text-[12px] font-medium transition-colors disabled:opacity-60',
                                form.style === s.key
                                    ? 'border-violet-600 bg-violet-600 text-white shadow-sm'
                                    : 'bg-background text-foreground/80 hover:border-violet-300 hover:bg-violet-50 dark:hover:bg-violet-950/40',
                            )}
                            title={favourite === s.key ? `${s.label}: the style you like most` : s.label}
                        >
                            {s.label}
                            {favourite === s.key && (
                                <Heart className={cn('absolute top-1 right-1 size-2.5 fill-current', form.style === s.key ? 'text-white' : 'text-rose-500')} />
                            )}
                        </button>
                    ))}
                </div>
            </div>

            <div className="mt-5">
                <SectionLabel>Size</SectionLabel>
                <div className="flex flex-wrap gap-1.5">
                    {aspects.map((a) => (
                        <button
                            key={a.key}
                            type="button"
                            disabled={working}
                            aria-pressed={form.aspect === a.key}
                            onClick={() => set({ aspect: a.key })}
                            className={cn(
                                'flex items-center gap-2 rounded-xl border px-2.5 py-1.5 text-[12px] font-medium transition-colors disabled:opacity-60',
                                form.aspect === a.key
                                    ? 'border-violet-600 bg-violet-50 text-violet-700 dark:bg-violet-950/50 dark:text-violet-200'
                                    : 'bg-background text-foreground/80 hover:border-violet-300',
                            )}
                        >
                            <span
                                aria-hidden="true"
                                className={cn('block w-3.5 rounded-[3px] border-2', form.aspect === a.key ? 'border-violet-600' : 'border-slate-400')}
                                style={{ aspectRatio: ratio(a.key) }}
                            />
                            {a.label}
                            <span className="text-[10px] text-muted-foreground">{a.key}</span>
                        </button>
                    ))}
                </div>
            </div>

            {models.length > 1 && (
                <div className="mt-5">
                    <SectionLabel>Image model</SectionLabel>
                    <select
                        value={form.model}
                        disabled={working}
                        onChange={(e) => set({ model: e.target.value })}
                        className="h-9 w-full rounded-md border bg-background px-2 text-[13px]"
                    >
                        {models.map((m) => (
                            <option key={m.key} value={m.key}>
                                {m.label}
                            </option>
                        ))}
                    </select>
                </div>
            )}

            <div className="mt-5 space-y-3 rounded-xl bg-muted/50 p-3">
                <Toggle
                    checked={form.enhance}
                    disabled={working}
                    onChange={(enhance) => set({ enhance })}
                    label="Improve my prompt with AI"
                    hint="Adds the subject's details, setting, lighting and composition, so the picture comes out richer."
                />
                <Toggle
                    checked={form.useTaste}
                    disabled={working}
                    onChange={(useTaste) => {
                        set({ useTaste });
                        if (preview) setPreview(null);
                    }}
                    label="Use what I've learned about your taste"
                    hint="The qualities you keep liking are added; the ones you dislike are left out."
                />
            </div>

            <div className="mt-4 flex flex-wrap gap-2">
                {form.enhance && (
                    <Button type="button" variant="outline" onClick={() => onEnhance(0)} disabled={working || !form.idea.trim()} className="flex-1">
                        {busy === 'enhance' ? <Loader2 className="animate-spin" /> : <Wand2 />}
                        {preview ? 'Improve again' : 'Improve prompt'}
                    </Button>
                )}
                <Button
                    type="button"
                    onClick={onCreate}
                    disabled={working || !form.idea.trim()}
                    className="flex-1 bg-violet-600 text-white hover:bg-violet-700"
                >
                    {busy === 'create' ? <Loader2 className="animate-spin" /> : <Sparkles />}
                    Create image
                </Button>
            </div>
            {waitLeft > 0 && !busy && (
                <p className="mt-2 text-[11px] text-muted-foreground">
                    Free tier: the next image can start in {waitLeft} s. If you click now, it waits and then starts by itself.
                </p>
            )}

            {preview && (
                <div className="mt-5 rounded-xl border border-violet-200 bg-violet-50/60 p-3 dark:border-violet-900 dark:bg-violet-950/30">
                    <div className="mb-2 flex items-center justify-between gap-2">
                        <span className="flex items-center gap-1.5 text-[12px] font-semibold text-violet-800 dark:text-violet-200">
                            <Wand2 className="size-3.5" /> Prompt for the image
                        </span>
                        <span className="text-[10px] text-muted-foreground">{enhancerLabel(preview.enhancer)}</span>
                    </div>
                    <Textarea
                        value={preview.prompt}
                        disabled={working}
                        maxLength={1200}
                        onChange={(e) => setPreview((p) => ({ ...p, prompt: e.target.value, edited: true }))}
                        className="min-h-28 resize-y bg-background text-[13px] leading-relaxed"
                        aria-label="Prompt for the image (you can edit it)"
                    />
                    {(preview.taste_applied?.length > 0 || preview.avoided?.length > 0) && (
                        <div className="mt-2 flex flex-wrap items-center gap-1">
                            {preview.taste_applied?.map((q) => (
                                <span key={q} className="inline-flex items-center gap-1 rounded-full bg-violet-600/10 px-2 py-0.5 text-[10px] font-medium text-violet-700 dark:text-violet-200">
                                    <Check className="size-2.5" /> {q}
                                </span>
                            ))}
                            {preview.avoided?.map((q) => (
                                <span key={q} className="inline-flex items-center gap-1 rounded-full bg-rose-500/10 px-2 py-0.5 text-[10px] font-medium text-rose-700 line-through dark:text-rose-300">
                                    {q}
                                </span>
                            ))}
                            <span className="text-[10px] text-muted-foreground">from your taste</span>
                        </div>
                    )}
                    <p className="mt-2 text-[11px] text-muted-foreground">Edit it freely: the image is made from exactly this text.</p>
                    <div className="mt-2 flex flex-wrap gap-1.5">
                        {form.enhance && (
                            <Button type="button" variant="ghost" size="xs" onClick={() => onEnhance(1)} disabled={working}>
                                <RefreshCw /> Another wording
                            </Button>
                        )}
                        <Button type="button" variant="ghost" size="xs" onClick={copy}>
                            <Copy /> Copy
                        </Button>
                        <Button type="button" variant="ghost" size="xs" onClick={() => setPreview(null)} disabled={working}>
                            <X /> Clear
                        </Button>
                    </div>
                </div>
            )}
        </section>
    );
}
