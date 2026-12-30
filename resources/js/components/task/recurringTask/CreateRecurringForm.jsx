// Recurring Tasks → side card. A recurring task also needs a department and a person, so this card
// starts one and hands it to the full Create Task form with "Repeat this task" already ticked.
import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { ArrowRight, CalendarDays } from 'lucide-react';

import { todayISO } from '@/components/task/projects/constants';
import { fromKey } from '@/components/task/calendar/utils';
import { FREQUENCIES, WEEK_DAYS } from './data';

const inputCls = 'h-9 w-full rounded-lg border bg-background px-3 text-sm outline-none focus:ring-2 focus:ring-ring';

export default function CreateRecurringForm() {
    const navigate = useNavigate();
    const [title, setTitle] = useState('');
    const [frequency, setFrequency] = useState('weekly');
    const [firstDate, setFirstDate] = useState(todayISO);
    const [days, setDays] = useState(() => [fromKey(todayISO()).getDay()]);
    const [error, setError] = useState('');

    const toggleDay = (d) => setDays((prev) => (prev.includes(d) ? prev.filter((x) => x !== d) : [...prev, d]));

    // A day choice still on its default (the first date's weekday) follows the first date
    const changeFirstDate = (value) => {
        const next = value || todayISO();
        const oldDay = fromKey(firstDate).getDay();
        setDays((prev) => (prev.length === 1 && prev[0] === oldDay ? [fromKey(next).getDay()] : prev));
        setFirstDate(next);
    };

    const submit = (e) => {
        e.preventDefault();
        if (!title.trim()) {
            setError('Task title is required.');
            return;
        }
        if (frequency === 'weekly' && days.length === 0) {
            setError('Pick at least one day of the week.');
            return;
        }
        setError('');
        navigate('/task/tasks/add', {
            state: {
                returnTo: '/task/recurring-tasks',
                prefill: {
                    name: title.trim(),
                    start_date: firstDate,
                    due_date: firstDate,
                    repeat: true,
                    repeat_frequency: frequency,
                    repeat_weekdays: frequency === 'weekly' ? days : [],
                },
            },
        });
    };

    return (
        <form onSubmit={submit} className="rounded-2xl border bg-card p-5 shadow-sm" noValidate>
            <h2 className="text-base font-semibold">Create Recurring Task</h2>
            <p className="mb-4 mt-1 text-xs text-muted-foreground">Set up a task to repeat automatically.</p>

            <div className="space-y-4">
                <label className="block space-y-1">
                    <span className="text-xs font-medium">
                        Task Title <span className="text-destructive">*</span>
                    </span>
                    <input className={inputCls} placeholder="Enter task title..." maxLength={150} value={title} onChange={(e) => setTitle(e.target.value)} />
                </label>

                <label className="block space-y-1">
                    <span className="text-xs font-medium">Repeat Every</span>
                    <select className={inputCls} value={frequency} onChange={(e) => setFrequency(e.target.value)}>
                        {FREQUENCIES.map((f) => (
                            <option key={f.value} value={f.value}>
                                {f.unit}
                            </option>
                        ))}
                    </select>
                </label>

                {frequency === 'weekly' && (
                    <div className="space-y-1">
                        <span className="text-xs font-medium">On</span>
                        <div className="flex flex-wrap gap-1.5">
                            {WEEK_DAYS.map((d) => (
                                <button
                                    key={d.value}
                                    type="button"
                                    title={d.long}
                                    aria-pressed={days.includes(d.value)}
                                    onClick={() => toggleDay(d.value)}
                                    className={`rounded-full border px-3 py-1 text-xs ${days.includes(d.value) ? 'border-violet-300 bg-violet-200 font-medium text-violet-700' : 'hover:bg-muted'}`}
                                >
                                    {d.short}
                                </button>
                            ))}
                        </div>
                    </div>
                )}

                <label className="block space-y-1">
                    <span className="text-xs font-medium">First Due Date</span>
                    <div className="relative">
                        <CalendarDays className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                        <input type="date" className={`${inputCls} pl-9`} value={firstDate} onChange={(e) => changeFirstDate(e.target.value)} />
                    </div>
                </label>

                {error && <p className="text-xs text-destructive">{error}</p>}

                <button
                    type="submit"
                    className="inline-flex h-10 w-full items-center justify-center gap-1.5 rounded-lg bg-violet-600 text-sm font-semibold text-white hover:bg-violet-700"
                >
                    Continue
                    <ArrowRight className="h-4 w-4" />
                </button>
                <p className="text-center text-[11px] text-muted-foreground">Next, choose the department and who it's for.</p>
            </div>
        </form>
    );
}
