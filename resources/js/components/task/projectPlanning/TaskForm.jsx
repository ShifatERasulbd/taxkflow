import { useEffect, useMemo, useState } from 'react';
import { toast } from 'sonner';
import {
    ArrowRight,
    CalendarCheck,
    CalendarClock,
    CalendarDays,
    CalendarX2,
    Flag,
    FolderKanban,
    ListTodo,
    Network,
    RefreshCw,
    Trash2,
    UserRound,
} from 'lucide-react';

import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { FieldLabel, FormShell, PillSelect, TextAreaField, TextField, cancelBtn, primaryBtn } from '@/components/task/FormFields';
import DeleteTaskDialog from '@/components/task/DeleteTaskDialog';
import AttachmentList from '@/components/task/attachments/AttachmentList';
import { useAppContext } from '@/context/AppContext';
import { fmtDate, toInputDate, todayISO } from '@/components/task/projects/constants';
import { addDays, fromKey } from '@/components/task/calendar/utils';
import { FREQUENCIES, WEEK_DAYS, firstRepeatDate, lowerFirst, repeatSummary } from '@/components/task/recurringTask/data';
import {
    createProjectTask,
    createTask,
    fetchProject,
    fetchProjectTask,
    fetchTask,
    fetchTaskModuleOptions,
    fetchTaskOptions,
    updateProjectTask,
    updateTask,
} from '@/pages/Task/Project/api';
import ReportersField from './ReportersField';
import { TASK_STATUS_OPTIONS } from './planningData';

const emptyForm = (departmentId) => ({
    name: '',
    project_id: '',
    department_id: departmentId ? String(departmentId) : '',
    assigned_to: '',
    // Reporting persons' ids; '' for a row nobody is picked in yet
    reporter_ids: [],
    status: 'pending',
    start_date: todayISO(),
    due_date: '',
    due_time: '',
    description: '',
    // "Repeat this task" (Task module only): this task becomes the first copy of a recurring task
    repeat: false,
    repeat_frequency: 'weekly',
    repeat_weekdays: [],
    repeat_until: '',
});

/** Weekly repeats start on the start date's weekday until the user picks days */
const withDefaultDays = (f) =>
    f.repeat && f.repeat_frequency === 'weekly' && !f.repeat_weekdays.length && f.start_date
        ? { ...f, repeat_weekdays: [fromKey(f.start_date).getDay()] }
        : f;

/** "Mon, Nov 16, 2026" */
const fmtDay = (key) => fromKey(key).toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' });

/** The form's repeat fields as the recurring-task rule the helpers in recurringTask/data read */
const repeatRule = (f) => ({
    frequency: f.repeat_frequency,
    weekdays: f.repeat_weekdays,
    starts_on: f.start_date,
    ends_on: f.repeat_until || null,
});

const repeatPayload = (f) =>
    f.repeat
        ? {
              repeat: true,
              repeat_frequency: f.repeat_frequency,
              repeat_weekdays: f.repeat_frequency === 'weekly' ? [...f.repeat_weekdays].sort((a, b) => a - b) : null,
              repeat_until: f.repeat_until || null,
          }
        : { repeat: false };

const toForm = (t) => ({
    name: t.name ?? '',
    project_id: t.project_id ? String(t.project_id) : '',
    department_id: t.department_id ? String(t.department_id) : '',
    assigned_to: t.assigned_to ? String(t.assigned_to) : '',
    reporter_ids: (t.reporters ?? []).map((r) => String(r.id)),
    status: t.status ?? 'pending',
    start_date: toInputDate(t.start_date),
    due_date: toInputDate(t.due_date),
    due_time: t.due_time ? String(t.due_time).slice(0, 5) : '',
    description: t.description ?? '',
});

const toPayload = (f) => ({
    name: f.name.trim(),
    department_id: f.department_id ? Number(f.department_id) : null,
    assigned_to: f.assigned_to ? Number(f.assigned_to) : null,
    reporter_ids: f.reporter_ids.filter(Boolean).map(Number),
    status: f.status || 'pending',
    start_date: f.start_date || null,
    due_date: f.due_date || null,
    due_time: f.due_time || null,
    description: f.description.trim() || null,
});

