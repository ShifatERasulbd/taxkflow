import { Check, X } from 'lucide-react';

import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/components/ui/command';
import { cn } from '@/lib/utils';
import ChatAvatar from './ChatAvatar';

/**
 * Search and tick people (shadcn Command). `people`: [{ id, name, email, department, online }];
 * `selected`: ids; `onToggle(person)`.
 */
export default function PeoplePicker({ people, selected, onToggle, loading = false, emptyText = 'Nobody found.', listClassName }) {
    const chosen = people.filter((p) => selected.includes(p.id));

    return (
        <div className="space-y-3">
            {chosen.length > 0 && (
                <div className="flex flex-wrap gap-1.5">
                    {chosen.map((p) => (
                        <span key={p.id} className="inline-flex items-center gap-1 rounded-full bg-violet-100 py-0.5 pr-1 pl-2.5 text-xs font-medium text-violet-800">
                            {p.name}
                            <button
                                type="button"
                                onClick={() => onToggle(p)}
                                aria-label={`Remove ${p.name}`}
                                className="rounded-full p-0.5 hover:bg-violet-200"
                            >
                                <X className="size-3" />
                            </button>
                        </span>
                    ))}
                </div>
            )}

            <Command className="rounded-xl border">
                <CommandInput placeholder="Search people by name or email..." />
                <CommandList className={cn('max-h-64', listClassName)}>
                    {loading ? (
                        <p className="py-6 text-center text-sm text-muted-foreground">Loading people...</p>
                    ) : (
                        <>
                            <CommandEmpty>{emptyText}</CommandEmpty>
                            <CommandGroup>
                                {people.map((p) => {
                                    const isSelected = selected.includes(p.id);
                                    return (
                                        <CommandItem
                                            key={p.id}
                                            value={`${p.name} ${p.email} ${p.id}`}
                                            onSelect={() => onToggle(p)}
                                            className="gap-3 rounded-lg py-2"
                                        >
                                            <ChatAvatar name={p.name} id={p.id} online={p.online} size="sm" />
                                            <span className="min-w-0 flex-1">
                                                <span className="block truncate font-medium">{p.name}</span>
                                                <span className="block truncate text-xs text-muted-foreground">
                                                    {[p.department, p.email].filter(Boolean).join(' · ')}
                                                </span>
                                            </span>
                                            <span
                                                className={cn(
                                                    'flex size-5 items-center justify-center rounded-full border',
                                                    isSelected ? 'border-violet-600 bg-violet-600 text-white' : 'border-muted-foreground/30',
                                                )}
                                            >
                                                {isSelected && <Check className="size-3 text-white" />}
                                            </span>
                                        </CommandItem>
                                    );
                                })}
                            </CommandGroup>
                        </>
                    )}
                </CommandList>
            </Command>
        </div>
    );
}
