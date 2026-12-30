// resources/js/pages/user-access/components/departments/StatCards.jsx
import { Check, Pause, TrendingDown, TrendingUp, Users } from 'lucide-react';

export default function StatCards({ departments }) {
    const active = departments.filter((d) => d.status === 'Active').length;
    const employees = departments.reduce((s, d) => s + d.employees, 0);

    const cards = [
        { label: 'Total Departments', value: departments.length, trend: '+12%', up: true, icon: Users, box: 'bg-violet-100 text-violet-600', bg: 'from-violet-50/70' },
        { label: 'Total Employees', value: employees, trend: '+8%', up: true, icon: Users, box: 'bg-blue-100 text-blue-600', bg: 'from-blue-50/70' },
        { label: 'Active Departments', value: active, trend: '+0%', up: true, icon: Check, box: 'bg-emerald-100 text-emerald-600', bg: 'from-emerald-50/70' },
        { label: 'Inactive Departments', value: departments.length - active, trend: '-5%', up: false, icon: Pause, box: 'bg-orange-100 text-orange-500', bg: 'from-orange-50/70' },
    ];

    return (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            {cards.map(({ label, value, trend, up, icon: Icon, box, bg }) => (
                <div key={label} className={`flex items-center gap-4 rounded-2xl border bg-gradient-to-br ${bg} to-white p-4 shadow-sm`}>
                    <div className={`flex h-12 w-12 shrink-0 items-center justify-center rounded-full ${box}`}>
                        <Icon className="h-5 w-5" />
                    </div>
                    <div className="min-w-0 flex-1">
                        <p className="truncate text-xs font-medium">{label}</p>
                        <div className="mt-1 flex items-end justify-between">
                            <span className="text-2xl font-bold leading-none">{value}</span>
                            <span className={`inline-flex items-center gap-1 text-[10px] font-medium ${up ? 'text-emerald-600' : 'text-red-500'}`}>
                                {up ? <TrendingUp className="h-3 w-3" /> : <TrendingDown className="h-3 w-3" />}
                                {trend}
                            </span>
                        </div>
                    </div>
                </div>
            ))}
        </div>
    );
}