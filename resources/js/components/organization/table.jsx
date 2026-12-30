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

export default function OrganizationTable({
    organizations = [],
    onAdd,
    onView,
    onEdit,
    onRequestDelete,
    deletingId,
    isLoading,
    canCreate = false,
    canUpdate = false,
    canDelete = false,
    isSuperAdmin = false,
    currentUserId = null,
}) {
    const showActionColumn = canUpdate || canDelete;
    const colSpan = showActionColumn ? 4 : 3;

    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);

    const filtered = organizations.filter((o) => {
        const q = search.toLowerCase();
        return o.name?.toLowerCase().includes(q) || String(o.size ?? '').toLowerCase().includes(q);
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
                <div className="flex items-center gap-3">
                    <div className="relative min-w-0 flex-1">
                        <Search className="absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-blue-600" />
                        <Input
                            placeholder="Search organizations..."
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            className="h-11 w-full rounded-full bg-blue-50/40 pl-11 shadow-sm"
                        />
                    </div>
                    {canCreate && (
                        <Button className="h-11 shrink-0 gap-2 rounded-xl bg-indigo-600 px-5 text-white hover:bg-indigo-700" onClick={onAdd}>
                            <Plus />
                            Add Organization
                        </Button>
                    )}
                </div>

                <div className="overflow-hidden rounded-xl border">
                    <Table>
                        <TableHeader className="bg-blue-50 dark:bg-blue-950/30">
                            <TableRow className="hover:bg-transparent">
                                <TableHead className={`${headCls} w-[100px]`}>SL No.</TableHead>
                                <TableHead className={headCls}>Name</TableHead>
                                <TableHead className={headCls}>Size</TableHead>
                                {showActionColumn && <TableHead className={`${headCls} w-[160px]`}>Action</TableHead>}
                            </TableRow>
                        </TableHeader>

                        <TableBody>
                            {isLoading && (
                                <TableRow>
                                    <TableCell colSpan={colSpan} className="py-8 text-center text-muted-foreground">
                                        Loading organizations...
                                    </TableCell>
                                </TableRow>
                            )}

                            {!isLoading && organizations.length === 0 && (
                                <TableRow>
                                    <TableCell colSpan={colSpan} className="py-8 text-center text-muted-foreground">
                                        No organizations found.
                                    </TableCell>
                                </TableRow>
                            )}

                            {!isLoading && filtered.length === 0 && organizations.length > 0 && (
                                <TableRow>
                                    <TableCell colSpan={colSpan} className="py-8 text-center text-muted-foreground">
                                        No organizations match your search.
                                    </TableCell>
                                </TableRow>
                            )}

                            {!isLoading &&
                                pagedRows.map((org, index) => {
                                    const canManage = isSuperAdmin || Number(org.owner_id) === Number(currentUserId);
                                    return (
                                        <TableRow key={org.id}>
                                            <TableCell className="font-medium">{offset + index + 1}</TableCell>
                                            <TableCell className="font-semibold">
                                                    <button
                                                        type="button"
                                                        className="text-left hover:text-blue-600 hover:underline"
                                                        onClick={() => onView?.(org.id)}
                                                    >
                                                        {org.name}
                                                    </button>
                                                </TableCell>
                                            <TableCell>{org.size || <span className="text-muted-foreground">-</span>}</TableCell>
                                            {showActionColumn && (
                                                <TableCell>
                                                    <div className="flex items-center gap-1">
                                                        {canUpdate && canManage && (
                                                            <IconAction label={`Edit ${org.name}`} tip="Edit" onClick={() => onEdit?.(org.id)}>
                                                                <Pencil />
                                                            </IconAction>
                                                        )}
                                                        {canDelete && canManage && (
                                                            <IconAction
                                                                label={`Delete ${org.name}`}
                                                                tip="Delete"
                                                                onClick={() => onRequestDelete?.(org)}
                                                                disabled={deletingId === org.id}
                                                            >
                                                                <Trash2 className="text-destructive" />
                                                            </IconAction>
                                                        )}
                                                    </div>
                                                </TableCell>
                                            )}
                                        </TableRow>
                                    );
                                })}
                        </TableBody>
                    </Table>
                </div>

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