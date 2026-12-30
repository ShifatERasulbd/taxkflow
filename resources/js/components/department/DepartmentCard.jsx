// resources/js/pages/user-access/components/departments/DepartmentCard.jsx
import { useState } from 'react';
import { ArrowRight, BarChart3, Laptop, Megaphone, MoreHorizontal, Settings, Tag, Users } from 'lucide-react';

const ICONS = { laptop: Laptop, settings: Settings, tag: Tag, megaphone: Megaphone, chart: BarChart3, users: Users };

const TONE_STYLES = {
    violet: 'bg-violet-100 text-violet-600',
    blue: 'bg-blue-100 text-blue-600',
    orange: 'bg-orange-100 text-orange-500',
    pink: 'bg-pink-100 text-pink-600',
    teal: 'bg-teal-100 text-teal-600',
};

const STATUS_STYLES = {
    Active: { pill: 'bg-emerald-50 text-emerald-600', dot: 'bg-emerald-500' },
    Inactive: { pill: 'bg-slate-100 text-slate-600', dot: 'bg-slate-400' },
};

export default function DepartmentCard({ department: d, onView, onEdit, onToggleStatus, onDelete }) {
    const [open, setOpen] = useState(false);
    const Icon = ICONS[d.icon] || Users;
    const st = STATUS_STYLES[d.status] || STATUS_STYLES.Inactive;

    return (
        <div className="relative rounded-2xl border bg-card p-4 shadow-sm">
            <button
                type="button"
                onClick={() => setOpen((o) => !o)}
                className="absolute right-3 top-3 rounded-lg border p-1.5 hover:bg-muted"
            >
                <MoreHorizontal className="h-4 w-4" />
            </button>
            {open && (
                <div className="absolute right-3 top-11 z-20 w-40 rounded-lg border bg-popover p-1 shadow-md">
                    <button type="button" onClick={() => { onEdit(d); setOpen(false); }} className="block w-full rounded-md px-3 py-1.5 text-left text-sm hover:bg-muted">
                        Edit
                    </button>
                    <button type="button" onClick={() => { onToggleStatus(d.id); setOpen(false); }} className="block w-full rounded-md px-3 py-1.5 text-left text-sm hover:bg-muted">
                        {d.status === 'Active' ? 'Mark inactive' : 'Mark active'}
                    </button>
                    <button type="button" onClick={() => { onDelete(d); setOpen(false); }} className="block w-full rounded-md px-3 py-1.5 text-left text-sm text-destructive hover:bg-destructive/10">
                        Delete
                    </button>
                </div>
            )}

            <div className="flex items-center gap-4 pr-10">
                <div className={`flex h-16 w-16 shrink-0 items-center justify-center rounded-full ${TONE_STYLES[d.tone] || TONE_STYLES.violet}`}>
                    <Icon className="h-7 w-7" />
                </div>
                <div className="min-w-0">
                    <h3 className="truncate text-base font-semibold">{d.name}</h3>
                    <p className="truncate text-sm text-muted-foreground">{d.description}</p>
                </div>
            </div>

            <div className="mt-4 flex items-center justify-between gap-2">
                <div className="flex items-center gap-2">
                    <span className="inline-flex items-center gap-1.5 rounded-lg bg-muted/60 px-2.5 py-1 text-xs font-medium">
                        <Users className="h-3.5 w-3.5 text-muted-foreground" />
                        {d.employees} Employees
                    </span>
                    <span className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium ${st.pill}`}>
                        <span className={`h-2 w-2 rounded-full ${st.dot}`} />
                        {d.status}
                    </span>
                </div>
                <button
                    type="button"
                    onClick={() => onView(d)}
                    className="inline-flex items-center gap-1.5 rounded-lg bg-violet-50 px-3 py-1.5 text-xs font-semibold text-violet-600 hover:bg-violet-100"
                >
                    View Details <ArrowRight className="h-3.5 w-3.5" />
                </button>
            </div>
        </div>
    );
}