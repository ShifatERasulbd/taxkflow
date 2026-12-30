// resources/js/pages/user-access/Departments.jsx
import { useEffect, useMemo, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import {
    ArrowRight, BarChart3, Check, ChevronLeft, ChevronRight, Filter, Laptop, Megaphone,
    MoreHorizontal, Pause, Plus, Search, Settings, Tag, Users,
} from 'lucide-react';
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
import Preloader from '@/components/Preloader';
import { useAppContext } from '@/context/AppContext';
import { deleteDepartment, fetchDepartments, updateDepartmentStatus } from './departmentApi';

const LIST_URL = '/departments';
const PAGE_SIZE = 6;
const STATUS_FILTERS = ['All', 'Active', 'Inactive'];
const ok = { style: { color: '#16a34a' } };
const fail = { style: { color: '#dc2626' } };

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

function StatCards({ departments }) {
    const active = departments.filter((d) => d.status === 'Active').length;
    const employees = departments.reduce((s, d) => s + (Number(d.employees) || 0), 0);

    const cards = [
        { label: 'Total Departments', value: departments.length, icon: Users, box: 'bg-violet-100 text-violet-600', bg: 'from-violet-50/70' },
        { label: 'Total Employees', value: employees, icon: Users, box: 'bg-blue-100 text-blue-600', bg: 'from-blue-50/70' },
        { label: 'Active Departments', value: active, icon: Check, box: 'bg-emerald-100 text-emerald-600', bg: 'from-emerald-50/70' },
        { label: 'Inactive Departments', value: departments.length - active, icon: Pause, box: 'bg-orange-100 text-orange-500', bg: 'from-orange-50/70' },
    ];

    return (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            {cards.map(({ label, value, icon: Icon, box, bg }) => (
                <div key={label} className={`flex items-center gap-4 rounded-2xl border bg-gradient-to-br ${bg} to-white p-4 shadow-sm`}>
                    <div className={`flex h-12 w-12 shrink-0 items-center justify-center rounded-full ${box}`}>
                        <Icon className="h-5 w-5" />
                    </div>
                    <div className="min-w-0">
                        <p className="truncate text-xs font-medium">{label}</p>
                        <p className="mt-1 text-2xl font-bold leading-none">{value}</p>
                    </div>
                </div>
            ))}
        </div>
    );
}

function DepartmentCard({ department: d, busy, showCompany = false, onView, onEdit, onToggleStatus, onDelete }) {
    const [open, setOpen] = useState(false);
    const Icon = ICON_MAP[d.icon] || Users;
    const st = STATUS_STYLES[d.status] || STATUS_STYLES.Inactive;
    const hasMenu = onEdit || onToggleStatus || onDelete;

    return (
        <div className={`relative rounded-2xl border bg-card p-4 shadow-sm ${busy ? 'opacity-60' : ''}`}>
            {hasMenu && (
                <>
                    <button
                        type="button"
                        onClick={() => setOpen((o) => !o)}
                        className="absolute right-3 top-3 rounded-lg border p-1.5 hover:bg-muted"
                    >
                        <MoreHorizontal className="h-4 w-4" />
                    </button>
                    {open && (
                        <div className="absolute right-3 top-11 z-20 w-40 rounded-lg border bg-popover p-1 shadow-md">
                            {onEdit && (
                                <button type="button" onClick={() => { setOpen(false); onEdit(d); }} className="block w-full rounded-md px-3 py-1.5 text-left text-sm hover:bg-muted">
                                    Edit
                                </button>
                            )}
                            {onToggleStatus && (
                                <button type="button" onClick={() => { setOpen(false); onToggleStatus(d); }} className="block w-full rounded-md px-3 py-1.5 text-left text-sm hover:bg-muted">
                                    {d.status === 'Active' ? 'Mark inactive' : 'Mark active'}
                                </button>
                            )}
                            {onDelete && (
                                <button type="button" onClick={() => { setOpen(false); onDelete(d); }} className="block w-full rounded-md px-3 py-1.5 text-left text-sm text-destructive hover:bg-destructive/10">
                                    Delete
                                </button>
                            )}
                        </div>
                    )}
                </>
            )}

            <div className="flex items-center gap-4 pr-10">
                <div className={`flex h-16 w-16 shrink-0 items-center justify-center rounded-full ${TONE_STYLES[d.tone] || TONE_STYLES.violet}`}>
                    <Icon className="h-7 w-7" />
                </div>
                <div className="min-w-0">
                    <h3 className="truncate text-base font-semibold">{d.name}</h3>
                    {/* Super admin: whose department it is. Anyone else: which ones are shared (made by the super admin) */}
                    {showCompany ? (
                        <p className="truncate text-xs font-medium text-violet-600">{d.organization?.name ?? 'Shared with every company'}</p>
                    ) : (
                        !d.organization_id && <p className="truncate text-xs font-medium text-violet-600">Shared · managed by the super admin</p>
                    )}
                    <p className="truncate text-sm text-muted-foreground">{d.description || 'No description'}</p>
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

export default function Departments() {
    const navigate = useNavigate();
    const { setPageTitle, can, isSuperAdmin } = useAppContext();

    const [departments, setDepartments] = useState([]);
    const [isLoading, setIsLoading] = useState(true);
    const [errorMessage, setErrorMessage] = useState('');
    const [search, setSearch] = useState('');
    const [status, setStatus] = useState('All');
    const [filterOpen, setFilterOpen] = useState(false);
    const [page, setPage] = useState(1);
    const [busyId, setBusyId] = useState(null);
    const [toDelete, setToDelete] = useState(null);

    useEffect(() => {
        setPageTitle('Departments');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;
        (async () => {
            setIsLoading(true);
            setErrorMessage('');
            try {
                const data = await fetchDepartments();
                if (!ignore) setDepartments(data);
            } catch (error) {
                if (!ignore) setErrorMessage(error.message || 'Failed to load departments.');
            } finally {
                if (!ignore) setIsLoading(false);
            }
        })();
        return () => {
            ignore = true;
        };
    }, []);

    const filtered = useMemo(() => {
        const q = search.trim().toLowerCase();
        return departments.filter(
            (d) =>
                (status === 'All' || d.status === status) &&
                (!q || d.name.toLowerCase().includes(q) || (d.description || '').toLowerCase().includes(q)),
        );
    }, [departments, search, status]);

    const pages = Math.max(1, Math.ceil(filtered.length / PAGE_SIZE));
    const current = Math.min(page, pages);
    const rows = filtered.slice((current - 1) * PAGE_SIZE, current * PAGE_SIZE);
    const from = filtered.length === 0 ? 0 : (current - 1) * PAGE_SIZE + 1;
    const to = Math.min(current * PAGE_SIZE, filtered.length);

    const handleToggleStatus = async (d) => {
        const next = d.status === 'Active' ? 'Inactive' : 'Active';
        setBusyId(d.id);
        try {
            const updated = await updateDepartmentStatus(d.id, next);
            setDepartments((prev) => prev.map((x) => (x.id === d.id ? updated : x)));
            toast.success(`Department marked ${next.toLowerCase()}.`, ok);
        } catch (error) {
            toast.error(error.message, fail);
        } finally {
            setBusyId(null);
        }
    };

    const handleDelete = async () => {
        if (!toDelete) return;
        const id = toDelete.id;
        setBusyId(id);
        try {
            await deleteDepartment(id);
            setDepartments((prev) => prev.filter((d) => d.id !== id));
            toast.success('Department deleted successfully.', ok);
        } catch (error) {
            toast.error(error.message, fail);
        } finally {
            setBusyId(null);
            setToDelete(null);
        }
    };

    if (isLoading) {
        return (
            <div className="relative min-h-[calc(100vh-220px)] overflow-hidden rounded-2xl bg-background">
                <Preloader message="Loading Departments..." fullScreen={false} />
            </div>
        );
    }

    return (
        <div className="space-y-5">
            {errorMessage && <p className="text-sm text-destructive">{errorMessage}</p>}

            {/* Header */}
            <div className="flex items-center justify-between gap-4">
                <div className="flex items-center gap-4">
                    <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-violet-600 text-white">
                        <Users className="h-5 w-5" />
                    </div>
                    <div>
                        <h1 className="text-xl font-bold">Departments</h1>
                        <p className="text-sm text-muted-foreground">Manage departments and organize your team structure.</p>
                    </div>
                </div>
                {can('create', 'departments') && (
                    <button
                        type="button"
                        onClick={() => navigate(`${LIST_URL}/add`)}
                        className="inline-flex h-10 items-center gap-2 rounded-xl bg-violet-600 px-4 text-sm font-semibold text-white hover:bg-violet-700"
                    >
                        <Plus className="h-4 w-4" />
                        Add Department
                    </button>
                )}
            </div>

            <StatCards departments={departments} />

            {/* Search + filter */}
            <div className="flex items-center gap-3">
                <div className="relative flex-1">
                    <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                    <input
                        value={search}
                        onChange={(e) => {
                            setSearch(e.target.value);
                            setPage(1);
                        }}
                        placeholder="Search departments..."
                        className="h-10 w-full rounded-xl border bg-background pl-9 pr-3 text-sm outline-none focus:ring-2 focus:ring-ring"
                    />
                </div>
                <div className="relative">
                    <button
                        type="button"
                        onClick={() => setFilterOpen((o) => !o)}
                        className="inline-flex h-10 items-center gap-2 rounded-xl border bg-background px-4 text-sm font-medium hover:bg-muted"
                    >
                        <Filter className="h-4 w-4" />
                        {status === 'All' ? 'Filter' : status}
                    </button>
                    {filterOpen && (
                        <div className="absolute right-0 z-20 mt-1 w-36 rounded-lg border bg-popover p-1 shadow-md">
                            {STATUS_FILTERS.map((s) => (
                                <button
                                    key={s}
                                    type="button"
                                    onClick={() => {
                                        setStatus(s);
                                        setPage(1);
                                        setFilterOpen(false);
                                    }}
                                    className={`block w-full rounded-md px-3 py-1.5 text-left text-sm hover:bg-muted ${
                                        status === s ? 'font-semibold text-primary' : ''
                                    }`}
                                >
                                    {s}
                                </button>
                            ))}
                        </div>
                    )}
                </div>
            </div>

            {/* Cards */}
            {rows.length === 0 ? (
                <div className="rounded-2xl border bg-card py-14 text-center text-sm text-muted-foreground">No departments found.</div>
            ) : (
                <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                    {rows.map((d) => {
                        // A shared department's details are the super admin's (manageable: from DepartmentController)
                        const manageable = d.manageable !== false;
                        return (
                            <DepartmentCard
                                key={d.id}
                                department={d}
                                busy={busyId === d.id}
                                showCompany={isSuperAdmin}
                                onView={(dep) => navigate(`${LIST_URL}/${dep.id}/edit`)}
                                onEdit={manageable && can('update', 'departments') ? (dep) => navigate(`${LIST_URL}/${dep.id}/edit`) : null}
                                onToggleStatus={manageable && can('update', 'departments') ? handleToggleStatus : null}
                                onDelete={manageable && can('delete', 'departments') ? setToDelete : null}
                            />
                        );
                    })}
                </div>
            )}

            {/* Pagination */}
            <div className="flex items-center justify-between text-sm">
                <span className="font-medium">
                    Showing {from}-{to} of {filtered.length} departments
                </span>
                <div className="flex items-center gap-1">
                    <button
                        type="button"
                        disabled={current === 1}
                        onClick={() => setPage(current - 1)}
                        className="flex h-8 w-8 items-center justify-center rounded-lg border hover:bg-muted disabled:opacity-40"
                    >
                        <ChevronLeft className="h-4 w-4" />
                    </button>
                    {Array.from({ length: pages }, (_, i) => i + 1).map((n) => (
                        <button
                            key={n}
                            type="button"
                            onClick={() => setPage(n)}
                            className={`flex h-8 w-8 items-center justify-center rounded-lg border text-sm ${
                                n === current ? 'border-violet-600 bg-violet-600 text-white' : 'hover:bg-muted'
                            }`}
                        >
                            {n}
                        </button>
                    ))}
                    <button
                        type="button"
                        disabled={current === pages}
                        onClick={() => setPage(current + 1)}
                        className="flex h-8 w-8 items-center justify-center rounded-lg border hover:bg-muted disabled:opacity-40"
                    >
                        <ChevronRight className="h-4 w-4" />
                    </button>
                </div>
            </div>

            {/* Delete confirm */}
            <AlertDialog open={!!toDelete} onOpenChange={(open) => !open && setToDelete(null)}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Delete Department</AlertDialogTitle>
                        <AlertDialogDescription>
                            Are you sure you want to delete {toDelete?.name}? This action cannot be undone. Set it to Inactive instead if you only
                            want to hide it.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel disabled={busyId !== null}>Cancel</AlertDialogCancel>
                        <AlertDialogAction variant="destructive" disabled={busyId !== null} onClick={handleDelete}>
                            {busyId === null ? 'Delete' : 'Deleting...'}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </div>
    );
}