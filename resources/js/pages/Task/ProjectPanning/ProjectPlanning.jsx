import { useEffect, useMemo, useRef, useState } from "react";
import { Link, useNavigate, useParams } from "react-router-dom";
import { toast } from "sonner";
import { CalendarRange, BarChartHorizontal, List, LayoutGrid, Search, ChevronLeft, ChevronRight, Plus } from "lucide-react";
import {
  deleteProjectTask,
  fetchProject,
  fetchProjectTasks,
  reorderProjectTasks,
  updateProjectTaskStatus,
} from "@/pages/Task/Project/api";
import { useAppContext } from "@/context/AppContext";
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from "@/components/ui/alert-dialog";
import ProjectSummaryCard from "@/components/task/projectPlanning/ProjectSummaryCard";
import GanttView, { ZOOMS } from "@/components/task/projectPlanning/GanttView";
import { ListView, BoardView } from "@/components/task/projectPlanning/TaskViews";
import { useTaskDrag } from "@/components/task/projectPlanning/taskBits";
import SplitTaskDialog from "@/components/task/subtasks/SplitTaskDialog";
import { TASK_STATUS, groupByDepartment, parseDate, tasksOf } from "@/components/task/projectPlanning/planningData";

const VIEWS = [
  { key: "gantt", label: "Gantt View", icon: BarChartHorizontal },
  { key: "list", label: "List View", icon: List },
  { key: "board", label: "Board View", icon: LayoutGrid },
];
const sel = "rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm text-slate-700";

const ok = (message) => toast.success(message, { style: { color: "#16a34a" } });
const fail = (message) => toast.error(message, { style: { color: "#dc2626" } });

/** Where the timeline opens: the project's start, else its earliest task, else today */
function startAnchor(project, tasks) {
  const first = tasks.map((t) => t.start_date).filter(Boolean).sort()[0];
  const from = project?.start_date || first;
  return ZOOMS.week.snap(from ? parseDate(from) : new Date(new Date().setHours(0, 0, 0, 0)));
}

