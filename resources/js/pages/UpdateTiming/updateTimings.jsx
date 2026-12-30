import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { toast } from 'sonner';

import { useAppContext } from '@/context/AppContext';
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
import UpdateTimingTable from '@/components/updateTiming/table';
import Preloader from '@/components/Preloader';

import { deleteUpdateTiming, fetchUpdateTimings } from './api';

export default function UpdateTimings() {
    const navigate = useNavigate();
    const { setPageTitle, isSuperAdmin, can } = useAppContext();
    const [updateTimings, setUpdateTimings] = useState([]);
    const [isLoading, setIsLoading] = useState(true);
    const [errorMessage, setErrorMessage] = useState('');
    const [deletingId, setDeletingId] = useState(null);
    const [rowToDelete, setRowToDelete] = useState(null);

    useEffect(() => {
        setPageTitle('Update Timing');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function load() {
            setIsLoading(true);
            setErrorMessage('');

            try {
                const data = await fetchUpdateTimings();
                if (!ignore) setUpdateTimings(data);
            } catch (error) {
                if (!ignore) setErrorMessage(error.message || 'Failed to load update timings.');
            } finally {
                if (!ignore) setIsLoading(false);
            }
        }

        load();

        return () => {
            ignore = true;
        };
    }, []);

    const handleConfirmDelete = async () => {
        if (!rowToDelete) return;

        const id = rowToDelete.id;
        setDeletingId(id);
        setErrorMessage('');

        try {
            await deleteUpdateTiming(id);
            setUpdateTimings((previous) => previous.filter((row) => row.id !== id));
            toast.success('Update timing deleted successfully.', { style: { color: '#16a34a' } });
            setRowToDelete(null);
        } catch (error) {
            const message = error.message || 'Failed to delete update timing.';
            setErrorMessage(message);
            toast.error(message, { style: { color: '#dc2626' } });
        } finally {
            setDeletingId(null);
        }
    };

    if (isLoading) {
        return (
            <div className="relative min-h-[calc(100vh-220px)] overflow-hidden rounded-2xl bg-background">
                <Preloader message="Loading Update Timings..." fullScreen={false} />
            </div>
        );
    }

    return (
        <div className="space-y-5">
            {errorMessage && <p className="text-sm text-destructive">{errorMessage}</p>}

            <p className="text-sm text-muted-foreground">
                While online, everyone in {isSuperAdmin ? 'each organization' : 'your company'} is asked for a work update this often
                (the company owner excepted), and each update is saved. See them on My Team by opening a person.
                {isSuperAdmin && ' The default applies to organizations without their own.'}
            </p>

            <UpdateTimingTable
                updateTimings={updateTimings}
                deletingId={deletingId}
                showOrganization={isSuperAdmin}
                // One timing per company: a company that has its own edits it (a super admin adds one per organization)
                canAdd={can('create', 'update-timings') && (isSuperAdmin || updateTimings.length === 0)}
                canEdit={can('update', 'update-timings')}
                canDelete={can('delete', 'update-timings')}
                onAdd={() => navigate('/update-timings/add')}
                onEdit={(id) => navigate(`/update-timings/${id}/edit`)}
                onRequestDelete={setRowToDelete}
            />

            <AlertDialog open={Boolean(rowToDelete)} onOpenChange={(open) => !open && setRowToDelete(null)}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Delete Update Timing</AlertDialogTitle>
                        <AlertDialogDescription>
                            Are you sure you want to delete the update interval "{rowToDelete?.updateInterval}"? This action cannot be undone.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel disabled={deletingId !== null}>Cancel</AlertDialogCancel>
                        <AlertDialogAction variant="destructive" disabled={deletingId !== null} onClick={handleConfirmDelete}>
                            {deletingId !== null ? 'Deleting...' : 'Delete'}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </div>
    );
}