/** `needsAssignee`: the Task module's form, where a task with no project would show nowhere without one */
function validate(f, needsAssignee) {
    const errs = {};
    if (!f.name.trim()) errs.name = ['The task name field is required.'];
    if (!f.department_id) errs.department_id = ['Please select a department.'];
    if (needsAssignee && !f.assigned_to) errs.assigned_to = ['Please choose who this task is for.'];
    if (!f.start_date) errs.start_date = ['The start date field is required.'];
    if (!f.due_date) errs.due_date = ['The due date field is required.'];
    else if (f.start_date && f.due_date < f.start_date) errs.due_date = ['The due date must be on or after the start date.'];
    if (f.due_time && !/^([01]\d|2[0-3]):[0-5]\d$/.test(f.due_time)) errs.due_time = ['Choose a valid due time.'];
    if (f.repeat) {
        if (!f.repeat_frequency) errs.repeat_frequency = ['Choose how often the task repeats.'];
        if (f.repeat_frequency === 'weekly' && !f.repeat_weekdays.length) errs.repeat_weekdays = ['Pick at least one day of the week.'];
        if (f.repeat_until && f.start_date && f.repeat_until <= f.start_date) {
            errs.repeat_until = ['The repeat end date must be after the start date.'];
        }
    }
    return errs;
}

