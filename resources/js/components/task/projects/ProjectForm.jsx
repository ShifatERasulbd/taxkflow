import { useEffect, useMemo, useState } from 'react';
import { toast } from 'sonner';
import { ArrowRight, Building2, CalendarCheck, CalendarDays, Flag, FolderKanban } from 'lucide-react';

import { Button } from '@/components/ui/button';
import { FormShell, PillSelect, TextAreaField, TextField, cancelBtn, primaryBtn } from '@/components/task/FormFields';
import { useAppContext } from '@/context/AppContext';
import { createProject, fetchProject, fetchProjectOrganizations, updateProject } from '@/pages/Task/Project/api';
import { STATUS_OPTIONS, toInputDate } from './constants';

const EMPTY = { name: '', organization_id: '', status: 'pending', start_date: '', end_date: '', description: '' };

const toForm = (p) => ({
    name: p.name ?? '',
    organization_id: p.organization_id ? String(p.organization_id) : '',
    status: p.status ?? 'pending',
    start_date: toInputDate(p.start_date),
    end_date: toInputDate(p.end_date),
    description: p.description ?? '',
});

const toPayload = (f) => ({
    name: f.name.trim(),
    organization_id: f.organization_id ? Number(f.organization_id) : null,
    status: f.status || 'pending',
    start_date: f.start_date || null,
    end_date: f.end_date || null,
    description: f.description.trim() || null,
});

function validate(f) {
    const errs = {};
    if (!f.name.trim()) errs.name = ['The project name field is required.'];
    if (!f.organization_id) errs.organization_id = ['Please select an organization.'];
    if (f.start_date && f.end_date && f.end_date < f.start_date) errs.end_date = ['The deadline must be on or after the start date.'];
    return errs;
}

/** Project artwork for the left panel: a folder with a calendar and a check mark. */
function ProjectIllustration() {
    return (
        <svg viewBox="0 0 160 140" className="h-32 w-auto" aria-hidden="true">
            {/* folder */}
            <path d="M14 34a8 8 0 0 1 8-8h30l10 10h56a8 8 0 0 1 8 8v62a8 8 0 0 1-8 8H22a8 8 0 0 1-8-8z" fill="#c7d2fe" />
            <path d="M14 48a8 8 0 0 1 8-8h96a8 8 0 0 1 8 8v58a8 8 0 0 1-8 8H22a8 8 0 0 1-8-8z" fill="#6366f1" />
            <rect x="30" y="60" width="50" height="6" rx="3" fill="#a5b4fc" />
            <rect x="30" y="72" width="38" height="6" rx="3" fill="#a5b4fc" />
            <rect x="30" y="84" width="44" height="6" rx="3" fill="#a5b4fc" />

            {/* calendar */}
            <rect x="96" y="66" width="50" height="50" rx="7" fill="#fff" stroke="#e0e7ff" strokeWidth="2" />
            <path d="M96 73a7 7 0 0 1 7-7h36a7 7 0 0 1 7 7v7H96z" fill="#f43f5e" />
            <rect x="107" y="60" width="4" height="12" rx="2" fill="#475569" />
            <rect x="131" y="60" width="4" height="12" rx="2" fill="#475569" />
            <path d="M110 97l7 7 14-15" fill="none" stroke="#10b981" strokeWidth="5" strokeLinecap="round" strokeLinejoin="round" />

            <line x1="8" y1="128" x2="152" y2="128" stroke="#94a3b8" strokeWidth="1.5" strokeLinecap="round" />
        </svg>
    );
}

/**
 * The Add / Edit Project page form. `projectId` null = new project.
 * `onDone` runs after a save or on Cancel.
 */
