// Recurring Tasks → the list. Rows come from /api/recurring-tasks; Pause / Resume / Delete show only
// for those allowed to use them (can_update / can_delete from the server).
import { useEffect, useMemo, useState } from 'react';
import { CalendarDays, ChevronLeft, ChevronRight, Filter, MoreHorizontal, RefreshCw, Search } from 'lucide-react';

import { fmtDate } from '@/components/task/projects/constants';
import { FREQUENCY_STYLES, STATUS_LABELS, STATUS_STYLES, STATUSES, TONE_STYLES, frequencyLabel, repeatDetail } from './data';

const PAGE_SIZE = 5;

/** "Avant Warehouse · Operations", with the project first when there is one */
const whoLine = (t) => [t.project?.name, t.assignee?.name ?? 'No one', t.department?.name].filter(Boolean).join(' · ');

export default function RecurringTable({ tasks = [], loading = false, busyId = null, onToggleStatus, onDelete, emptyText }) {
    const [search, setSearch] = useState('');
    const [status, setStatus] = useState('All');
    const [filterOpen, setFilterOpen] = useState(false);
    const [menuId, setMenuId] = useState(null);
    const [selected, setSelected] = useState([]);
    const [page, setPage] = useState(1);

    // Close the row menu / filter on a click anywhere else
    useEffect(() => {
        if (menuId === null && !filterOpen) return undefined;
        const close = (e) => {
            if (e.target.closest?.('[data-popup]')) return;
            setMenuId(null);
            setFilterOpen(false);
        };
        document.addEventListener('mousedown', close);
        return () => document.removeEventListener('mousedown', close);
    }, [menuId, filterOpen]);

    const filtered = useMemo(() => {
        const q = search.trim().toLowerCase();
        return tasks.filter(
            (t) =>
                (status === 'All' || STATUS_LABELS[t.status] === status) &&
                (!q || [t.name, t.description, t.assignee?.name, t.department?.name, t.project?.name].some((v) => v?.toLowerCase().includes(q))),
        );
    }, [tasks, search, status]);

    const pages = Math.max(1, Math.ceil(filtered.length / PAGE_SIZE));
    const current = Math.min(page, pages);
    const rows = filtered.slice((current - 1) * PAGE_SIZE, current * PAGE_SIZE);
    const from = filtered.length === 0 ? 0 : (current - 1) * PAGE_SIZE + 1;
    const to = Math.min(current * PAGE_SIZE, filtered.length);

    const allChecked = rows.length > 0 && rows.every((r) => selected.includes(r.id));
    const toggleAll = () =>
        setSelected((prev) =>
            allChecked ? prev.filter((id) => !rows.some((r) => r.id === id)) : [...new Set([...prev, ...rows.map((r) => r.id)])],
        );
    const toggleOne = (id) => setSelected((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));

    return (
        <div className="rounded-2xl border bg-card p-5 shadow-sm">
            <div className="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <h2 className="text-base font-semibold">Recurring Tasks</h2>
                <div className="flex items-center gap-2">
                    <div className="relative">
                        <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                        <input
                            value={search}
                            onChange={(e) => { setSearch(e.target.value); setPage(1); }}
                            placeholder="Search recurring tasks..."
                            aria-label="Search recurring tasks"
                            className="h-9 w-56 rounded-lg border bg-background pl-9 pr-3 text-sm outline-none focus:ring-2 focus:ring-ring"
                        />
                    </div>
                    <div className="relative" data-popup>
                        <button
                            type="button"
                            onClick={() => setFilterOpen((o) => !o)}
                            className="inline-flex h-9 items-center gap-2 rounded-lg border px-3 text-sm hover:bg-muted"
                        >
                            <Filter className="h-4 w-4" />
                            {status === 'All' ? 'Filter' : status}
                        </button>
                        {filterOpen && (
                            <div className="absolute right-0 z-20 mt-1 w-36 rounded-lg border bg-popover p-1 shadow-md">
                                {STATUSES.map((s) => (
                                    <button
                                        key={s}
                                        type="button"
                                        onClick={() => { setStatus(s); setPage(1); setFilterOpen(false); }}
                                        className={`block w-full rounded-md px-3 py-1.5 text-left text-sm hover:bg-muted ${status === s ? 'font-semibold text-primary' : ''}`}
                                    >
                                        {s}
                                    </button>
                                ))}
                            </div>
                        )}
                    </div>
                </div>
            </div>

            <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                    <thead className="bg-muted/40 text-xs text-muted-foreground">
                        <tr>
                            <th className="w-10 rounded-l-lg px-3 py-3">
                                <input type="checkbox" checked={allChecked} onChange={toggleAll} aria-label="Select all on this page" />
                            </th>
                            <th className="px-3 py-3 font-medium">Task</th>
                            <th className="px-3 py-3 font-medium">Frequency</th>
                            <th className="px-3 py-3 font-medium">Next Due</th>
                            <th className="px-3 py-3 font-medium">Status</th>
                            <th className="rounded-r-lg px-3 py-3 text-right font-medium">Actions</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {loading ? (
                            <tr>
                                <td colSpan={6} className="px-4 py-10 text-center text-muted-foreground">
                                    Loading recurring tasks...
                                </td>
                            </tr>
                        ) : rows.length === 0 ? (
                            <tr>
                                <td colSpan={6} className="px-4 py-10 text-center text-muted-foreground">
                                    {tasks.length === 0 && emptyText ? emptyText : 'No recurring tasks found.'}
                                </td>
                            </tr>
                        ) : (
                            rows.map((t) => {
                                const label = STATUS_LABELS[t.status] ?? t.status;
                                const st = STATUS_STYLES[label] ?? STATUS_STYLES.Completed;
                                const detail = repeatDetail(t);
                                const canToggle = t.can_update && t.status !== 'completed';
                                const hasMenu = canToggle || t.can_delete;
                                const busy = busyId === t.id;
                                return (
                                    <tr key={t.id} className={`hover:bg-muted/30 ${busy ? 'opacity-60' : ''}`}>
                                        <td className="px-3 py-3">
                                            <input type="checkbox" checked={selected.includes(t.id)} onChange={() => toggleOne(t.id)} aria-label={`Select ${t.name}`} />
                                        </td>
                                        <td className="px-3 py-3">
                                            <div className="flex items-center gap-3">
                                                <div className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-xl ${TONE_STYLES[t.department?.tone] ?? TONE_STYLES.violet}`}>
                                                    <RefreshCw className="h-4 w-4" />
                                                </div>
                                                <div className="min-w-0">
                                                    <div className="font-semibold">{t.name}</div>
                                                    <div className="text-xs text-muted-foreground">{whoLine(t)}</div>
                                                </div>
                                            </div>
                                        </td>
                                        <td className="px-3 py-3">
                                            <span className={`inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1 text-xs font-medium ${FREQUENCY_STYLES[t.frequency] ?? FREQUENCY_STYLES.weekly}`}>
                                                <CalendarDays className="h-3 w-3" />
                                                {frequencyLabel(t.frequency)}
                                            </span>
                                            {detail && <div className="mt-1 text-xs text-muted-foreground">{detail}</div>}
                                        </td>
                                        <td className="whitespace-nowrap px-3 py-3">
                                            {t.next_due ? (
                                                <>
                                                    <div className="font-medium">{fmtDate(t.next_due)}</div>
                                                    {t.next_start !== t.next_due && (
                                                        <div className="text-xs text-muted-foreground">Added {fmtDate(t.next_start)}</div>
                                                    )}
                                                </>
                                            ) : (
                                                <>
                                                    <div className="font-medium text-muted-foreground">—</div>
                                                    <div className="text-xs text-muted-foreground">
                                                        {t.status === 'completed' ? `Ended ${fmtDate(t.ends_on)}` : 'Paused'}
                                                    </div>
                                                </>
                                            )}
                                        </td>
                                        <td className="px-3 py-3">
                                            <span className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium ${st.pill}`}>
                                                <span className={`h-2 w-2 rounded-full ${st.dot}`} />
                                                {label}
                                            </span>
                                            <div className="mt-1 text-xs text-muted-foreground">
                                                {t.copies} {t.copies === 1 ? 'copy' : 'copies'}
                                            </div>
                                        </td>
                                        <td className="relative px-3 py-3 text-right" data-popup>
                                            {hasMenu && (
                                                <button
                                                    type="button"
                                                    disabled={busy}
                                                    aria-label={`Actions for ${t.name}`}
                                                    onClick={() => setMenuId(menuId === t.id ? null : t.id)}
                                                    className="rounded-md p-1.5 hover:bg-muted disabled:opacity-40"
                                                >
                                                    <MoreHorizontal className="h-4 w-4" />
                                                </button>
                                            )}
                                            {menuId === t.id && (
                                                <div className="absolute right-3 top-10 z-20 w-36 rounded-lg border bg-popover p-1 text-left shadow-md">
                                                    {canToggle && (
                                                        <button
                                                            type="button"
                                                            onClick={() => { onToggleStatus(t); setMenuId(null); }}
                                                            className="block w-full rounded-md px-3 py-1.5 text-left text-sm hover:bg-muted"
                                                        >
                                                            {t.status === 'active' ? 'Pause' : 'Resume'}
                                                        </button>
                                                    )}
                                                    {t.can_delete && (
                                                        <button
                                                            type="button"
                                                            onClick={() => { onDelete(t); setMenuId(null); }}
                                                            className="block w-full rounded-md px-3 py-1.5 text-left text-sm text-destructive hover:bg-destructive/10"
                                                        >
                                                            Delete
                                                        </button>
                                                    )}
                                                </div>
                                            )}
                                        </td>
                                    </tr>
                                );
                            })
                        )}
                    </tbody>
                </table>
            </div>

            <div className="mt-4 flex items-center justify-between text-xs text-muted-foreground">
                <span>Showing {from}-{to} of {filtered.length} recurring tasks</span>
                <div className="flex items-center gap-1">
                    <button
                        type="button"
                        disabled={current === 1}
                        onClick={() => setPage(current - 1)}
                        aria-label="Previous page"
                        className="flex h-7 w-7 items-center justify-center rounded-md border hover:bg-muted disabled:opacity-40"
                    >
                        <ChevronLeft className="h-4 w-4" />
                    </button>
                    {Array.from({ length: pages }, (_, i) => i + 1).map((n) => (
                        <button
                            key={n}
                            type="button"
                            onClick={() => setPage(n)}
                            className={`flex h-7 w-7 items-center justify-center rounded-md border text-xs ${n === current ? 'border-violet-400 bg-violet-400 text-white' : 'hover:bg-muted'}`}
                        >
                            {n}
                        </button>
                    ))}
                    <button
                        type="button"
                        disabled={current === pages}
                        onClick={() => setPage(current + 1)}
                        aria-label="Next page"
                        className="flex h-7 w-7 items-center justify-center rounded-md border hover:bg-muted disabled:opacity-40"
                    >
                        <ChevronRight className="h-4 w-4" />
                    </button>
                </div>
            </div>
        </div>
    );
}