/** Task artwork for the left panel: a checklist card next to timeline bars. */
function TaskIllustration() {
    return (
        <svg viewBox="0 0 160 140" className="h-32 w-auto" aria-hidden="true">
            {/* checklist card */}
            <rect x="14" y="20" width="76" height="96" rx="9" fill="#6366f1" />
            <rect x="38" y="13" width="28" height="13" rx="5" fill="#c7d2fe" />
            {[44, 66, 88].map((y, i) => (
                <g key={y}>
                    <rect x="26" y={y - 7} width="14" height="14" rx="4" fill="#fff" />
                    {i < 2 && <path d={`M29 ${y}l3 3 6-6`} fill="none" stroke="#10b981" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round" />}
                    <rect x="46" y={y - 3} width={i === 1 ? 26 : 34} height="6" rx="3" fill="#a5b4fc" />
                </g>
            ))}

            {/* timeline bars */}
            <rect x="98" y="38" width="44" height="12" rx="6" fill="#c4b5fd" />
            <rect x="110" y="58" width="40" height="12" rx="6" fill="#93c5fd" />
            <rect x="102" y="78" width="30" height="12" rx="6" fill="#fdba74" />
            <rect x="118" y="98" width="28" height="12" rx="6" fill="#6ee7b7" />

            <line x1="8" y1="128" x2="152" y2="128" stroke="#94a3b8" strokeWidth="1.5" strokeLinecap="round" />
        </svg>
    );
}

/**
 * The Add / Edit Task form.
 *  - With `projectId`: a project's Planning page task. `taskId` null = new task; `defaultDepartmentId`
 *    preselects the department (the "+" on a Gantt department row).
 *  - Without `projectId`: the Task module's Create Task page (`taskId` null) or Edit Task page, where
 *    the assignee is required. create-task holders may create a task for themselves; with assign-task
 *    (`can_assign` from the server) they may also pick another person and an optional project.
 *    Create Task's "Repeat this task" checkbox turns the task into the first copy of a recurring task.
 *    Edit Task and its Delete are for the task's creator, its company's admins and a super admin (`can_edit`).
 * `prefill` (Task module) presets fields, e.g. { repeat: true } from the Recurring Tasks page.
 * `onDone(savedTask?)` runs after a save (with the saved task) or on Cancel.
 */
export default function TaskForm({ projectId = null, taskId = null, defaultDepartmentId = null, prefill = null, onDone }) {
    const { can, user } = useAppContext();
    const inModule = !projectId;
    const isNew = !taskId;
    // Task module: someone who may see the task but not edit it, such as a reporting person
    const [viewOnly, setViewOnly] = useState(false);
    // Task module → Edit Task: the saved task, and whether its Delete question is open
    const [savedTask, setSavedTask] = useState(null);
    const [deleting, setDeleting] = useState(false);
    const readOnly = inModule ? viewOnly : isNew ? !can('create', 'projects') : !can('update', 'projects');

    const [form, setForm] = useState(() => withDefaultDays({ ...emptyForm(defaultDepartmentId), ...(inModule ? prefill : null) }));
    const [project, setProject] = useState(null);
    const [options, setOptions] = useState({ departments: [], users: [], projects: [], can_assign: true });
    // Task module without assign-task: the task is for the user themselves, and stand-alone
    const selfOnly = inModule && !options.can_assign;
    const [optionsLoaded, setOptionsLoaded] = useState(false);
    // The task's own department / assignee / project, kept as options even if switched off or deleted since
    const [current, setCurrent] = useState({ department: null, assignee: null, project: null, recurring: null, attachments: [], reporters: [] });
    const [errors, setErrors] = useState({});
    const [loading, setLoading] = useState(true);
    const [loadError, setLoadError] = useState('');
    const [requestError, setRequestError] = useState('');
    const [saving, setSaving] = useState(false);

    useEffect(() => {
        let ignore = false;
        (inModule ? fetchTaskModuleOptions() : fetchTaskOptions())
            .then((o) => !ignore && setOptions({ projects: [], can_assign: true, ...o }))
            .catch(() => !ignore && setOptions({ departments: [], users: [], projects: [], can_assign: true }))
            .finally(() => !ignore && setOptionsLoaded(true));
        return () => {
            ignore = true;
        };
    }, [inModule]);

    useEffect(() => {
        // The Task module's Create Task form starts empty: nothing to load
        if (inModule && isNew) {
            setLoading(false);
            return undefined;
        }
        let ignore = false;
        setLoading(true);
        const load = inModule
            ? fetchTask(taskId).then((t) => [null, t])
            : Promise.all([fetchProject(projectId), isNew ? null : fetchProjectTask(projectId, taskId)]);
        load
            .then(([p, t]) => {
                if (ignore) return;
                setProject(p);
                if (t) {
                    // Merged into the defaults: the repeat fields stay defined (setValue reads them)
                    setForm((f) => ({ ...f, ...toForm(t) }));
                    setCurrent({ department: t.department, assignee: t.assignee, project: t.project ?? null, recurring: t.recurring ?? null, attachments: t.attachments ?? [], reporters: t.reporters ?? [] });
                    setViewOnly(inModule && t.can_edit === false);
                    setSavedTask(t);
                }
            })
            .catch((e) => {
                if (ignore) return;
                const missing = isNew ? 'That project no longer exists.' : 'That task no longer exists.';
                setLoadError(
                    e.status === 404
                        ? missing
                        : e.status === 403
                          ? e.message || 'Only the person who created this task or a company admin can edit it.'
                          : e.message || 'Failed to load Task.'
                );
            })
            .finally(() => !ignore && setLoading(false));
        return () => {
            ignore = true;
        };
    }, [inModule, isNew, projectId, taskId]);

    const projectOptions = useMemo(() => {
        const list = options.projects.map((p) => ({ value: String(p.id), label: p.name }));
        const own = current.project;
        if (own && !list.some((o) => o.value === String(own.id))) list.push({ value: String(own.id), label: own.name });
        return list;
    }, [options.projects, current.project]);

    // Once the lists arrive: a preselected department that is inactive or unknown is dropped, and a
    // self-only task is set to the user themselves, in their own department when they have an active one
    useEffect(() => {
        if (!isNew || !optionsLoaded) return;
        const active = (id) => options.departments.some((d) => String(d.id) === String(id) && d.status === 'Active');
        setForm((f) => {
            const next = { ...f };
            if (next.department_id && !active(next.department_id)) next.department_id = '';
            if (selfOnly && user) {
                next.assigned_to = String(user.id);
                const own = options.users.find((u) => u.id === user.id)?.department_id;
                if (!next.department_id && own && active(own)) next.department_id = String(own);
            }
            return next;
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [optionsLoaded]);

    const departmentOptions = useMemo(() => {
        const list = options.departments
            .filter((d) => d.status === 'Active' || String(d.id) === form.department_id)
            .map((d) => ({ value: String(d.id), label: d.status === 'Active' ? d.name : `${d.name} (inactive)` }));
        const own = current.department;
        if (own && !list.some((o) => o.value === String(own.id))) list.push({ value: String(own.id), label: own.name });
        return list;
    }, [options.departments, form.department_id, current.department]);

    // Members of the chosen department first, then everyone else; each labelled with their department
    const assigneeOptions = useMemo(() => {
        const deptName = Object.fromEntries(options.departments.map((d) => [d.id, d.name]));
        const chosen = Number(form.department_id) || null;
        const list = [...options.users]
            .sort((a, b) => (b.department_id === chosen) - (a.department_id === chosen) || a.name.localeCompare(b.name))
            .map((u) => ({ value: String(u.id), label: deptName[u.department_id] ? `${u.name} — ${deptName[u.department_id]}` : u.name }));
        const own = current.assignee;
        if (own && !list.some((o) => o.value === String(own.id))) list.push({ value: String(own.id), label: readOnly ? own.name : `${own.name} (deleted)` });
        return list;
    }, [options.users, options.departments, form.department_id, current.assignee, readOnly]);

    // Anyone in the company, plus the ones the task already has
    const reporterOptions = useMemo(() => {
        const list = (options.reporters ?? options.users).map((u) => ({ value: String(u.id), label: u.name }));
        current.reporters.forEach((r) => {
            if (!list.some((o) => o.value === String(r.id))) list.push({ value: String(r.id), label: r.name });
        });
        return list;
    }, [options.reporters, options.users, current.reporters]);

    const setValue = (k, value) => {
        setForm((prev) => {
            const next = { ...prev, [k]: value };
            // A weekly repeat still on its default day (the start date's weekday) follows the start date
            const day = (s) => (s ? fromKey(s).getDay() : null);
            if (k === 'start_date' && value && prev.repeat_weekdays.length === 1 && prev.repeat_weekdays[0] === day(prev.start_date)) {
                next.repeat_weekdays = [day(value)];
            }
            return next;
        });
        setErrors((prev) => {
            if (!prev[k]) return prev;
            const next = { ...prev };
            delete next[k];
            return next;
        });
    };

    const setReporters = (ids) => {
        setValue('reporter_ids', ids);
        // The rows may have moved, so their errors no longer fit
        setErrors((prev) => Object.fromEntries(Object.entries(prev).filter(([k]) => !k.startsWith('reporter_ids'))));
    };

    /** Repeat fields: ticking Repeat / picking Week presets the weekly day; clears that group's errors */
    const setRepeat = (patch) => {
        const presetDays = 'repeat' in patch || 'repeat_frequency' in patch;
        setForm((prev) => (presetDays ? withDefaultDays({ ...prev, ...patch }) : { ...prev, ...patch }));
        setErrors((prev) => {
            const next = { ...prev };
            Object.keys(patch).forEach((k) => delete next[k]);
            if (patch.repeat_frequency || patch.repeat === false) delete next.repeat_weekdays;
            return next;
        });
    };

    const toggleWeekday = (day) =>
        setRepeat({
            repeat_weekdays: form.repeat_weekdays.includes(day)
                ? form.repeat_weekdays.filter((d) => d !== day)
                : [...form.repeat_weekdays, day],
        });

    // "Every Monday · next copy Mon, Nov 16, due Nov 18" under the repeat options
    const repeatPreview = useMemo(() => {
        if (!form.repeat || !form.start_date) return null;
        const rule = repeatRule(form);
        const next = firstRepeatDate(rule, todayISO());
        const span = form.due_date && form.due_date >= form.start_date
            ? Math.round((fromKey(form.due_date) - fromKey(form.start_date)) / 86400000)
            : 0;
        return { summary: repeatSummary(rule), next, nextDue: next ? addDays(next, span) : null };
    }, [form]);

    /** Props for a TextField / TextAreaField bound to one form key */
    const field = (k) => ({
        id: `task-${k}`,
        value: form[k],
        onChange: (e) => setValue(k, e.target.value),
        error: errors[k],
        'aria-invalid': !!errors[k],
    });

    const showErrors = (errs) => {
        setErrors(errs);
        const first = Object.keys(errs)[0];
        if (!first) return;
        requestAnimationFrame(() => {
            const el = document.getElementById(`task-${first}`);
            el?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            el?.focus?.({ preventScroll: true });
        });
    };

    const save = async (e) => {
        e.preventDefault();
        if (readOnly) return;

        const errs = validate(form, inModule);
        if (Object.keys(errs).length) {
            showErrors(errs);
            return;
        }

        // Rows nobody was picked in go, so the server's errors match the rows left
        setForm((f) => ({ ...f, reporter_ids: f.reporter_ids.filter(Boolean) }));
        setSaving(true);
        setErrors({});
        setRequestError('');
        try {
            const body = toPayload(form);
            const moduleBody = { ...body, project_id: form.project_id ? Number(form.project_id) : null };
            let saved;
            if (inModule && isNew) saved = await createTask({ ...moduleBody, ...repeatPayload(form) });
            else if (inModule) saved = await updateTask(taskId, moduleBody);
            else if (isNew) saved = await createProjectTask(projectId, body);
            else saved = await updateProjectTask(projectId, taskId, body);
            let message = inModule && isNew && saved?.assignee
                ? `Task created and assigned to ${saved.assignee.name}.`
                : `Task ${isNew ? 'created' : 'updated'} successfully.`;
            // A new recurring task (an edited copy has `recurring` too, but its schedule didn't change)
            if (isNew && saved?.recurring) message += ` Repeats ${lowerFirst(repeatSummary(repeatRule(form)))}.`;
            toast.success(message, { style: { color: '#16a34a' } });
            onDone(saved);
        } catch (error) {
            if (error.payload?.errors) {
                showErrors(error.payload.errors);
            } else {
                const message = error.message || `Failed to ${isNew ? 'create' : 'update'} Task.`;
                setRequestError(message);
                toast.error(message, { style: { color: '#dc2626' } });
            }
        } finally {
            setSaving(false);
        }
    };

    if (loading) return <p className="text-sm text-muted-foreground">Loading Task...</p>;
    if (loadError) return <p className="text-sm text-destructive">{loadError}</p>;

    return (
        <div className="space-y-5">
            {requestError && <p className="text-sm text-destructive">{requestError}</p>}

            <FormShell
                title={isNew ? (inModule ? 'Create Task' : 'Add Task') : viewOnly ? 'Task' : 'Edit Task'}
                description={
                    viewOnly
                        ? 'The details of this task.'
                        : inModule && !isNew
                        ? `Update this task's details, status or dates.${
                              current.recurring ? ' This changes this copy only; its repeat schedule is edited under Recurring Tasks.' : ''
                          }`
                        : selfOnly
                        ? 'Add a task for yourself under a department. It shows on your My Tasks board.'
                        : inModule
                        ? "Give a task to a department and the person who'll do it. Link a project to also see it on that project's Planning page."
                        : isNew
                          ? `Plan a new task for ${project?.name ?? 'this project'} under one of your departments.`
                          : `Update this ${project?.name ?? 'project'} task's department, assignee, status or dates.`
                }
                illustration={<TaskIllustration />}
            >
                <form onSubmit={save} className="space-y-6" noValidate>
                    {readOnly && (
                        <p className="rounded-xl border border-amber-200 bg-amber-50 px-4 py-2.5 text-sm text-amber-800">
                            {viewOnly
                                ? 'You can view this task. Only the person who created it or a company admin can edit it.'
                                : `You can view this task, but your role can't ${isNew ? 'add' : 'edit'} project tasks.`}
                        </p>
                    )}

                    {/* Added by whoever finished the task */}
                    {current.attachments.length > 0 && (
                        <div className="space-y-2">
                            <p className="text-sm font-medium text-slate-700">Files and links</p>
                            <AttachmentList attachments={current.attachments} />
                        </div>
                    )}

                    {/* Fieldset disables every input at once for read-only roles */}
                    <fieldset disabled={readOnly} className="min-w-0 space-y-6">
                        <TextField
                            label="Task Name"
                            required
                            icon={ListTodo}
                            placeholder="e.g. Create wireframes"
                            maxLength={150}
                            {...field('name')}
                        />

                        {inModule && !selfOnly && (
                            <PillSelect
                                id="task-project_id"
                                label="Project"
                                icon={FolderKanban}
                                value={form.project_id}
                                onChange={(v) => setValue('project_id', v)}
                                options={projectOptions}
                                placeholder={optionsLoaded ? 'No project (a stand-alone task)' : 'Loading projects...'}
                                clearLabel="No project"
                                error={errors.project_id?.[0]}
                                disabled={readOnly}
                            />
                        )}

                        <div className="grid grid-cols-1 gap-5 md:grid-cols-2">
                            <div className="space-y-2">
                                <PillSelect
                                    id="task-department_id"
                                    label="Department"
                                    required
                                    icon={Network}
                                    value={form.department_id}
                                    onChange={(v) => setValue('department_id', v)}
                                    options={departmentOptions}
                                    placeholder={optionsLoaded ? 'Select department' : 'Loading departments...'}
                                    error={errors.department_id?.[0]}
                                    disabled={readOnly}
                                />
                                {optionsLoaded && departmentOptions.length === 0 && (
                                    <p className="text-xs text-muted-foreground">
                                        No active departments are available. Create a department before adding tasks.
                                    </p>
                                )}
                            </div>

                            <div className="space-y-2">
                                <PillSelect
                                    id="task-assigned_to"
                                    label="Assignee"
                                    required={inModule}
                                    icon={UserRound}
                                    value={form.assigned_to}
                                    onChange={(v) => setValue('assigned_to', v)}
                                    options={assigneeOptions}
                                    placeholder={optionsLoaded ? (inModule ? 'Select user' : 'Unassigned') : 'Loading users...'}
                                    clearLabel={inModule ? undefined : 'Unassigned'}
                                    error={errors.assigned_to?.[0]}
                                    disabled={readOnly || selfOnly}
                                />
                                {selfOnly && (
                                    <p className="text-xs text-muted-foreground">
                                        This task is for you. Giving tasks to other people needs the Create Tasks permission.
                                    </p>
                                )}
                            </div>
                        </div>

                        {(!readOnly || form.reporter_ids.length > 0) && (
                            <ReportersField
                                value={form.reporter_ids}
                                onChange={setReporters}
                                options={reporterOptions}
                                assigneeId={form.assigned_to}
                                errors={form.reporter_ids.map((_, i) => errors[`reporter_ids.${i}`]?.[0])}
                                disabled={readOnly}
                            />
                        )}
                        {errors.reporter_ids && <p className="text-xs text-destructive">{errors.reporter_ids[0]}</p>}

                        <div className="grid grid-cols-1 gap-5 md:grid-cols-4">
                            <PillSelect
                                id="task-status"
                                label="Status"
                                icon={Flag}
                                value={form.status}
                                onChange={(v) => setValue('status', v)}
                                options={TASK_STATUS_OPTIONS}
                                error={errors.status?.[0]}
                                disabled={readOnly}
                            />

                            <TextField label="Start Date" type="date" required icon={CalendarDays} {...field('start_date')} />

                            <TextField
                                label="Due Date"
                                type="date"
                                required
                                icon={CalendarCheck}
                                min={form.start_date || undefined}
                                {...field('due_date')}
                            />

                            <TextField
                                label="Due Time"
                                type="time"
                                icon={CalendarClock}
                                {...field('due_time')}
                            />
                        </div>

                        {inModule && isNew && (
                            <div className={`rounded-2xl border p-4 transition ${form.repeat ? 'border-indigo-200 bg-indigo-50/40' : 'bg-muted/20'}`}>
                                <label htmlFor="task-repeat" className="flex cursor-pointer items-start gap-3">
                                    <Checkbox
                                        id="task-repeat"
                                        checked={form.repeat}
                                        onCheckedChange={(v) => setRepeat({ repeat: v === true })}
                                        className="mt-0.5 bg-white data-[state=checked]:border-indigo-600 data-[state=checked]:bg-indigo-600"
                                    />
                                    <span className="min-w-0">
                                        <span className="flex items-center gap-1.5 text-sm font-semibold">
                                            <RefreshCw className="h-4 w-4 text-indigo-600" />
                                            Repeat this task
                                        </span>
                                        <span className="mt-0.5 block text-xs text-muted-foreground">
                                            A new copy is added for {selfOnly ? 'you' : 'the same person'} on every repeat date. Pause or stop it
                                            any time under Recurring Tasks.
                                        </span>
                                    </span>
                                </label>

                                {form.repeat && (
                                    <div className="mt-4 space-y-5 border-t border-indigo-100 pt-4">
                                        <div className="grid grid-cols-1 gap-5 md:grid-cols-2">
                                            <div className="space-y-2">
                                                <FieldLabel htmlFor="task-repeat_frequency" required>
                                                    Repeat Every
                                                </FieldLabel>
                                                <div id="task-repeat_frequency" role="radiogroup" aria-label="Repeat every" className="flex flex-wrap gap-1.5">
                                                    {FREQUENCIES.map((f) => {
                                                        const on = form.repeat_frequency === f.value;
                                                        return (
                                                            <button
                                                                key={f.value}
                                                                type="button"
                                                                role="radio"
                                                                aria-checked={on}
                                                                onClick={() => setRepeat({ repeat_frequency: f.value })}
                                                                className={`h-10 rounded-full border px-4 text-sm transition ${
                                                                    on
                                                                        ? 'border-indigo-600 bg-indigo-600 font-medium text-white shadow-sm'
                                                                        : 'bg-white text-slate-600 hover:bg-muted'
                                                                }`}
                                                            >
                                                                {f.unit}
                                                            </button>
                                                        );
                                                    })}
                                                </div>
                                                {errors.repeat_frequency && <p className="text-xs text-destructive">{errors.repeat_frequency[0]}</p>}
                                            </div>

                                            <TextField
                                                label="Repeat Until (optional)"
                                                type="date"
                                                icon={CalendarX2}
                                                min={form.start_date ? addDays(form.start_date, 1) : undefined}
                                                {...field('repeat_until')}
                                            />
                                        </div>

                                        {form.repeat_frequency === 'weekly' && (
                                            <div className="space-y-2">
                                                <FieldLabel htmlFor="task-repeat_weekdays" required>
                                                    On
                                                </FieldLabel>
                                                <div id="task-repeat_weekdays" className="flex flex-wrap gap-1.5">
                                                    {WEEK_DAYS.map((d) => {
                                                        const on = form.repeat_weekdays.includes(d.value);
                                                        return (
                                                            <button
                                                                key={d.value}
                                                                type="button"
                                                                aria-pressed={on}
                                                                title={d.long}
                                                                onClick={() => toggleWeekday(d.value)}
                                                                className={`h-9 w-12 rounded-full border text-xs transition ${
                                                                    on
                                                                        ? 'border-indigo-300 bg-indigo-100 font-semibold text-indigo-700'
                                                                        : 'bg-white text-slate-600 hover:bg-muted'
                                                                }`}
                                                            >
                                                                {d.short}
                                                            </button>
                                                        );
                                                    })}
                                                </div>
                                                {errors.repeat_weekdays && <p className="text-xs text-destructive">{errors.repeat_weekdays[0]}</p>}
                                            </div>
                                        )}

                                        {repeatPreview && (
                                            <p className="flex items-start gap-2 rounded-xl bg-white px-3 py-2.5 text-xs text-slate-600 shadow-xs">
                                                <CalendarClock className="mt-px h-4 w-4 shrink-0 text-indigo-600" />
                                                <span>
                                                    <span className="font-semibold text-slate-800">{repeatPreview.summary}</span>
                                                    {form.repeat_until ? `, until ${fmtDate(form.repeat_until)}` : ''}.{' '}
                                                    {repeatPreview.next ? (
                                                        <>
                                                            The next copy is added on {fmtDay(repeatPreview.next)}
                                                            {repeatPreview.nextDue !== repeatPreview.next ? `, due ${fmtDay(repeatPreview.nextDue)}` : ''}.
                                                            Each copy starts as Pending.
                                                        </>
                                                    ) : (
                                                        'No repeat date falls before the end date, so only this task will be made.'
                                                    )}
                                                </span>
                                            </p>
                                        )}
                                    </div>
                                )}
                            </div>
                        )}

                        <TextAreaField
                            label="Description"
                            rows={4}
                            placeholder="What needs to be done? Notes, links, acceptance criteria..."
                            {...field('description')}
                        />
                    </fieldset>

                    <div className="flex flex-wrap justify-end gap-3 pt-2">
                        {inModule && !readOnly && savedTask && (
                            <Button
                                type="button"
                                variant="ghost"
                                className="mr-auto gap-2 text-destructive hover:bg-destructive/10 hover:text-destructive"
                                onClick={() => setDeleting(true)}
                                disabled={saving}
                            >
                                <Trash2 className="h-4 w-4" /> Delete Task
                            </Button>
                        )}
                        <Button type="button" variant="outline" className={cancelBtn} onClick={onDone}>
                            Cancel
                        </Button>
                        {!readOnly && (
                            <Button type="submit" className={primaryBtn} disabled={saving}>
                                {saving ? 'Saving...' : isNew ? (inModule ? 'Create Task' : 'Add Task') : 'Save Changes'}
                                {!saving && <ArrowRight className="ml-1 h-4 w-4" />}
                            </Button>
                        )}
                    </div>
                </form>
            </FormShell>

            <DeleteTaskDialog task={deleting ? savedTask : null} onClose={() => setDeleting(false)} onDeleted={() => onDone()} />
        </div>
    );
}
