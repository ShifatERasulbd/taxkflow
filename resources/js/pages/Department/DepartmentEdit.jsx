// resources/js/pages/user-access/DepartmentEdit.jsx
import { useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { ArrowLeft, BarChart3, Laptop, Megaphone, Settings, Tag, Users } from 'lucide-react';
import { toast } from 'sonner';

import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import DepartmentMembers from '@/components/department/DepartmentMembers';
import Preloader from '@/components/Preloader';
import { useAppContext } from '@/context/AppContext';
import { deleteDepartment, fetchAssignableUsers, fetchDepartment, updateDepartment } from './departmentApi';

const ICON_MAP = { laptop: Laptop, settings: Settings, tag: Tag, megaphone: Megaphone, chart: BarChart3, users: Users };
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
const LIST_URL = '/departments';
const ok = { style: { color: '#16a34a' } };
const fail = { style: { color: '#dc2626' } };
const inputCls = 'h-9 w-full rounded-md border bg-background px-3 text-sm outline-none focus:ring-2 focus:ring-ring';

function Field({ label, error, required, children, className = '' }) {
    return (
        <label className={`block space-y-1 ${className}`}>
            <span className="text-xs text-muted-foreground">
                {label}
                {required && ' *'}
            </span>
            {children}
            {error && <span className="block text-xs text-destructive">{error}</span>}
        </label>
    );
}

export default function DepartmentEdit() {
    const { id } = useParams();
    const navigate = useNavigate();
    const { setPageTitle, can } = useAppContext();

    const [form, setForm] = useState(null);
    const [isLoading, setIsLoading] = useState(true);
    const [loadError, setLoadError] = useState('');
    const [isSaving, setIsSaving] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);
    const [errors, setErrors] = useState({});
    const [confirmDelete, setConfirmDelete] = useState(false);
    const [users, setUsers] = useState([]);
    const [usersLoading, setUsersLoading] = useState(true);
    const [usersError, setUsersError] = useState('');

    useEffect(() => {
        setPageTitle('Edit Department');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;
        setIsLoading(true);
        setLoadError('');
        fetchDepartment(id)
            .then((d) => {
                if (!ignore) setForm({ ...d, description: d.description ?? '', user_ids: d.user_ids ?? [] });
            })
            .catch((error) => {
                if (!ignore) setLoadError(error.status === 404 ? '' : error.message);
            })
            .finally(() => {
                if (!ignore) setIsLoading(false);
            });
        return () => {
            ignore = true;
        };
    }, [id]);

    useEffect(() => {
        let ignore = false;
        fetchAssignableUsers()
            .then((data) => !ignore && setUsers(data))
            .catch((error) => !ignore && setUsersError(error.message))
            .finally(() => !ignore && setUsersLoading(false));
        return () => {
            ignore = true;
        };
    }, []);

    if (isLoading) {
        return (
            <div className="relative min-h-[calc(100vh-220px)] overflow-hidden rounded-2xl bg-background">
                <Preloader message="Loading Department..." fullScreen={false} />
            </div>
        );
    }

    if (!form) {
        return (
            <div className="space-y-4 rounded-2xl border bg-card py-14 text-center">
                <p className="text-sm text-muted-foreground">{loadError || 'Department not found.'}</p>
                <button
                    type="button"
                    onClick={() => navigate(LIST_URL)}
                    className="h-9 rounded-md border px-4 text-sm hover:bg-muted"
                >
                    Back to Departments
                </button>
            </div>
        );
    }

    const set = (k) => (e) => setForm((p) => ({ ...p, [k]: e.target.value }));
    const Icon = ICON_MAP[form.icon] || Users;
    const st = STATUS_STYLES[form.status] || STATUS_STYLES.Inactive;
    // A shared department (from the super admin): its details are read-only here, a company only picks its people
    const detailsLocked = form.manageable === false;

    const handleSubmit = async (e) => {
        e.preventDefault();
        const next = {};
        if (!form.name.trim()) next.name = 'Department name is required.';
        setErrors(next);
        if (Object.keys(next).length) return;

        setIsSaving(true);
        try {
            // A shared department takes only its members from a company (DepartmentRequest)
            await updateDepartment(
                id,
                form.manageable === false
                    ? { user_ids: form.user_ids }
                    : {
                          name: form.name.trim(),
                          description: form.description.trim() || null,
                          status: form.status,
                          icon: form.icon,
                          tone: form.tone,
                          user_ids: form.user_ids,
                      },
            );
            toast.success('Department updated successfully.', ok);
            navigate(LIST_URL);
        } catch (error) {
            if (error.errors) setErrors(Object.fromEntries(Object.entries(error.errors).map(([k, v]) => [k, v[0]])));
            toast.error(error.message, fail);
        } finally {
            setIsSaving(false);
        }
    };

    const handleDelete = async () => {
        setIsDeleting(true);
        try {
            await deleteDepartment(id);
            toast.success('Department deleted successfully.', ok);
            navigate(LIST_URL);
        } catch (error) {
            toast.error(error.message, fail);
            setConfirmDelete(false);
        } finally {
            setIsDeleting(false);
        }
    };

    return (
        <form onSubmit={handleSubmit} className="space-y-5">
            <button
                type="button"
                onClick={() => navigate(LIST_URL)}
                className="inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
            >
                <ArrowLeft className="h-4 w-4" /> Back to Departments
            </button>

            {/* Live preview */}
            <div className="flex items-center gap-4 rounded-2xl border bg-gradient-to-br from-violet-50/70 to-white p-5 shadow-sm">
                <div className={`flex h-16 w-16 shrink-0 items-center justify-center rounded-full ${TONE_STYLES[form.tone] || TONE_STYLES.violet}`}>
                    <Icon className="h-7 w-7" />
                </div>
                <div className="min-w-0 flex-1">
                    <h1 className="truncate text-lg font-bold">{form.name || 'Untitled department'}</h1>
                    {detailsLocked && <p className="truncate text-xs font-medium text-violet-600">Shared · managed by the super admin</p>}
                    <p className="truncate text-sm text-muted-foreground">{form.description || 'No description'}</p>
                </div>
                <div className="hidden items-center gap-2 sm:flex">
                    <span className="inline-flex items-center gap-1.5 rounded-lg bg-muted/60 px-2.5 py-1 text-xs font-medium">
                        <Users className="h-3.5 w-3.5 text-muted-foreground" />
                        {form.user_ids.length} Employees
                    </span>
                    <span className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium ${st.pill}`}>
                        <span className={`h-2 w-2 rounded-full ${st.dot}`} />
                        {form.status}
                    </span>
                </div>
            </div>

            <section className="rounded-xl border bg-card p-5">
                <h2 className="mb-1 text-sm font-semibold">Department details</h2>
                {detailsLocked && (
                    <p className="text-xs text-muted-foreground">
                        A shared department, available to every company. Only the super admin can change its details; you choose which of your
                        people work in it below.
                    </p>
                )}
                <div className="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <Field label="Name" required error={errors.name}>
                        <input className={`${inputCls} disabled:opacity-70`} value={form.name} onChange={set('name')} disabled={detailsLocked} />
                    </Field>
                    <Field label="Status" error={errors.status}>
                        <select className={`${inputCls} disabled:opacity-70`} value={form.status} onChange={set('status')} disabled={detailsLocked}>
                            <option>Active</option>
                            <option>Inactive</option>
                        </select>
                    </Field>
                    <Field label="Description" className="sm:col-span-2" error={errors.description}>
                        <textarea
                            rows={3}
                            className={`${inputCls} h-auto py-2 disabled:opacity-70`}
                            value={form.description}
                            onChange={set('description')}
                            disabled={detailsLocked}
                        />
                    </Field>
                </div>
            </section>

            <DepartmentMembers
                users={users}
                value={form.user_ids}
                onChange={(user_ids) => setForm((p) => ({ ...p, user_ids }))}
                departmentId={form.id}
                isLoading={usersLoading}
                loadError={usersError}
                error={errors.user_ids || Object.entries(errors).find(([k]) => k.startsWith('user_ids.'))?.[1]}
            />

            {can('delete', 'departments') && !detailsLocked && (
                <section className="rounded-xl border border-destructive/30 bg-card p-5">
                    <h2 className="text-sm font-semibold text-destructive">Danger zone</h2>
                    <div className="mt-3 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <p className="text-sm text-muted-foreground">
                            Deleting this department cannot be undone. Set it to Inactive if you only want to hide it.
                        </p>
                        <button
                            type="button"
                            onClick={() => setConfirmDelete(true)}
                            className="h-9 shrink-0 rounded-md border border-destructive/40 px-4 text-sm text-destructive hover:bg-destructive/10"
                        >
                            Delete Department
                        </button>
                    </div>
                </section>
            )}

            <div className="flex justify-end gap-2">
                <button type="button" onClick={() => navigate(LIST_URL)} className="h-9 rounded-md border px-4 text-sm hover:bg-muted">
                    Cancel
                </button>
                <button
                    type="submit"
                    disabled={isSaving}
                    className="h-9 rounded-md bg-violet-600 px-5 text-sm font-medium text-white hover:bg-violet-700 disabled:opacity-60"
                >
                    {isSaving ? 'Updating...' : 'Update'}
                </button>
            </div>

            <AlertDialog open={confirmDelete} onOpenChange={setConfirmDelete}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Delete Department</AlertDialogTitle>
                        <AlertDialogDescription>
                            Are you sure you want to delete {form.name}? This action cannot be undone.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel disabled={isDeleting}>Cancel</AlertDialogCancel>
                        <AlertDialogAction variant="destructive" disabled={isDeleting} onClick={handleDelete}>
                            {isDeleting ? 'Deleting...' : 'Delete'}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </form>
    );
}