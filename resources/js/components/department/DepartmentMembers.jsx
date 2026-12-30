// resources/js/components/department/DepartmentMembers.jsx
// "Members" section of the Add / Edit Department pages: tick the users that belong to the department.
import { useMemo, useState } from 'react';
import { Search, X } from 'lucide-react';

import { Checkbox } from '@/components/ui/checkbox';

const inputCls = 'h-9 w-full rounded-md border bg-background px-3 text-sm outline-none focus:ring-2 focus:ring-ring';

function initials(name = '') {
    return (
        name
            .split(/\s+/)
            .filter(Boolean)
            .slice(0, 2)
            .map((w) => w[0].toUpperCase())
            .join('') || '?'
    );
}

/**
 * @param users        [{ id, name, email, department_id, department }]
 * @param value        selected user ids
 * @param onChange     (ids) => void
 * @param departmentId the department being edited (null while adding)
 */
export default function DepartmentMembers({ users = [], value = [], onChange, departmentId = null, isLoading = false, loadError = '', error }) {
    const [search, setSearch] = useState('');
    const selected = useMemo(() => new Set(value), [value]);
    const byId = useMemo(() => new Map(users.map((u) => [u.id, u])), [users]);

    const filtered = useMemo(() => {
        const q = search.trim().toLowerCase();
        if (!q) return users;
        return users.filter((u) => u.name.toLowerCase().includes(q) || (u.email || '').toLowerCase().includes(q));
    }, [users, search]);

    const toggle = (id) => onChange(selected.has(id) ? value.filter((v) => v !== id) : [...value, id]);
    const allShownSelected = filtered.length > 0 && filtered.every((u) => selected.has(u.id));
    const toggleShown = () => {
        const ids = filtered.map((u) => u.id);
        onChange(allShownSelected ? value.filter((v) => !ids.includes(v)) : [...new Set([...value, ...ids])]);
    };

    // Picked users that currently sit in a different department will be moved on save
    const moving = value.map((id) => byId.get(id)).filter((u) => u && u.department_id && u.department_id !== departmentId);

    return (
        <section className="rounded-xl border bg-card p-5">
            <div className="mb-4 flex items-center justify-between gap-3">
                <div>
                    <h2 className="text-sm font-semibold">Members</h2>
                    <p className="text-xs text-muted-foreground">Select the users who work in this department.</p>
                </div>
                <span className="shrink-0 rounded-lg bg-violet-50 px-2.5 py-1 text-xs font-semibold text-violet-600">{value.length} selected</span>
            </div>

            {value.length > 0 && (
                <div className="mb-3 flex flex-wrap gap-1.5">
                    {value.map((id) => {
                        const u = byId.get(id);
                        if (!u) return null;
                        return (
                            <span key={id} className="inline-flex items-center gap-1 rounded-full bg-muted/60 py-0.5 pl-2.5 pr-1 text-xs font-medium">
                                {u.name}
                                <button
                                    type="button"
                                    onClick={() => toggle(id)}
                                    className="rounded-full p-0.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                                    aria-label={`Remove ${u.name}`}
                                >
                                    <X className="h-3 w-3" />
                                </button>
                            </span>
                        );
                    })}
                </div>
            )}

            <div className="mb-2 flex items-center gap-2">
                <div className="relative flex-1">
                    <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                    <input value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Search users by name or email..." className={`${inputCls} pl-9`} />
                </div>
                {filtered.length > 0 && (
                    <button type="button" onClick={toggleShown} className="h-9 shrink-0 rounded-md border px-3 text-xs font-medium hover:bg-muted">
                        {allShownSelected ? 'Clear shown' : 'Select shown'}
                    </button>
                )}
            </div>

            <div className="max-h-80 overflow-y-auto rounded-lg border">
                {isLoading ? (
                    <p className="py-8 text-center text-sm text-muted-foreground">Loading users...</p>
                ) : loadError ? (
                    <p className="py-8 text-center text-sm text-destructive">{loadError}</p>
                ) : filtered.length === 0 ? (
                    <p className="py-8 text-center text-sm text-muted-foreground">{users.length ? 'No users match your search.' : 'No users found.'}</p>
                ) : (
                    filtered.map((u) => {
                        const checked = selected.has(u.id);
                        const elsewhere = u.department_id && u.department_id !== departmentId;
                        return (
                            <label
                                key={u.id}
                                className={`flex cursor-pointer items-center gap-3 border-b px-3 py-2.5 last:border-b-0 ${checked ? 'bg-violet-50/60' : 'hover:bg-muted/40'}`}
                            >
                                <Checkbox checked={checked} onCheckedChange={() => toggle(u.id)} />
                                <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-violet-100 text-xs font-semibold text-violet-600">
                                    {initials(u.name)}
                                </span>
                                <span className="min-w-0 flex-1">
                                    <span className="block truncate text-sm font-medium">{u.name}</span>
                                    <span className="block truncate text-xs text-muted-foreground">{u.email}</span>
                                </span>
                                {elsewhere && (
                                    <span className="max-w-[40%] shrink-0 truncate rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-medium text-amber-700">
                                        {u.department}
                                    </span>
                                )}
                            </label>
                        );
                    })
                )}
            </div>

            {moving.length > 0 && (
                <p className="mt-2 text-xs text-amber-700">
                    {moving.length === 1 ? `${moving[0].name} will be moved` : `${moving.length} users will be moved`} here from their current department when you save.
                </p>
            )}
            {error && <p className="mt-2 text-xs text-destructive">{error}</p>}
        </section>
    );
}
