import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { ChevronLeft, ChevronRight, Pencil, Plus, Search, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

const PAGE_SIZE = 10;

function IconAction({ label, tip, onClick, disabled, children }) {
    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <Button
                    variant="ghost"
                    size="icon"
                    className="h-8 w-8 rounded-lg hover:bg-blue-50 hover:text-blue-600"
                    aria-label={label}
                    onClick={onClick}
                    disabled={disabled}
                >
                    {children}
                </Button>
            </TooltipTrigger>
            <TooltipContent side="bottom">
                <p>{tip}</p>
            </TooltipContent>
        </Tooltip>
    );
}

export function RoleTable({
    roles = [],
    onAdd,
    onEdit,
    onRequestDelete,
    deletingId = null,
    isLoading = false,
    canCreate = false,
    canUpdate = false,
    canDelete = false,
    // Super admin: every company's roles, so say whose each one is
    showCompany = false,
}) {
    const showActionColumn = canUpdate || canDelete;
    const colSpan = 5 + (showActionColumn ? 1 : 0) + (showCompany ? 1 : 0);

    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);

    const filtered = roles.filter((r) => {
        const q = search.toLowerCase();
        return (
            r.name?.toLowerCase().includes(q) ||
            r.organization?.name?.toLowerCase().includes(q) ||
            r.department?.name?.toLowerCase().includes(q) ||
            (r.permissions || []).some((p) => p.name?.toLowerCase().includes(q))
        );
    });

    useEffect(() => {
        setPage(1);
    }, [search]);

    const totalPages = Math.max(1, Math.ceil(filtered.length / PAGE_SIZE));
    const currentPage = Math.min(page, totalPages);
    const offset = (currentPage - 1) * PAGE_SIZE;
    const pagedRows = filtered.slice(offset, offset + PAGE_SIZE);
    const showingFrom = filtered.length === 0 ? 0 : offset + 1;
    const showingTo = Math.min(offset + PAGE_SIZE, filtered.length);

    const headCls = 'h-12 text-sm font-medium text-foreground';

    return (
        <TooltipProvider>
            <div className="space-y-4 rounded-2xl border bg-card p-5 shadow-sm">
                {/* Search + add */}
                <div className="flex items-center gap-3">
                    <div className="relative min-w-0 flex-1">
                        <Search className="absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-blue-600" />
                        <Input
                            placeholder="Search roles..."
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            className="h-11 w-full rounded-full bg-blue-50/40 pl-11 shadow-sm"
                        />
                    </div>
                    {canCreate && (
                        <Button className="h-11 shrink-0 gap-2 rounded-xl bg-indigo-600 px-5 text-white hover:bg-indigo-700" onClick={onAdd}>
                            <Plus />
                            Add Role
                        </Button>
                    )}
                </div>

                {/* Table */}
                <div className="overflow-hidden rounded-xl border">
                    <Table>
                        <TableHeader className="bg-blue-50 dark:bg-blue-950/30">
                            <TableRow className="hover:bg-transparent">
                                <TableHead className={`${headCls} w-[100px]`}>SL No.</TableHead>
                                <TableHead className={headCls}>Name</TableHead>
                                {showCompany && <TableHead className={headCls}>Company</TableHead>}
                                <TableHead className={headCls}>Department</TableHead>
                                <TableHead className={`${headCls} w-[90px]`}>Users</TableHead>
                                <TableHead className={headCls}>Permissions</TableHead>
                                {showActionColumn && <TableHead className={`${headCls} w-[160px]`}>Action</TableHead>}
                            </TableRow>
                        </TableHeader>

                        <TableBody>
                            {isLoading && (
                                <TableRow>
                                    <TableCell colSpan={colSpan} className="py-8 text-center text-muted-foreground">
                                        Loading roles...
                                    </TableCell>
                                </TableRow>
                            )}

                            {!isLoading && roles.length === 0 && (
                                <TableRow>
                                    <TableCell colSpan={colSpan} className="py-8 text-center text-muted-foreground">
                                        No roles found.
                                    </TableCell>
                                </TableRow>
                            )}

                            {!isLoading && filtered.length === 0 && roles.length > 0 && (
                                <TableRow>
                                    <TableCell colSpan={colSpan} className="py-8 text-center text-muted-foreground">
                                        No roles match your search.
                                    </TableCell>
                                </TableRow>
                            )}

                            {!isLoading &&
                                pagedRows.map((role, index) => (
                                    <TableRow key={role.id}>
                                        <TableCell className="font-medium">{offset + index + 1}</TableCell>
                                        <TableCell className="font-semibold">{role.name}</TableCell>
                                        {showCompany && (
                                            <TableCell>
                                                {role.organization ? (
                                                    <span className="font-medium">{role.organization.name}</span>
                                                ) : (
                                                    <span className="text-muted-foreground">Shared</span>
                                                )}
                                            </TableCell>
                                        )}
                                        <TableCell>
                                            {role.department ? (
                                                <span className="rounded-full bg-violet-50 px-2.5 py-1 text-xs font-medium text-violet-700">{role.department.name}</span>
                                            ) : (
                                                <span className="text-muted-foreground">—</span>
                                            )}
                                        </TableCell>
                                        <TableCell>{role.users_count ?? 0}</TableCell>
                                        <TableCell className="whitespace-normal">
                                            <div className="flex flex-wrap gap-1">
                                                {role.slug === 'super-admin' ? (
                                                    <span className="rounded-full bg-blue-50 px-2.5 py-1 text-xs font-medium text-blue-700 dark:bg-blue-950 dark:text-blue-200">
                                                        All permissions
                                                    </span>
                                                ) : (role.permissions || []).length > 0 ? (
                                                    (role.permissions || []).map((permission) => (
                                                        <span key={permission.id} className="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-700 dark:bg-slate-800 dark:text-slate-200">
                                                            {permission.name}
                                                        </span>
                                                    ))
                                                ) : (
                                                    <span className="text-muted-foreground">No permissions</span>
                                                )}
                                            </div>
                                        </TableCell>
                                        {showActionColumn && (
                                            <TableCell>
                                                <div className="flex items-center gap-1">
                                                    {canUpdate && (
                                                        <IconAction label={`Edit ${role.name}`} tip="Edit" onClick={() => onEdit?.(role.id)}>
                                                            <Pencil />
                                                        </IconAction>
                                                    )}
                                                    {/* the API refuses to delete super-admin, so don't offer it */}
                                                    {canDelete && role.slug !== 'super-admin' && (
                                                        <IconAction
                                                            label={`Delete ${role.name}`}
                                                            tip="Delete"
                                                            onClick={() => onRequestDelete?.(role)}
                                                            disabled={deletingId === role.id}
                                                        >
                                                            <Trash2 className="text-destructive" />
                                                        </IconAction>
                                                    )}
                                                </div>
                                            </TableCell>
                                        )}
                                    </TableRow>
                                ))}
                        </TableBody>
                    </Table>
                </div>

                {/* Footer: entries + pagination */}
                <div className="flex flex-col items-center justify-between gap-3 px-1 sm:flex-row">
                    <p className="text-sm text-muted-foreground">
                        Showing {showingFrom}-{showingTo} of {filtered.length} entries
                    </p>

                    <div className="flex items-center gap-1">
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            className="h-9 w-9 rounded-lg"
                            disabled={currentPage <= 1}
                            onClick={() => setPage(currentPage - 1)}
                            aria-label="Previous page"
                        >
                            <ChevronLeft className="h-4 w-4" />
                        </Button>

                        {Array.from({ length: totalPages }, (_, i) => i + 1)
                            .filter((p) => p === 1 || p === totalPages || Math.abs(p - currentPage) <= 1)
                            .map((p, i, arr) => (
                                <span key={p} className="flex items-center gap-1">
                                    {i > 0 && p - arr[i - 1] > 1 && <span className="px-1 text-muted-foreground">…</span>}
                                    <Button
                                        type="button"
                                        size="icon"
                                        variant={p === currentPage ? 'default' : 'ghost'}
                                        className={`h-9 w-9 rounded-lg ${p === currentPage ? 'bg-blue-600 text-white hover:bg-blue-700' : ''}`}
                                        onClick={() => setPage(p)}
                                    >
                                        {p}
                                    </Button>
                                </span>
                            ))}

                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            className="h-9 w-9 rounded-lg"
                            disabled={currentPage >= totalPages}
                            onClick={() => setPage(currentPage + 1)}
                            aria-label="Next page"
                        >
                            <ChevronRight className="h-4 w-4" />
                        </Button>
                    </div>
                </div>
            </div>
        </TooltipProvider>
    );
}
