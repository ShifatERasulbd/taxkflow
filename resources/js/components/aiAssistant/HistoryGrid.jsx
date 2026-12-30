import { Images, ThumbsDown, ThumbsUp, Wand2 } from 'lucide-react';

import { cn } from '@/lib/utils';

/** The person's latest images; picking one shows it in the large view */
export default function HistoryGrid({ images, selectedId, onSelect }) {
    if (!images?.length) return null;

    return (
        <section className="rounded-2xl border bg-card p-4 shadow-sm md:p-5" aria-label="Your images">
            <div className="mb-3 flex items-center gap-2">
                <Images className="size-4 text-violet-600" />
                <h2 className="text-[14px] font-semibold">Your images</h2>
                <span className="text-[11px] text-muted-foreground">({images.length})</span>
            </div>
            <ul className="grid grid-cols-3 gap-2 sm:grid-cols-4 md:grid-cols-6 2xl:grid-cols-8">
                {images.map((image) => (
                    <li key={image.id}>
                        <button
                            type="button"
                            onClick={() => onSelect(image.id)}
                            aria-pressed={image.id === selectedId}
                            title={image.instruction ? `${image.idea} · refined: ${image.instruction}` : image.idea}
                            className={cn(
                                'relative block aspect-square w-full overflow-hidden rounded-xl border bg-muted transition',
                                image.id === selectedId ? 'ring-2 ring-violet-600 ring-offset-2 ring-offset-card' : 'hover:opacity-90',
                            )}
                        >
                            <img src={image.url} alt={image.idea} loading="lazy" className="size-full object-cover" />
                            {image.rating === 1 && (
                                <span className="absolute right-1 bottom-1 flex size-5 items-center justify-center rounded-full bg-emerald-600 text-white shadow">
                                    <ThumbsUp className="size-3" />
                                </span>
                            )}
                            {image.rating === -1 && (
                                <span className="absolute right-1 bottom-1 flex size-5 items-center justify-center rounded-full bg-rose-600 text-white shadow">
                                    <ThumbsDown className="size-3" />
                                </span>
                            )}
                            {image.refined_from_id && (
                                <span className="absolute top-1 left-1 flex size-5 items-center justify-center rounded-full bg-violet-600 text-white shadow" title="Refined">
                                    <Wand2 className="size-3" />
                                </span>
                            )}
                        </button>
                    </li>
                ))}
            </ul>
        </section>
    );
}
