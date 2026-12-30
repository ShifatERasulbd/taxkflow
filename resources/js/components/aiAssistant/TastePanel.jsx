import { Brain, Check, RotateCcw, X } from 'lucide-react';

import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

const GROUPS = { style: 'Style', lighting: 'Lighting', colour: 'Colour', mood: 'Mood', medium: 'Medium', view: 'View', finish: 'Finish' };

function Chip({ item, tone, applyAt, onForget }) {
    const strength = Math.min(1, Math.abs(item.score) / (applyAt * 2));
    return (
        <span
            className={cn(
                'group inline-flex items-center gap-1.5 rounded-full border py-1 pr-1 pl-2.5 text-[11px] font-medium',
                tone === 'like'
                    ? item.active
                        ? 'border-violet-600 bg-violet-600 text-white'
                        : 'border-violet-200 bg-violet-50 text-violet-700 dark:border-violet-800 dark:bg-violet-950/40 dark:text-violet-200'
                    : item.active
                      ? 'border-rose-600 bg-rose-600 text-white'
                      : 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-200',
            )}
            title={`${GROUPS[item.group] ?? 'Quality'} · score ${item.score > 0 ? '+' : ''}${item.score}${item.active ? (tone === 'like' ? ' · added to new prompts' : ' · left out of new prompts') : ' · still learning'}`}
        >
            {item.active && <Check className="size-3" />}
            {item.label}
            <span className={cn('h-1 w-6 overflow-hidden rounded-full', item.active ? 'bg-white/30' : 'bg-current/15')}>
                <span className={cn('block h-full rounded-full', item.active ? 'bg-white' : 'bg-current/60')} style={{ width: `${Math.max(15, strength * 100)}%` }} />
            </span>
            <button
                type="button"
                onClick={() => onForget(item)}
                aria-label={`Forget ${item.label}`}
                className={cn('flex size-4 items-center justify-center rounded-full opacity-70 hover:opacity-100', item.active ? 'hover:bg-white/20' : 'hover:bg-black/10')}
            >
                <X className="size-3" />
            </button>
        </span>
    );
}

/**
 * "What I've learned": the styles and qualities the person's ratings, downloads and refine requests point to.
 * Solid ones shape new prompts (added, or left out); light ones are still being learned. Each can be forgotten.
 */
export default function TastePanel({ taste, onForget, onReset }) {
    const likes = taste?.likes ?? [];
    const dislikes = taste?.dislikes ?? [];
    const applyAt = taste?.apply_at ?? 3;
    const empty = likes.length === 0 && dislikes.length === 0;

    return (
        <section className="rounded-2xl border bg-card p-4 shadow-sm md:p-5" aria-label="What I've learned about your taste">
            <div className="flex items-start justify-between gap-2">
                <div className="flex items-center gap-2">
                    <span className="flex size-8 items-center justify-center rounded-xl bg-violet-100 text-violet-600 dark:bg-violet-950 dark:text-violet-300">
                        <Brain className="size-4" />
                    </span>
                    <div>
                        <h2 className="text-[14px] font-semibold leading-tight">What I've learned</h2>
                        <p className="text-[11px] text-muted-foreground">
                            {taste?.rated ? `From ${taste.rated} rated image${taste.rated === 1 ? '' : 's'}` : 'Learning phase'}
                        </p>
                    </div>
                </div>
                {!empty && (
                    <Button type="button" variant="ghost" size="xs" onClick={onReset} className="text-muted-foreground">
                        <RotateCcw /> Start over
                    </Button>
                )}
            </div>

            {empty ? (
                <p className="mt-3 rounded-xl bg-muted/50 p-3 text-[12px] leading-relaxed text-muted-foreground">
                    Like 👍 or dislike 👎 your images, download the ones you use, and tell me what to change. I'll notice which styles, lighting, colours and moods you prefer, and
                    add them to your next prompts.
                </p>
            ) : (
                <div className="mt-3 space-y-3">
                    {likes.length > 0 && (
                        <div>
                            <p className="mb-1.5 text-[11px] font-semibold text-muted-foreground">You like</p>
                            <div className="flex flex-wrap gap-1.5">
                                {likes.map((item) => (
                                    <Chip key={item.id} item={item} tone="like" applyAt={applyAt} onForget={onForget} />
                                ))}
                            </div>
                        </div>
                    )}
                    {dislikes.length > 0 && (
                        <div>
                            <p className="mb-1.5 text-[11px] font-semibold text-muted-foreground">You'd rather not have</p>
                            <div className="flex flex-wrap gap-1.5">
                                {dislikes.map((item) => (
                                    <Chip key={item.id} item={item} tone="dislike" applyAt={applyAt} onForget={onForget} />
                                ))}
                            </div>
                        </div>
                    )}
                    <p className="text-[11px] leading-snug text-muted-foreground">
                        <span className="font-medium text-foreground">Solid</span> ones shape your new prompts; light ones are still being learned (two likes, or a like and a
                        download, make one solid). Tap × to forget one.
                    </p>
                </div>
            )}
        </section>
    );
}