export default function ProjectPlanning() {
  const { id } = useParams();
  const navigate = useNavigate();
  const { setPageTitle, can } = useAppContext();
  const canCreate = can("create", "projects");
  const canEdit = can("update", "projects");
  const canDelete = can("delete", "projects");

  const [project, setProject] = useState(null);
  const [tasks, setTasks] = useState([]);
  const [error, setError] = useState("");
  const [view, setView] = useState("gantt");
  const [search, setSearch] = useState("");
  const [member, setMember] = useState("");
  const [status, setStatus] = useState("");
  const [zoom, setZoom] = useState("week");
  const [anchor, setAnchor] = useState(() => startAnchor(null, []));
  const [pendingDelete, setPendingDelete] = useState(null);
  const [deleting, setDeleting] = useState(false);
  // The task being split into sub-tasks (SplitTaskDialog), or null
  const [splitting, setSplitting] = useState(null);
  // Only the newest move's server reply may overwrite the list (an older reply would undo a newer drag)
  const moveSeq = useRef(0);

  useEffect(() => {
    setPageTitle("Project Planning");
  }, [setPageTitle]);

  useEffect(() => {
    let alive = true;
    setError("");
    Promise.all([fetchProject(id), fetchProjectTasks(id)])
      .then(([p, list]) => {
        if (!alive) return;
        setProject(p);
        setTasks(list);
        setAnchor(startAnchor(p, list));
      })
      .catch((e) => alive && setError(e.status === 404 ? "That project no longer exists." : e.message || "Failed to load the project."));
    return () => { alive = false; };
  }, [id]);

  const members = useMemo(() => {
    const byId = new Map(tasks.filter((t) => t.assignee).map((t) => [t.assignee.id, t.assignee]));
    return [...byId.values()].sort((a, b) => a.name.localeCompare(b.name));
  }, [tasks]);

  const progress = tasks.length
    ? Math.round((tasks.filter((t) => t.status === "completed").length / tasks.length) * 100)
    : 0;

  // Split into sub-tasks: each task's "done/total" from its sub-tasks (they are all in this list)
  const withSubtasks = useMemo(() => {
    const counts = new Map();
    for (const t of tasks) {
      if (!t.parent_id) continue;
      const c = counts.get(t.parent_id) ?? { total: 0, completed: 0 };
      c.total += 1;
      if (t.status === "completed") c.completed += 1;
      counts.set(t.parent_id, c);
    }
    return tasks.map((t) => (counts.has(t.id) ? { ...t, subtasks: counts.get(t.id) } : t));
  }, [tasks]);

  const groups = useMemo(() => {
    const q = search.trim().toLowerCase();
    const shown = withSubtasks.filter(
      (t) =>
        (!q || t.name.toLowerCase().includes(q)) &&
        (!member || String(t.assignee?.id) === member) &&
        (!status || t.status === status)
    );
    return groupByDepartment(shown);
  }, [withSubtasks, search, member, status]);

  /**
   * Drop handler for the Gantt / List views. Works on the full task list (not just the filtered rows),
   * so hidden tasks keep their places. Saves the target department's new order; reverts if that fails.
   */
  const moveTask = (dragId, target) => {
    const dragged = tasks.find((t) => t.id === dragId);
    if (!dragged) return;

    let departmentId;
    let ordered;
    if (target.group != null) {
      departmentId = target.group;
      ordered = [dragged, ...tasksOf(tasks, departmentId).filter((t) => t.id !== dragId)];
    } else {
      const ref = tasks.find((t) => t.id === target.id);
      if (!ref || ref.id === dragId || ref.department_id == null) return;
      departmentId = ref.department_id;
      ordered = tasksOf(tasks, departmentId).filter((t) => t.id !== dragId);
      ordered.splice(ordered.findIndex((t) => t.id === ref.id) + (target.place === "after" ? 1 : 0), 0, dragged);
    }

    const ids = ordered.map((t) => t.id);
    const unchanged = tasksOf(tasks, departmentId).map((t) => t.id).join() === ids.join();
    if (dragged.department_id === departmentId && unchanged) return;

    const department = tasks.find((t) => t.department_id === departmentId)?.department ?? null;
    const position = new Map(ids.map((tid, i) => [tid, i]));
    const before = tasks;
    setTasks((prev) =>
      prev.map((t) => (position.has(t.id) ? { ...t, department_id: departmentId, department, sort_order: position.get(t.id) } : t))
    );

    const seq = ++moveSeq.current;
    reorderProjectTasks(id, departmentId, ids)
      .then((list) => seq === moveSeq.current && setTasks(list))
      .catch((e) => {
        if (seq === moveSeq.current) setTasks(before);
        fail(e.message || "Failed to move the task.");
      });
  };

  const drag = useTaskDrag({ enabled: canEdit, onMove: moveTask });

  /** Board view: a card dropped on another status column */
  const changeStatus = (task, next) => {
    setTasks((prev) => prev.map((t) => (t.id === task.id ? { ...t, status: next } : t)));
    updateProjectTaskStatus(id, task.id, next)
      .then((saved) => {
        setTasks((prev) => prev.map((t) => (t.id === saved.id ? saved : t)));
        // Completing a recurring task's copy adds its next copy on the server: load it onto the board
        if (saved.status === "completed" && saved.recurring_task_id) {
          fetchProjectTasks(id).then(setTasks).catch(() => {});
        }
      })
      .catch((e) => {
        setTasks((prev) => prev.map((t) => (t.id === task.id ? { ...t, status: task.status } : t)));
        fail(e.message || "Failed to change the task status.");
      });
  };

  const confirmDelete = async () => {
    if (!pendingDelete) return;
    setDeleting(true);
    try {
      await deleteProjectTask(id, pendingDelete.id);
      // Its sub-tasks were deleted with it
      setTasks((prev) => prev.filter((t) => t.id !== pendingDelete.id && t.parent_id !== pendingDelete.id));
      ok("Task deleted successfully.");
    } catch (e) {
      fail(e.message || "Failed to delete the task.");
    } finally {
      setDeleting(false);
      setPendingDelete(null);
    }
  };

  const addTask = (departmentId) =>
    navigate(`/projects/${id}/planning/tasks/add${departmentId ? `?department=${departmentId}` : ""}`);
  const openTask = (task) => navigate(`/projects/${id}/planning/tasks/${task.id}/edit`);

  const changeZoom = (z) => { setZoom(z); setAnchor(ZOOMS[z].snap(anchor)); };
  const shift = (n) => setAnchor(ZOOMS[zoom].step(anchor, n));
  const goToday = () => {
    const t = new Date();
    setAnchor(ZOOMS[zoom].snap(zoom === "week" ? new Date(t.getFullYear(), t.getMonth(), t.getDate() - 14) : t));
  };

  if (error) return <div className="p-6 text-sm text-rose-500">{error}</div>;
  if (!project) return <div className="p-6 text-sm text-slate-500">Loading…</div>;

  const emptyText = tasks.length === 0
    ? (canCreate ? "No tasks yet. Use Create Task to plan the first one." : "No tasks yet.")
    : "No tasks match.";
  const viewProps = {
    groups,
    emptyText,
    // Opening a task shows its form; roles that can only read still see it, read-only
    onOpen: openTask,
    onEdit: canEdit ? openTask : undefined,
    onDelete: canDelete ? setPendingDelete : undefined,
    // Split into sub-tasks: the button shows on the tasks the server marks `can_split`
    onSplit: setSplitting,
  };
  const pendingSubtasks = pendingDelete ? tasks.filter((t) => t.parent_id === pendingDelete.id).length : 0;

  return (
    <div className="space-y-5 p-6">
      <div>
        <p className="text-xs text-slate-500">
          <Link to="/task/projects/all" className="hover:underline">Projects</Link> &gt;{" "}
          <span className="font-medium text-slate-800">Project Planning</span>
        </p>
        <div className="mt-3 flex items-center gap-4">
          <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-indigo-100 text-indigo-600">
            <CalendarRange size={22} />
          </div>
          <div>
            <h1 className="text-2xl font-bold text-slate-900">Project Planning</h1>
            <p className="text-sm text-slate-500">Plan and manage your project timeline with ease</p>
          </div>
        </div>
      </div>

      <ProjectSummaryCard project={project} progress={progress} />

      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex gap-2">
          {VIEWS.map(({ key, label, icon: Icon }) => (
            <button key={key} onClick={() => setView(key)}
              className={`flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-medium ${
                view === key ? "bg-indigo-50 text-indigo-600 shadow-sm ring-1 ring-indigo-200" : "text-slate-600 hover:bg-slate-50"}`}>
              <Icon size={16} /> {label}
            </button>
          ))}
        </div>
        {canCreate && (
          <button onClick={() => addTask()}
            className="flex items-center gap-2 rounded-xl bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700">
            <Plus size={16} /> Create Task
          </button>
        )}
      </div>

      <div className="space-y-4 rounded-2xl border border-slate-100 bg-white p-4 shadow-sm">
        <div className="flex flex-wrap items-center gap-3">
          <div className="relative min-w-[220px] flex-1">
            <Search size={16} className="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
            <input value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Search tasks…"
              className="w-full rounded-xl border border-slate-200 py-2.5 pl-9 pr-3 text-sm" />
          </div>
          <select className={sel} value={member} onChange={(e) => setMember(e.target.value)}>
            <option value="">All Members</option>
            {members.map((m) => <option key={m.id} value={String(m.id)}>{m.name}</option>)}
          </select>
          <select className={sel} value={status} onChange={(e) => setStatus(e.target.value)}>
            <option value="">All Status</option>
            {Object.entries(TASK_STATUS).map(([k, v]) => <option key={k} value={k}>{v.label}</option>)}
          </select>

          {view === "gantt" && (
            <>
              <div className="flex rounded-xl bg-slate-50 p-1">
                {Object.keys(ZOOMS).map((z) => (
                  <button key={z} onClick={() => changeZoom(z)}
                    className={`rounded-lg px-4 py-1.5 text-sm capitalize ${zoom === z ? "bg-white font-semibold text-indigo-600 shadow-sm" : "text-slate-600"}`}>
                    {z}
                  </button>
                ))}
              </div>
              <div className="flex gap-1 rounded-xl bg-slate-50 p-1">
                <button onClick={() => shift(-1)} className="rounded-lg px-2 py-1.5 hover:bg-white"><ChevronLeft size={16} /></button>
                <button onClick={() => shift(1)} className="rounded-lg px-2 py-1.5 hover:bg-white"><ChevronRight size={16} /></button>
              </div>
              <button onClick={goToday} className={sel}>Today</button>
            </>
          )}
        </div>

        {canEdit && view !== "board" && tasks.length > 1 && (
          <p className="text-xs text-slate-400">Drag a task up or down to reorder it, or onto another department to move it there.</p>
        )}

        {view === "gantt" && (
          <GanttView {...viewProps} zoom={zoom} anchor={anchor} drag={drag} onAddTo={canCreate ? addTask : undefined} />
        )}
        {view === "list" && <ListView {...viewProps} drag={drag} />}
        {view === "board" && <BoardView {...viewProps} onStatusChange={canEdit ? changeStatus : undefined} />}
      </div>

      <AlertDialog open={Boolean(pendingDelete)} onOpenChange={(open) => !open && !deleting && setPendingDelete(null)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Delete Task</AlertDialogTitle>
            <AlertDialogDescription>
              Are you sure you want to delete {pendingDelete?.name}
              {pendingSubtasks > 0 && ` and its ${pendingSubtasks} sub-task${pendingSubtasks === 1 ? "" : "s"}`}? This cannot be undone.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel disabled={deleting}>Cancel</AlertDialogCancel>
            <AlertDialogAction variant="destructive" disabled={deleting} onClick={confirmDelete}>
              {deleting ? "Deleting..." : "Delete"}
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>

      <SplitTaskDialog
        task={splitting}
        onClose={() => setSplitting(null)}
        onDone={() => {
          setSplitting(null);
          // The new sub-tasks sit right below the task on the Gantt / List
          fetchProjectTasks(id).then(setTasks).catch(() => {});
        }}
      />
    </div>
  );
}
