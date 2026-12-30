import { useState } from 'react';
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
import { deleteTask } from '@/pages/Task/Project/api';

/**
 * Asks before deleting `task` ({ id, name, subtasks, recurring }; null = closed), for those who may edit it
 * (`can_edit`). `onDeleted(task)` runs once it is gone; its sub-tasks go with it.
 */
export default function DeleteTaskDialog({ task, onClose, onDeleted }) {
    const [busy, setBusy] = useState(false);
    const subtasks = task?.subtasks?.total ?? 0;

    const confirm = async () => {
        setBusy(true);
        try {
            await deleteTask(task.id);
            toast.success('Task deleted.', { style: { color: '#16a34a' } });
            onDeleted(task);
        } catch (error) {
            toast.error(error.message || 'Failed to delete the task.', { style: { color: '#dc2626' } });
        } finally {
            setBusy(false);
            onClose();
        }
    };

    return (
        <AlertDialog open={Boolean(task)} onOpenChange={(open) => !open && !busy && onClose()}>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>Delete &quot;{task?.name}&quot;?</AlertDialogTitle>
                    <AlertDialogDescription>
                        This can&apos;t be undone.
                        {subtasks > 0 && ` Its ${subtasks} sub-task${subtasks === 1 ? '' : 's'} will be deleted too.`}
                        {task?.recurring && ' Only this copy goes; its repeat schedule stays under Recurring Tasks.'}
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel disabled={busy}>Cancel</AlertDialogCancel>
                    <AlertDialogAction
                        variant="destructive"
                        disabled={busy}
                        onClick={(event) => {
                            event.preventDefault();
                            confirm();
                        }}
                    >
                        {busy ? 'Deleting...' : 'Delete'}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
