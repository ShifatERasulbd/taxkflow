// Task module → Recurring Tasks: the tasks made with "Repeat this task" ticked on Create Task.
// Needs Recurring Tasks → View Own (the ones assigned to or set up by them) or View All (all of them).
import { useCallback, useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { Plus, RefreshCw } from 'lucide-react';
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
import { useAppContext } from '@/context/AppContext';
import CreateRecurringForm from '@/components/task/recurringTask/CreateRecurringForm';
import RecurringTable from '@/components/task/recurringTask/RecurringTable';
import StatCards from '@/components/task/recurringTask/StatCards';
import StayOnSchedule from '@/components/task/recurringTask/StayOnSchedule';
import { fmtDate } from '@/components/task/projects/constants';
import { deleteRecurringTask, fetchRecurringTasks, updateRecurringTaskStatus } from '@/pages/Task/Project/api';

const ok = { style: { color: '#16a34a' } };
const bad = { style: { color: '#dc2626' } };

/** Router state for Create Task with "Repeat this task" ticked, coming back here afterwards */
const CREATE_STATE = { prefill: { repeat: true }, returnTo: '/task/recurring-tasks' };

export default function RecurringTasks() {
    const { setPageTitle, canOpen } = useAppContext();
    // Recurring tasks are made on Create Task ("Repeat this task"), so the create shortcuts need that page
    const canCreate = canOpen('/task/tasks/add');
    const [tasks, setTasks] = useState([]);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [busyId, setBusyId] = useState(null);
    const [pendingDelete, setPendingDelete] = useState(null);

    useEffect(() => {
        setPageTitle('Recurring Tasks');
    }, [setPageTitle]);

    const load = useCallback(() => {
        setError('');
        return fetchRecurringTasks()
            .then(setTasks)
            .catch((e) => setError(e.message || 'Failed to load the recurring tasks.'))
            .finally(() => setLoading(false));
    }, []);

    useEffect(() => {
        load();
    }, [load]);

    const replace = (row) => setTasks((prev) => prev.map((t) => (t.id === row.id ? row : t)));

    const handleToggleStatus = async (task) => {
        const pausing = task.status === 'active';
        setBusyId(task.id);
        try {
            const row = await updateRecurringTaskStatus(task.id, pausing ? 'paused' : 'active');
            replace(row);
            if (pausing) toast.success(`${task.name} paused. No new copies until you resume it.`, ok);
            else if (row.status === 'completed') toast.success(`${task.name} has passed its end date, so it is now completed.`, ok);
            else toast.success(`${task.name} resumed. The next copy is added on ${fmtDate(row.next_start)}.`, ok);
        } catch (e) {
            toast.error(e.message || 'Failed to update the recurring task.', bad);
        } finally {
            setBusyId(null);
        }
    };

    const handleConfirmDelete = async () => {
        const task = pendingDelete;
        if (!task) return;
        setBusyId(task.id);
        try {
            await deleteRecurringTask(task.id);
            setTasks((prev) => prev.filter((t) => t.id !== task.id));
            toast.success('Recurring task deleted.', ok);
            setPendingDelete(null);
        } catch (e) {
            toast.error(e.message || 'Failed to delete the recurring task.', bad);
        } finally {
            setBusyId(null);
        }
    };

    return (
        <div className="space-y-5">
            <div className="flex flex-wrap items-center justify-between gap-4">
                <div className="flex items-center gap-4">
                    <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-violet-600 text-white">
                        <RefreshCw className="h-5 w-5" />
                    </div>
                    <div>
                        <h1 className="text-xl font-bold">Recurring Tasks</h1>
                        <p className="text-sm text-muted-foreground">Automate your routine tasks and stay on track.</p>
                    </div>
                </div>
                {canCreate && (
                    <Link
                        to="/task/tasks/add"
                        state={CREATE_STATE}
                        className="inline-flex h-10 items-center gap-2 rounded-xl bg-violet-600 px-4 text-sm font-semibold text-white hover:bg-violet-700"
                    >
                        <Plus className="h-4 w-4" />
                        Create Recurring Task
                    </Link>
                )}
            </div>

            {error && (
                <p className="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
                    {error}{' '}
                    <button type="button" onClick={load} className="font-semibold underline">
                        Try again
                    </button>
                </p>
            )}

            <StatCards tasks={tasks} loading={loading} />

            <div className="grid grid-cols-1 items-start gap-5 xl:grid-cols-[1fr_340px]">
                <RecurringTable
                    tasks={tasks}
                    loading={loading}
                    busyId={busyId}
                    onToggleStatus={handleToggleStatus}
                    onDelete={setPendingDelete}
                    emptyText={
                        error
                            ? 'The recurring tasks could not be loaded.'
                            : 'No recurring tasks yet. Tick “Repeat this task” on Create Task to add one.'
                    }
                />
                <div className="space-y-5">
                    {canCreate && <CreateRecurringForm />}
                    <StayOnSchedule />
                </div>
            </div>

            <AlertDialog open={Boolean(pendingDelete)} onOpenChange={(open) => !open && busyId === null && setPendingDelete(null)}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Delete Recurring Task</AlertDialogTitle>
                        <AlertDialogDescription>
                            Delete {pendingDelete?.name}? No new copies will be added. The {pendingDelete?.copies ?? 0}{' '}
                            {pendingDelete?.copies === 1 ? 'copy' : 'copies'} already made stay on My Tasks and the Calendar.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel disabled={busyId !== null}>Cancel</AlertDialogCancel>
                        <AlertDialogAction variant="destructive" disabled={busyId !== null} onClick={handleConfirmDelete}>
                            {busyId !== null ? 'Deleting...' : 'Delete'}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </div>
    );
}
