// resources/js/pages/user-access/DepartmentForm.jsx
import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { ArrowLeft } from 'lucide-react';
import { toast } from 'sonner';

import DepartmentMembers from '@/components/department/DepartmentMembers';
import { useAppContext } from '@/context/AppContext';
import { createDepartment, fetchAssignableUsers } from './departmentApi';

const EMPTY = { name: '', description: '', status: 'Active', icon: 'users', tone: 'violet', user_ids: [] };
const LIST_URL = '/departments';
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

export default function DepartmentForm() {
    const navigate = useNavigate();
    const { setPageTitle } = useAppContext();

    const [form, setForm] = useState(EMPTY);
    const [errors, setErrors] = useState({});
    const [isSaving, setIsSaving] = useState(false);
    const [users, setUsers] = useState([]);
    const [usersLoading, setUsersLoading] = useState(true);
    const [usersError, setUsersError] = useState('');

    useEffect(() => {
        setPageTitle('Add Department');
    }, [setPageTitle]);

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

    const set = (k) => (e) => setForm((p) => ({ ...p, [k]: e.target.value }));

    const handleSubmit = async (e) => {
        e.preventDefault();
        const next = {};
        if (!form.name.trim()) next.name = 'Department name is required.';
        setErrors(next);
        if (Object.keys(next).length) return;

        setIsSaving(true);
        try {
            await createDepartment({
                ...form,
                name: form.name.trim(),
                description: form.description.trim() || null,
            });
            toast.success('Department created successfully.', { style: { color: '#16a34a' } });
            navigate(LIST_URL);
        } catch (error) {
            if (error.errors) setErrors(Object.fromEntries(Object.entries(error.errors).map(([k, v]) => [k, v[0]])));
            toast.error(error.message, { style: { color: '#dc2626' } });
        } finally {
            setIsSaving(false);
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

            <section className="rounded-xl border bg-card p-5">
                <h2 className="mb-4 text-sm font-semibold">Department details</h2>
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <Field label="Name" required error={errors.name}>
                        <input className={inputCls} value={form.name} onChange={set('name')} />
                    </Field>
                    <Field label="Status" error={errors.status}>
                        <select className={inputCls} value={form.status} onChange={set('status')}>
                            <option>Active</option>
                            <option>Inactive</option>
                        </select>
                    </Field>
                    <Field label="Description" className="sm:col-span-2" error={errors.description}>
                        <textarea rows={3} className={`${inputCls} h-auto py-2`} value={form.description} onChange={set('description')} />
                    </Field>
                </div>
            </section>

            <DepartmentMembers
                users={users}
                value={form.user_ids}
                onChange={(user_ids) => setForm((p) => ({ ...p, user_ids }))}
                isLoading={usersLoading}
                loadError={usersError}
                error={errors.user_ids || Object.entries(errors).find(([k]) => k.startsWith('user_ids.'))?.[1]}
            />

            <div className="flex justify-end gap-2">
                <button
                    type="button"
                    onClick={() => navigate(LIST_URL)}
                    className="h-9 rounded-md border px-4 text-sm hover:bg-muted"
                >
                    Cancel
                </button>
                <button
                    type="submit"
                    disabled={isSaving}
                    className="h-9 rounded-md bg-violet-600 px-5 text-sm font-medium text-white hover:bg-violet-700 disabled:opacity-60"
                >
                    {isSaving ? 'Creating...' : 'Create'}
                </button>
            </div>
        </form>
    );
}
