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
import OrganizationTable from '@/components/organization/table';
import Preloader from '@/components/Preloader';

import { deleteOrganization, fetchOrganizations } from './api';

export default function Organizations() {
    const navigate = useNavigate();
    const { setPageTitle, can, isSuperAdmin, user: authUser } = useAppContext();
    const [organizations, setOrganizations] = useState([]);
    const [isLoading, setIsLoading] = useState(true);
    const [errorMessage, setErrorMessage] = useState('');
    const [deletingId, setDeletingId] = useState(null);
    const [orgToDelete, setOrgToDelete] = useState(null);
    const canCreate = can('create', 'organizations');
    const canUpdate = can('update', 'organizations');
    const canDelete = can('delete', 'organizations');

    useEffect(() => {
        setPageTitle('Organizations');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function load() {
            setIsLoading(true);
            setErrorMessage('');

            try {
                const data = await fetchOrganizations();
                if (!ignore) setOrganizations(Array.isArray(data) ? data : []);
            } catch (error) {
                if (!ignore) setErrorMessage(error.message || 'Failed to load organizations.');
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
        if (!orgToDelete) return;

        const id = orgToDelete.id;
        setDeletingId(id);
        setErrorMessage('');

        try {
            await deleteOrganization(id);
            setOrganizations((previous) => previous.filter((org) => org.id !== id));
            toast.success('Organization deleted successfully.', { style: { color: '#16a34a' } });
            setOrgToDelete(null);
        } catch (error) {
            const message = error.message || 'Failed to delete organization.';
            setErrorMessage(message);
            toast.error(message, { style: { color: '#dc2626' } });
        } finally {
            setDeletingId(null);
        }
    };

    if (isLoading) {
        return (
            <div className="relative min-h-[calc(100vh-220px)] overflow-hidden rounded-2xl bg-background">
                <Preloader message="Loading Organizations..." fullScreen={false} />
            </div>
        );
    }

    return (
        <div className="space-y-5">
            {errorMessage && <p className="text-sm text-destructive">{errorMessage}</p>}

            <OrganizationTable
                organizations={organizations}
                isLoading={isLoading}
                deletingId={deletingId}
                onView={(id) => navigate(`/organizations/${id}`)}
                onAdd={() => navigate('/organizations/add')}
                onEdit={(id) => navigate(`/organizations/${id}/edit`)}
                onRequestDelete={setOrgToDelete}
                canCreate={canCreate}
                canUpdate={canUpdate}
                canDelete={canDelete}
                isSuperAdmin={isSuperAdmin}
                currentUserId={authUser?.id ?? null}
            />

            <AlertDialog open={Boolean(orgToDelete)} onOpenChange={(open) => !open && setOrgToDelete(null)}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Delete Organization</AlertDialogTitle>
                        <AlertDialogDescription>
                            Are you sure you want to delete {orgToDelete?.name}? This action cannot be undone.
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