import { Users } from 'lucide-react';

import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { cn } from '@/lib/utils';

const TONES = [
    'bg-violet-100 text-violet-700',
    'bg-sky-100 text-sky-700',
    'bg-emerald-100 text-emerald-700',
    'bg-amber-100 text-amber-700',
    'bg-rose-100 text-rose-700',
    'bg-indigo-100 text-indigo-700',
    'bg-teal-100 text-teal-700',
];

export const initialsOf = (name = '') =>
    name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((w) => w[0]?.toUpperCase())
        .join('') || '?';

const SIZES = {
    sm: 'size-8 text-[11px]',
    md: 'size-10 text-xs',
    lg: 'size-16 text-lg',
};

/** A person's initials (a group: the people icon), with a green dot while they're online */
export default function ChatAvatar({ name, id = 0, group = false, online = false, size = 'md', className }) {
    return (
        <span className={cn('relative inline-flex shrink-0', className)}>
            <Avatar className={SIZES[size]}>
                <AvatarFallback className={cn('font-semibold', group ? 'bg-violet-600 text-white' : TONES[Math.abs(Number(id)) % TONES.length])}>
                    {group ? <Users className={size === 'lg' ? 'size-7' : 'size-4'} /> : initialsOf(name)}
                </AvatarFallback>
            </Avatar>
            {!group && online && (
                <span
                    title="Online"
                    className={cn(
                        'absolute right-0 bottom-0 rounded-full bg-emerald-500 ring-2 ring-background',
                        size === 'lg' ? 'size-4' : 'size-2.5',
                    )}
                />
            )}
        </span>
    );
}
