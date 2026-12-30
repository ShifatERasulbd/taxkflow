import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { ChevronLeft, ChevronRight, Pencil, Plus, Search, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

const PAGE_SIZE = 10;

function formatDate(value) {
    if (!value) return '-';
    const date = new Date(value);
    return Number.isNaN(date.getTime()) ? '-' : date.toLocaleString();
}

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

/** A timing's company; none = the default for companies without their own */
export const organizationLabel = (row) => row.organization?.name ?? 'All organizations (default)';

/**
 * showOrganization: the Organization column (a super admin sees every company's timings).
 * canAdd / canEdit / canDelete: the update-timings permissions.
 */
export default function UpdateTimingTable({
    updateTimings = [],
    onAdd,
    onEdit,
    onRequestDelete,
    deletingId,
    showOrganization = false,
    canAdd = true,
    canEdit = true,
    canDelete = true,
}) {
    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);

    const filtered = updateTimings.filter((row) =>
        `${row.updateInterval ?? ''} ${showOrganization ? organizationLabel(row) : ''}`.toLowerCase().includes(search.toLowerCase()),
    );
    const columns = 3 + (showOrganization ? 1 : 0) + (canEdit || canDelete ? 1 : 0);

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
                            placeholder="Search update timings..."
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            className="h-11 w-full rounded-full bg-blue-50/40 pl-11 shadow-sm"
                        />
                    </div>
                    {canAdd && (
                        <Button className="h-11 shrink-0 gap-2 rounded-xl bg-indigo-600 px-5 text-white hover:bg-indigo-700" onClick={onAdd}>
                            <Plus />
                            Add Update Timing
                        </Button>
                    )}
                </div>

                <div className="overflow-hidden rounded-xl border">
                    <Table>
                        <TableHeader className="bg-blue-50 dark:bg-blue-950/30">
                            <TableRow className="hover:bg-transparent">
                                <TableHead className={`${headCls} w-[100px]`}>SL No.</TableHead>
                                <TableHead className={headCls}>Update Interval</TableHead>
                                {showOrganization && <TableHead className={headCls}>Organization</TableHead>}
                                <TableHead className={headCls}>Last Updated</TableHead>
                                {(canEdit || canDelete) && <TableHead className={`${headCls} w-[160px]`}>Action</TableHead>}
                            </TableRow>
                        </TableHeader>

                        <TableBody>
                            {updateTimings.length === 0 && (
                                <TableRow>
                                    <TableCell colSpan={columns} className="py-8 text-center text-muted-foreground">
                                        No update timings found.
                                    </TableCell>
                                </TableRow>
                            )}

                            {filtered.length === 0 && updateTimings.length > 0 && (
                                <TableRow>
                                    <TableCell colSpan={columns} className="py-8 text-center text-muted-foreground">
                                        No update timings match your search.
                                    </TableCell>
                                </TableRow>
                            )}

                            {pagedRows.map((row, index) => (
                                <TableRow key={row.id}>
                                    <TableCell className="font-medium">{offset + index + 1}</TableCell>
                                    <TableCell className="font-semibold">{row.updateInterval}</TableCell>
                                    {showOrganization && (
                                        <TableCell>
                                            {row.organization ? (
                                                <span className="rounded-full bg-violet-50 px-2.5 py-1 text-xs font-medium text-violet-700">{row.organization.name}</span>
                                            ) : (
                                                <span className="text-xs text-muted-foreground">{organizationLabel(row)}</span>
                                            )}
                                        </TableCell>
                                    )}
                                    <TableCell className="text-muted-foreground">{formatDate(row.updated_at)}</TableCell>
                                    {(canEdit || canDelete) && (
                                        <TableCell>
                                            <div className="flex items-center gap-1">
                                                {canEdit && (
                                                    <IconAction label={`Edit ${row.updateInterval}`} tip="Edit" onClick={() => onEdit?.(row.id)}>
                                                        <Pencil />
                                                    </IconAction>
                                                )}
                                                {canDelete && (
                                                    <IconAction
                                                        label={`Delete ${row.updateInterval}`}
                                                        tip="Delete"
                                                        onClick={() => onRequestDelete?.(row)}
                                                        disabled={deletingId === row.id}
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
