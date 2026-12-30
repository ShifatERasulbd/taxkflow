import { Cloud, Cpu, Loader2 } from 'lucide-react';

import { cn } from '@/lib/utils';

/** An on/off switch with its label and a line under it */
export function Toggle({ checked, onChange, label, hint, disabled }) {
    return (
        <label className={cn('flex cursor-pointer items-start gap-3', disabled && 'cursor-not-allowed opacity-60')}>
            <button
                type="button"
                role="switch"
                aria-checked={checked}
                disabled={disabled}
                onClick={() => onChange(!checked)}
                className={cn(
                    'relative mt-0.5 inline-flex h-5 w-9 shrink-0 items-center rounded-full transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-violet-400',
                    checked ? 'bg-violet-600' : 'bg-slate-300 dark:bg-slate-600',
                )}
            >
                <span
                    className={cn(
                        'inline-block size-4 rounded-full bg-white shadow transition-transform',
                        checked ? 'translate-x-[18px]' : 'translate-x-0.5',
                    )}
                />
            </button>
            <span className="min-w-0">
                <span className="block text-[13px] font-medium text-foreground">{label}</span>
                {hint && <span className="block text-[11px] leading-snug text-muted-foreground">{hint}</span>}
            </span>
        </label>
    );
}

/** Who improves the prompt: the local model (on this PC) or, while it's off, the app's basic rules */
export function EnhancerBadge({ status, className }) {
    if (!status) {
        return (
            <span className={cn('inline-flex items-center gap-1 rounded-full bg-muted px-2.5 py-1 text-[11px] font-medium text-muted-foreground', className)}>
                <Loader2 className="size-3 animate-spin" /> Starting prompt AI…
            </span>
        );
    }
    return status.engine === 'ai' ? (
        <span
            className={cn('inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2.5 py-1 text-[11px] font-medium text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200', className)}
            title={`${status.model} runs on this server, so your idea is improved without leaving it.`}
        >
            <Cpu className="size-3" /> Prompt AI · {status.model} · on this PC
        </span>
    ) : (
        <span
            className={cn('inline-flex items-center gap-1 rounded-full bg-amber-100 px-2.5 py-1 text-[11px] font-medium text-amber-800 dark:bg-amber-900/50 dark:text-amber-200', className)}
            title="The local AI model isn't running, so prompts are improved by the app's basic rules (style words and your taste)."
        >
            <Cpu className="size-3" /> Prompt AI off · basic rules
        </span>
    );
}

/** Who draws the image */
export function ImageEngineBadge({ image, className }) {
    if (!image) return null;
    return (
        <span
            className={cn('inline-flex items-center gap-1 rounded-full bg-sky-100 px-2.5 py-1 text-[11px] font-medium text-sky-800 dark:bg-sky-900/50 dark:text-sky-200', className)}
            title="The final prompt is sent to Pollinations.ai, an outside image service, which draws the image. Nothing else about you is sent."
        >
            <Cloud className="size-3" /> Images · Pollinations{image.keyed ? '' : ' free tier'}
        </span>
    );
}

/** "ai" → "Llama 3.2 3B"-style wording for who wrote a prompt */
export function enhancerLabel(enhancer) {
    if (enhancer === 'ai') return 'Improved by the local AI';
    if (enhancer === 'rules') return 'Improved by basic rules';
    return 'Your own words';
}

/** A size key ("4:5") as a CSS aspect-ratio ("4 / 5") */
export function ratio(aspect) {
    const [w, h] = String(aspect || '1:1').split(':');
    return `${w} / ${h}`;
}
