import { Plus, Trash2, UserCheck } from 'lucide-react';

import { PillSelect } from '@/components/task/FormFields';

/** Same as ProjectTask::MAX_REPORTERS */
const MAX_REPORTERS = 10;

/**
 * The task form's reporting persons: one picker per person, with add and remove. `value`: user ids as strings, '' for
 * a row nobody is picked in yet. Nobody can be picked twice, nor the task's own assignee. `errors`: one per row.
 */
export default function ReportersField({ value, onChange, options, assigneeId, errors = [], disabled }) {
    const setRow = (index, id) => onChange(value.map((v, i) => (i === index ? id : v)));

    return (
        <div role="group" aria-label="Reporting persons" className="space-y-3 rounded-2xl border bg-muted/20 p-4">
            <div>
                <p className="flex items-center gap-1.5 text-sm font-semibold">
                    <UserCheck className="h-4 w-4 text-indigo-600" />
                    Reporting Persons
                </p>
                <p className="mt-0.5 text-xs text-muted-foreground">
                    Who this task is reported to. They can see the task and get an email when it is completed.
                </p>
            </div>

            {value.map((id, i) => (
                <div key={i} className="flex items-end gap-2">
                    <div className="min-w-0 flex-1">
                        <PillSelect
                            id={`task-reporter_ids.${i}`}
                            label={`Reporting Person ${i + 1}`}
                            icon={UserCheck}
                            value={id}
                            onChange={(v) => setRow(i, v)}
                            options={options.filter((o) => o.value === id || (o.value !== assigneeId && !value.includes(o.value)))}
                            placeholder="Select user"
                            error={errors[i]}
                            disabled={disabled}
                        />
                    </div>
                    {!disabled && (
                        <button
                            type="button"
                            onClick={() => onChange(value.filter((_, x) => x !== i))}
                            title="Remove"
                            aria-label={`Remove reporting person ${i + 1}`}
                            className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-full border bg-white text-slate-400 hover:border-rose-200 hover:bg-rose-50 hover:text-rose-600 ${errors[i] ? 'mb-6' : ''}`}
                        >
                            <Trash2 className="h-4 w-4" />
                        </button>
                    )}
                </div>
            ))}

            {!disabled && value.length < MAX_REPORTERS && (
                <button
                    type="button"
                    onClick={() => onChange([...value, ''])}
                    className="flex w-full items-center justify-center gap-1.5 rounded-xl border border-dashed border-slate-300 bg-white py-2.5 text-sm font-medium text-slate-500 hover:border-indigo-300 hover:text-indigo-600"
                >
                    <Plus className="h-4 w-4" /> {value.length ? 'Add another reporting person' : 'Add reporting person'}
                </button>
            )}
        </div>
    );
}
