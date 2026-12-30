// Recurring Tasks → the four counts over the list the API returned
import { CalendarDays, Check, Pause, Play } from 'lucide-react';

import { fmtDate } from '@/components/task/projects/constants';

export default function StatCards({ tasks = [], loading = false }) {
    const count = (s) => tasks.filter((t) => t.status === s).length;
    const copies = tasks.reduce((n, t) => n + (t.copies || 0), 0);
    const soonest = tasks
        .filter((t) => t.status === 'active' && t.next_start)
        .map((t) => t.next_start)
        .sort()[0];

    const cards = [
        { label: 'Total Recurring Tasks', value: tasks.length, note: `${copies} ${copies === 1 ? 'copy' : 'copies'} made so far`, icon: CalendarDays, box: 'bg-violet-100 text-violet-600', bg: 'from-violet-50/70' },
        { label: 'Active', value: count('active'), note: soonest ? `Next copy ${fmtDate(soonest)}` : 'Nothing scheduled', icon: Play, box: 'bg-blue-100 text-blue-600', bg: 'from-blue-50/70' },
        { label: 'Paused', value: count('paused'), note: 'No new copies until resumed', icon: Pause, box: 'bg-emerald-100 text-emerald-600', bg: 'from-emerald-50/70' },
        { label: 'Completed', value: count('completed'), note: 'Reached their end date', icon: Check, box: 'bg-orange-100 text-orange-500', bg: 'from-orange-50/70' },
    ];

    return (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            {cards.map(({ label, value, note, icon: Icon, box, bg }) => (
                <div key={label} className={`flex items-center gap-4 rounded-2xl border bg-gradient-to-br ${bg} to-white p-4 shadow-sm`}>
                    <div className={`flex h-12 w-12 shrink-0 items-center justify-center rounded-full ${box}`}>
                        <Icon className="h-5 w-5" />
                    </div>
                    <div className="min-w-0">
                        <p className="text-2xl font-bold leading-none">{loading ? '–' : value}</p>
                        <p className="mt-1 text-xs text-muted-foreground">{label}</p>
                        {!loading && <p className="mt-0.5 truncate text-[11px] text-slate-400">{note}</p>}
                    </div>
                </div>
            ))}
        </div>
    );
}