export default function ProjectForm({ projectId = null, onDone }) {
    const { can } = useAppContext();
    const isNew = !projectId;
    const readOnly = isNew ? !can('create', 'projects') : !can('update', 'projects');

    const [form, setForm] = useState(EMPTY);
    const [organizations, setOrganizations] = useState([]);
    const [organizationsLoaded, setOrganizationsLoaded] = useState(false);
    // The project's own organization, kept as an option even if it isn't one the user may pick
    const [currentOrganization, setCurrentOrganization] = useState(null);
    const [errors, setErrors] = useState({});
    const [loading, setLoading] = useState(!isNew);
    const [loadError, setLoadError] = useState('');
    const [requestError, setRequestError] = useState('');
    const [saving, setSaving] = useState(false);

    useEffect(() => {
        let ignore = false;
        fetchProjectOrganizations()
            .then((list) => {
                if (ignore) return;
                setOrganizations(list);
                // Anyone but a super admin gets only their own: pick it for them on a new project
                if (isNew && list.length === 1) {
                    setForm((prev) => (prev.organization_id ? prev : { ...prev, organization_id: String(list[0].id) }));
                }
            })
            .catch(() => !ignore && setOrganizations([]))
            .finally(() => !ignore && setOrganizationsLoaded(true));
        return () => {
            ignore = true;
        };
    }, [isNew]);

    useEffect(() => {
        if (isNew) return undefined;
        let ignore = false;
        setLoading(true);
        fetchProject(projectId)
            .then((p) => {
                if (ignore) return;
                setForm(toForm(p));
                setCurrentOrganization(p.organization ?? null);
            })
            .catch((e) => !ignore && setLoadError(e.status === 404 ? 'That project no longer exists.' : e.message || 'Failed to load Project.'))
            .finally(() => !ignore && setLoading(false));
        return () => {
            ignore = true;
        };
    }, [isNew, projectId]);

    const organizationOptions = useMemo(() => {
        const options = organizations.map((o) => ({ value: String(o.id), label: o.name }));
        if (currentOrganization && !organizations.some((o) => o.id === currentOrganization.id)) {
            options.push({ value: String(currentOrganization.id), label: currentOrganization.name });
        }
        return options;
    }, [organizations, currentOrganization]);

    const setValue = (k, value) => {
        setForm((prev) => ({ ...prev, [k]: value }));
        setErrors((prev) => {
            if (!prev[k]) return prev;
            const next = { ...prev };
            delete next[k];
            return next;
        });
    };

    /** Props for a TextField / TextAreaField bound to one form key */
    const field = (k) => ({
        id: `project-${k}`,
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
            const el = document.getElementById(`project-${first}`);
            el?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            el?.focus?.({ preventScroll: true });
        });
    };

    const save = async (e) => {
        e.preventDefault();
        if (readOnly) return;

        const errs = validate(form);
        if (Object.keys(errs).length) {
            showErrors(errs);
            return;
        }

        setSaving(true);
        setErrors({});
        setRequestError('');
        try {
            const body = toPayload(form);
            if (isNew) await createProject(body);
            else await updateProject(projectId, body);
            toast.success(`Project ${isNew ? 'created' : 'updated'} successfully.`, { style: { color: '#16a34a' } });
            onDone();
        } catch (error) {
            if (error.payload?.errors) {
                showErrors(error.payload.errors);
            } else {
                const message = error.message || `Failed to ${isNew ? 'create' : 'update'} Project.`;
                setRequestError(message);
                toast.error(message, { style: { color: '#dc2626' } });
            }
        } finally {
            setSaving(false);
        }
    };

    if (loading) return <p className="text-sm text-muted-foreground">Loading Project...</p>;
    if (loadError) return <p className="text-sm text-destructive">{loadError}</p>;

    return (
        <div className="space-y-5">
            {requestError && <p className="text-sm text-destructive">{requestError}</p>}

            <FormShell
                title={isNew ? 'Add Project' : 'Edit Project'}
                description={
                    isNew
                        ? 'Create a project for an organization and set its status and timeline.'
                        : 'Update the project details, status or timeline and save your changes.'
                }
                illustration={<ProjectIllustration />}
            >
                <form onSubmit={save} className="space-y-6" noValidate>
                    {readOnly && (
                        <p className="rounded-xl border border-amber-200 bg-amber-50 px-4 py-2.5 text-sm text-amber-800">
                            You can view this project, but your role can't {isNew ? 'add' : 'edit'} projects.
                        </p>
                    )}

                    {/* Fieldset disables every input at once for read-only roles */}
                    <fieldset disabled={readOnly} className="min-w-0 space-y-6">
                        <TextField
                            label="Project Name"
                            required
                            icon={FolderKanban}
                            placeholder="e.g. Spring Shipment"
                            maxLength={100}
                            {...field('name')}
                        />

                        <div className="grid grid-cols-1 gap-5 md:grid-cols-2">
                            <div className="space-y-2">
                                <PillSelect
                                    id="project-organization_id"
                                    label="Organization"
                                    required
                                    icon={Building2}
                                    value={form.organization_id}
                                    onChange={(v) => setValue('organization_id', v)}
                                    options={organizationOptions}
                                    placeholder={organizationsLoaded ? 'Select organization' : 'Loading organizations...'}
                                    error={errors.organization_id?.[0]}
                                    disabled={readOnly}
                                />
                                {organizationsLoaded && organizationOptions.length === 0 && (
                                    <p className="text-xs text-muted-foreground">
                                        Your account isn't part of an organization, so it can't be given a project.
                                    </p>
                                )}
                            </div>

                            <PillSelect
                                id="project-status"
                                label="Status"
                                icon={Flag}
                                value={form.status}
                                onChange={(v) => setValue('status', v)}
                                options={STATUS_OPTIONS}
                                error={errors.status?.[0]}
                                disabled={readOnly}
                            />

                            <TextField label="Start Date" type="date" icon={CalendarDays} {...field('start_date')} />

                            <TextField
                                label="Deadline"
                                type="date"
                                icon={CalendarCheck}
                                min={form.start_date || undefined}
                                {...field('end_date')}
                            />
                        </div>

                        <TextAreaField
                            label="Description"
                            rows={5}
                            placeholder="What is this project about? Goals, scope, notes..."
                            {...field('description')}
                        />
                    </fieldset>

                    <div className="flex justify-end gap-3 pt-2">
                        <Button type="button" variant="outline" className={cancelBtn} onClick={onDone}>
                            Cancel
                        </Button>
                        {!readOnly && (
                            <Button type="submit" className={primaryBtn} disabled={saving}>
                                {saving ? 'Saving...' : isNew ? 'Add Project' : 'Save Changes'}
                                {!saving && <ArrowRight className="ml-1 h-4 w-4" />}
                            </Button>
                        )}
                    </div>
                </form>
            </FormShell>
        </div>
    );
}
