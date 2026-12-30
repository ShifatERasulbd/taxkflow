import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { toast } from 'sonner';

import { ProjectsTable } from '@/components/task/projects';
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
import { deleteProject, fetchProjects, forceDeleteProject, restoreProject } from './api';

const PAGE_SIZE = 10;
const EMPTY_META = { current_page: 1, last_page: 1, total: 0, from: null, to: null };

const ok = (message) => toast.success(message, { style: { color: '#16a34a' } });
const fail = (message) => toast.error(message, { style: { color: '#dc2626' } });

export default function Projects() {
    const navigate = useNavigate();
    const { setPageTitle, can, isSuperAdmin } = useAppContext();

    const [projects, setProjects] = useState([]);
    const [meta, setMeta] = useState(EMPTY_META);
    const [search, setSearch] = useState('');
    const [query, setQuery] = useState('');
    const [status, setStatus] = useState('');
    const [page, setPage] = useState(1);
    const [showDeleted, setShowDeleted] = useState(false);
    const [reloadKey, setReloadKey] = useState(0);
    const [isLoading, setIsLoading] = useState(true);
    const [errorMessage, setErrorMessage] = useState('');
    const [busyId, setBusyId] = useState(null);
    // { project, permanent } while the confirm dialog is open
    const [pendingDelete, setPendingDelete] = useState(null);

    useEffect(() => {
        setPageTitle(showDeleted ? 'Deleted Projects' : 'All Projects');
    }, [setPageTitle, showDeleted]);

    // Search the server once typing pauses
    useEffect(() => {
        const t = setTimeout(() => {
            setQuery(search.trim());
            setPage(1);
        }, 300);
        return () => clearTimeout(t);
    }, [search]);

    useEffect(() => {
        let ignore = false;
        setIsLoading(true);
        setErrorMessage('');

        fetchProjects({ search: query, status, page, per_page: PAGE_SIZE, trashed: showDeleted })
            .then((res) => {
                if (ignore) return;
                // The last row of the last page was removed: step back a page
                if (res.data?.length === 0 && res.current_page > 1 && res.current_page > res.last_page) {
                    setPage(res.last_page);
                    return;
                }
                setProjects(res.data ?? []);
                setMeta({ current_page: res.current_page, last_page: res.last_page, total: res.total, from: res.from, to: res.to });
            })
            .catch((e) => !ignore && setErrorMessage(e.message || 'Failed to load Projects.'))
            .finally(() => !ignore && setIsLoading(false));

        return () => {
            ignore = true;
        };
    }, [query, status, page, showDeleted, reloadKey]);

    const reload = () => setReloadKey((k) => k + 1);

    const handleRestore = async (project) => {
        setBusyId(project.id);
        try {
            await restoreProject(project.id);
            ok(`${project.name} restored successfully.`);
            reload();
        } catch (e) {
            fail(e.message || 'Failed to restore Project.');
        } finally {
            setBusyId(null);
        }
    };

    const handleConfirmDelete = async () => {
        if (!pendingDelete) return;
        const { project, permanent } = pendingDelete;
        setBusyId(project.id);
        try {
            if (permanent) await forceDeleteProject(project.id);
            else await deleteProject(project.id);
            ok(permanent ? 'Project permanently deleted.' : 'Project deleted successfully.');
            reload();
        } catch (e) {
            fail(e.message || 'Failed to delete Project.');
        } finally {
            setBusyId(null);
            setPendingDelete(null);
        }
    };

    const toggleDeleted = () => {
        setShowDeleted((v) => !v);
        setPage(1);
    };

    return (
        <div className="space-y-5">
            {errorMessage && <p className="text-sm text-destructive">{errorMessage}</p>}

            <ProjectsTable
                projects={projects}
                meta={meta}
                search={search}
                onSearch={setSearch}
                onPlan={(id) => navigate(`/projects/${id}/planning`)}
                status={status}
                onStatus={(v) => {
                    setStatus(v);
                    setPage(1);
                }}
                onPage={setPage}
                onAdd={can('create', 'projects') ? () => navigate('/task/projects/add') : undefined}
                onEdit={can('update', 'projects') ? (id) => navigate(`/task/projects/${id}/edit`) : undefined}
                onRequestDelete={can('delete', 'projects') ? (project) => setPendingDelete({ project, permanent: false }) : undefined}
                onToggleDeleted={isSuperAdmin ? toggleDeleted : undefined}
                onRestore={handleRestore}
                onRequestForceDelete={(project) => setPendingDelete({ project, permanent: true })}
                busyId={busyId}
                isLoading={isLoading}
                isShowingDeleted={showDeleted}
            />

            <AlertDialog open={Boolean(pendingDelete)} onOpenChange={(open) => !open && busyId === null && setPendingDelete(null)}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>{pendingDelete?.permanent ? 'Delete Project Permanently' : 'Delete Project'}</AlertDialogTitle>
                        <AlertDialogDescription>
                            {pendingDelete?.permanent ? (
                                <>Permanently delete {pendingDelete.project.name}? This cannot be undone.</>
                            ) : (
                                <>
                                    Are you sure you want to delete {pendingDelete?.project.name}? A super admin can restore it from
                                    Deleted Projects.
                                </>
                            )}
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
