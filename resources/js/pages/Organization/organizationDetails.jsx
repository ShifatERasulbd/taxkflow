import { useEffect, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { ArrowLeft, Building2, Crown, Users } from 'lucide-react';
import { toast } from 'sonner';

import { Button } from '@/components/ui/button';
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
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import Preloader from '@/components/Preloader';
import { useAppContext } from '@/context/AppContext';
import { changeOrganizationOwner, fetchOrganizationDetails } from './api';

function Stat({ icon: Icon, label, value }) {
    return (
        <div className="flex items-center gap-4 rounded-2xl border bg-card p-5 shadow-sm">
            <div className="flex h-11 w-11 items-center justify-center rounded-xl bg-blue-50 text-blue-600">
                <Icon className="h-5 w-5" />
            </div>
            <div className="min-w-0">
                <p className="text-xs uppercase tracking-wider text-muted-foreground">{label}</p>
                <p className="truncate text-base font-semibold">{value}</p>
            </div>
        </div>
    );
}

export default function OrganizationDetails() {
    const { id } = useParams();
    const navigate = useNavigate();
    const { setPageTitle } = useAppContext();

    const [org, setOrg] = useState(null);
    const [isLoading, setIsLoading] = useState(true);
    const [error, setError] = useState('');

    const [ownerDialogOpen, setOwnerDialogOpen] = useState(false);
    const [newOwnerId, setNewOwnerId] = useState('');
    const [isSavingOwner, setIsSavingOwner] = useState(false);

    useEffect(() => {
        setPageTitle('Organization Details');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function load() {
            setIsLoading(true);
            setError('');
            try {
                const data = await fetchOrganizationDetails(id);
                if (!ignore) setOrg(data);
            } catch (e) {
                if (!ignore) setError(e.message || 'Failed to load organization.');
            } finally {
                if (!ignore) setIsLoading(false);
            }
        }

        load();
        return () => {
            ignore = true;
        };
    }, [id]);

    const handleChangeOwner = async () => {
        if (!newOwnerId) return;
        setIsSavingOwner(true);
        try {
            await changeOrganizationOwner(id, Number(newOwnerId));
            const fresh = await fetchOrganizationDetails(id);
            setOrg(fresh);
            toast.success('Owner changed successfully.', { style: { color: '#16a34a' } });
            setOwnerDialogOpen(false);
            setNewOwnerId('');
        } catch (e) {
            const message = e.payload?.errors?.owner_id?.[0] || e.message || 'Failed to change owner.';
            toast.error(message, { style: { color: '#dc2626' } });
        } finally {
            setIsSavingOwner(false);
        }
    };

    if (isLoading) {
        return (
            <div className="relative min-h-[calc(100vh-220px)] overflow-hidden rounded-2xl bg-background">
                <Preloader message="Loading Organization..." fullScreen={false} />
            </div>
        );
    }

    if (error || !org) {
        return (
            <div className="space-y-4">
                <p className="text-sm text-destructive">{error || 'Organization not found.'}</p>
                <Button type="button" variant="outline" onClick={() => navigate('/organizations')}>
                    Back to Organizations
                </Button>
            </div>
        );
    }

    const members = org.members || [];
    const headCls = 'h-12 text-sm font-medium text-foreground';

    return (
        <div className="space-y-5">
            <Button type="button" variant="ghost" className="gap-2" onClick={() => navigate('/organizations')}>
                <ArrowLeft className="h-4 w-4" />
                Back to Organizations
            </Button>

            <div className="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-4">
                <Stat icon={Building2} label="Organization" value={org.name} />
                <Stat icon={Users} label="Size" value={org.size || '-'} />
                <Stat icon={Crown} label="Opened by" value={org.owner?.name || '-'} />
                <Stat icon={Users} label="Workers" value={members.length} />
            </div>

            {org.owner && (
                <div className="flex items-center justify-between gap-4 rounded-2xl border bg-card p-5 shadow-sm">
                    <div>
                        <h3 className="text-xs font-semibold uppercase tracking-wider text-muted-foreground">Owner</h3>
                        <p className="mt-2 font-semibold">{org.owner.name}</p>
                        <p className="text-sm text-muted-foreground">{org.owner.email}</p>
                    </div>
                    {org.can_manage && (
                        <Button type="button" variant="outline" onClick={() => setOwnerDialogOpen(true)}>
                            Change Owner
                        </Button>
                    )}
                </div>
            )}

            <div className="space-y-4 rounded-2xl border bg-card p-5 shadow-sm">
                <h3 className="text-sm font-semibold">Workers ({members.length})</h3>

                <div className="overflow-hidden rounded-xl border">
                    <Table>
                        <TableHeader className="bg-blue-50 dark:bg-blue-950/30">
                            <TableRow className="hover:bg-transparent">
                                <TableHead className={`${headCls} w-[100px]`}>SL No.</TableHead>
                                <TableHead className={headCls}>Name</TableHead>
                                <TableHead className={headCls}>Email</TableHead>
                                <TableHead className={headCls}>Access</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {members.length === 0 && (
                                <TableRow>
                                    <TableCell colSpan={4} className="py-8 text-center text-muted-foreground">
                                        No workers in this organization yet.
                                    </TableCell>
                                </TableRow>
                            )}

                            {members.map((m, index) => (
                                <TableRow key={m.id}>
                                    <TableCell className="font-medium">{index + 1}</TableCell>
                                    <TableCell className="font-semibold">
                                        <Link
                                            to={`/organizations/${id}/users/${m.id}`}
                                            title={`Open ${m.name}'s tasks and online time`}
                                            className="text-violet-700 hover:underline"
                                        >
                                            {m.name}
                                        </Link>
                                        {m.id === org.owner_id && (
                                            <span className="ml-2 rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700">
                                                Owner
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell>{m.email || '-'}</TableCell>
                                    <TableCell>
                                        <div className="flex flex-wrap gap-1">
                                            {(m.roles || []).map((r) => (
                                                <span
                                                    key={r.id}
                                                    className="rounded-full bg-blue-50 px-2.5 py-1 text-xs font-medium text-blue-700 dark:bg-blue-950/40 dark:text-blue-300"
                                                >
                                                    {r.name}
                                                </span>
                                            ))}
                                            {(m.roles || []).length === 0 && <span className="text-muted-foreground">No role</span>}
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            </div>

            <AlertDialog open={ownerDialogOpen} onOpenChange={(open) => !isSavingOwner && setOwnerDialogOpen(open)}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Change Owner</AlertDialogTitle>
                        <AlertDialogDescription>
                            Choose a worker to become the new owner of {org.name}. Only the new owner (or a super admin) can edit or delete it afterwards.
                        </AlertDialogDescription>
                    </AlertDialogHeader>

                    <select
                        value={newOwnerId}
                        onChange={(e) => setNewOwnerId(e.target.value)}
                        className="h-11 w-full rounded-xl border bg-background px-3 text-sm"
                    >
                        <option value="">Select a worker</option>
                        {members
                            .filter((m) => m.id !== org.owner_id)
                            .map((m) => (
                                <option key={m.id} value={m.id}>
                                    {m.name} ({m.email})
                                </option>
                            ))}
                    </select>

                    <AlertDialogFooter>
                        <AlertDialogCancel disabled={isSavingOwner}>Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            disabled={!newOwnerId || isSavingOwner}
                            onClick={(e) => {
                                e.preventDefault();
                                handleChangeOwner();
                            }}
                        >
                            {isSavingOwner ? 'Saving...' : 'Change Owner'}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </div>
    );
}