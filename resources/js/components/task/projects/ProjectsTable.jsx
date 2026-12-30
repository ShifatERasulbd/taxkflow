import { CalendarRange, ChevronLeft, ChevronRight, Pencil, Plus, RotateCcw, Search, Trash2 } from 'lucide-react';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { STATUS_OPTIONS, STATUS_STYLES, fmtDate, isOverdue, statusLabel } from './constants';

const COLS = 7;
const ALL = '__all__';
const headCls = 'h-12 text-sm font-medium text-foreground';
const dash = <span className="text-muted-foreground">—</span>;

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

function MessageRow({ children }) {
    return (
        <TableRow>
            <TableCell colSpan={COLS} className="py-8 text-center text-muted-foreground">
                {children}
            </TableCell>
        </TableRow>
    );
}

/**
 * All Projects table. The list is paginated and filtered on the server, so search / status / page
 * are owned by the page and passed in. Leave out `onAdd`, `onEdit`, `onPlan` or `onRequestDelete` to hide that action.
 */
export function ProjectsTable({
    projects = [],
    meta = { current_page: 1, last_page: 1, total: 0, from: null, to: null },
    search,
    onSearch,
    status,
    onStatus,
    onPage,
    onAdd,
    onEdit,
    onPlan,
    onRequestDelete,
    onToggleDeleted,
    onRestore,
    onRequestForceDelete,
    busyId,
    isLoading,
    isShowingDeleted = false,
}) {
    const filtering = Boolean(search.trim() || status);
    const currentPage = meta.current_page || 1;
    const totalPages = Math.max(1, meta.last_page || 1);
    const offset = (meta.from || 1) - 1;
    const noun = isShowingDeleted ? 'deleted projects' : 'projects';

    return (
        <TooltipProvider>
            <div className="space-y-4 rounded-2xl border bg-card p-5 shadow-sm">
                {/* Search, status filter, add */}
                <div className="flex flex-wrap items-center gap-3">
                    <div className="relative min-w-[220px] flex-1">
                        <Search className="absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-blue-600" />
                        <Input
                            placeholder="Search by project or organization..."
                            value={search}
                            onChange={(e) => onSearch(e.target.value)}
                            className="h-11 w-full rounded-full bg-blue-50/40 pl-11 shadow-sm"
                        />
                    </div>

                    <Select value={status || ALL} onValueChange={(v) => onStatus(v === ALL ? '' : v)}>
                        <SelectTrigger
                            aria-label="Filter by status"
                            className="h-11 w-44 rounded-full bg-blue-50/40 px-4 shadow-sm data-[size=default]:h-11"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>All statuses</SelectItem>
                            {STATUS_OPTIONS.map((s) => (
                                <SelectItem key={s.value} value={s.value}>
                                    {s.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    {onAdd && !isShowingDeleted && (
                        <Button className="h-11 shrink-0 gap-2 rounded-xl bg-indigo-600 px-5 text-white hover:bg-indigo-700" onClick={onAdd}>
                            <Plus />
                            Add Project
                        </Button>
                    )}

                    {onToggleDeleted && (
                        <Button type="button" variant="outline" className="h-11 shrink-0 gap-2 rounded-xl px-5" onClick={onToggleDeleted}>
                            <RotateCcw className="h-4 w-4" />
                            {isShowingDeleted ? 'Back To Projects' : 'Deleted Projects'}
                        </Button>
                    )}
                </div>

                {/* Table */}
                <div className="overflow-hidden rounded-xl border">
                    <Table>
                        <TableHeader className="bg-blue-50 dark:bg-blue-950/30">
                            <TableRow className="hover:bg-transparent">
                                <TableHead className={`${headCls} w-[90px]`}>SL No.</TableHead>
                                <TableHead className={headCls}>Project</TableHead>
                                <TableHead className={headCls}>Organization</TableHead>
                                <TableHead className={headCls}>Status</TableHead>
                                <TableHead className={headCls}>Start Date</TableHead>
                                <TableHead className={headCls}>Deadline</TableHead>
                                <TableHead className={`${headCls} w-[170px]`}>Action</TableHead>
                            </TableRow>
                        </TableHeader>

                        <TableBody>
                            {isLoading && <MessageRow>Loading {noun}...</MessageRow>}

                            {!isLoading && projects.length === 0 && (
                                <MessageRow>{filtering ? `No ${noun} match your search.` : `No ${noun} found.`}</MessageRow>
                            )}

                            {!isLoading &&
                                projects.map((project, index) => {
                                    const late = !isShowingDeleted && isOverdue(project);
                                    const canPlan = Boolean(onPlan) && !isShowingDeleted;
                                    return (
                                        <TableRow key={project.id}>
                                            <TableCell className="font-medium">{offset + index + 1}</TableCell>
                                            <TableCell className="max-w-[320px]">
                                                <p
                                                    className={`truncate font-semibold ${canPlan ? 'cursor-pointer hover:text-indigo-600' : ''}`}
                                                    onClick={() => canPlan && onPlan(project.id)}
                                                >
                                                    {project.name}
                                                </p>
                                                {project.description && (
                                                    <p className="truncate text-xs text-muted-foreground">{project.description}</p>
                                                )}
                                            </TableCell>
                                            <TableCell>{project.organization?.name || dash}</TableCell>
                                            <TableCell>
                                                <span
                                                    className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium ${STATUS_STYLES[project.status] ?? 'bg-slate-100 text-slate-600'}`}
                                                >
                                                    {statusLabel(project.status)}
                                                </span>
                                            </TableCell>
                                            <TableCell>{project.start_date ? fmtDate(project.start_date) : dash}</TableCell>
                                            <TableCell>
                                                {project.end_date ? (
                                                    <span className={late ? 'font-medium text-red-600' : ''}>
                                                        {fmtDate(project.end_date)}
                                                        {late && <span className="ml-1.5 text-xs">(Overdue)</span>}
                                                    </span>
                                                ) : (
                                                    dash
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex items-center gap-1">
                                                    {isShowingDeleted ? (
                                                        <>
                                                            <IconAction
                                                                label={`Restore ${project.name}`}
                                                                tip="Restore"
                                                                onClick={() => onRestore(project)}
                                                                disabled={busyId === project.id}
                                                            >
                                                                <RotateCcw className="text-emerald-600" />
                                                            </IconAction>
                                                            <IconAction
                                                                label={`Permanently delete ${project.name}`}
                                                                tip="Delete permanently"
                                                                onClick={() => onRequestForceDelete(project)}
                                                                disabled={busyId === project.id}
                                                            >
                                                                <Trash2 className="text-destructive" />
                                                            </IconAction>
                                                        </>
                                                    ) : (
                                                        <>
                                                            {onPlan && (
                                                                <IconAction
                                                                    label={`Open planner for ${project.name}`}
                                                                    tip="Planner"
                                                                    onClick={() => onPlan(project.id)}
                                                                >
                                                                    <CalendarRange className="text-indigo-600" />
                                                                </IconAction>
                                                            )}
                                                            {onEdit && (
                                                                <IconAction label={`Edit ${project.name}`} tip="Edit" onClick={() => onEdit(project.id)}>
                                                                    <Pencil />
                                                                </IconAction>
                                                            )}
                                                            {onRequestDelete && (
                                                                <IconAction
                                                                    label={`Delete ${project.name}`}
                                                                    tip="Delete"
                                                                    onClick={() => onRequestDelete(project)}
                                                                    disabled={busyId === project.id}
                                                                >
                                                                    <Trash2 className="text-destructive" />
                                                                </IconAction>
                                                            )}
                                                            {!onPlan && !onEdit && !onRequestDelete && dash}
                                                        </>
                                                    )}
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    );
                                })}
                        </TableBody>
                    </Table>
                </div>

                {/* Footer: entries + pagination */}
                <div className="flex flex-col items-center justify-between gap-3 px-1 sm:flex-row">
                    <p className="text-sm text-muted-foreground">
                        Showing {meta.total ? `${meta.from}-${meta.to}` : '0-0'} of {meta.total || 0} entries
                    </p>

                    <div className="flex items-center gap-1">
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            className="h-9 w-9 rounded-lg"
                            disabled={isLoading || currentPage <= 1}
                            onClick={() => onPage(currentPage - 1)}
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
                                        disabled={isLoading}
                                        onClick={() => onPage(p)}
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
                            disabled={isLoading || currentPage >= totalPages}
                            onClick={() => onPage(currentPage + 1)}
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