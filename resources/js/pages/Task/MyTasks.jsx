import { useEffect, useMemo, useRef, useState } from "react";
import { useNavigate } from "react-router-dom";
import { toast } from "sonner";
import { MyTasksHeader, KanbanBoard, MyStatsRail } from "@/components/task/mytasks";
import AttachmentsDialog from "@/components/task/attachments/AttachmentsDialog";
import SplitTaskDialog from "@/components/task/subtasks/SplitTaskDialog";
import { COLUMNS, inPeriod, myStats, periodRange } from "@/components/task/mytasks/data";
import { todayISO } from "@/components/task/projects/constants";
import { useAppContext } from "@/context/AppContext";
import { fetchMyTasks, reorderSubtasks, updateMyTaskStatus } from "@/pages/Task/Project/api";

/** `task` gets `status`; when it's a sub-task finished or reopened, its main task's "done" count follows */
function withStatus(list, task, status) {
  const delta = Number(status === "completed") - Number(task.status === "completed");
  return list.map((t) => {
    if (t.id === task.id) return { ...t, status };
    if (delta && t.id === task.parent_id && t.subtasks) {
      return { ...t, subtasks: { ...t.subtasks, completed: Math.max(0, t.subtasks.completed + delta) } };
    }
    return t;
  });
}

/**
 * The project-planning tasks assigned to the signed-in user, as a board they can move cards on. Sub-tasks show
 * inside their main task's card (KanbanBoard), where their status is changed with a tick or a status picker.
 */
export default function MyTasks() {
  const navigate = useNavigate();
  const { setPageTitle, can, canOpen } = useAppContext();
  // My Tasks → Update Status: moving cards between columns
  const canMove = can("update", "my-tasks");
  const [period, setPeriod] = useState("All");
  const [tasks, setTasks] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  // The task being split into sub-tasks (SplitTaskDialog), or null; `adding`: it has some, and gets more
  const [splitting, setSplitting] = useState({ task: null, adding: false });
  const closeSplit = () => setSplitting((s) => ({ ...s, task: null }));
  // The finished task whose files and links are open (AttachmentsDialog), or null
  const [attachingId, setAttachingId] = useState(null);
  const today = todayISO();

  useEffect(() => {
    setPageTitle("My Tasks");
  }, [setPageTitle]);

  useEffect(() => {
    let alive = true;
    fetchMyTasks()
      .then((list) => alive && setTasks(list))
      .catch((e) => alive && setError(e.message || "Failed to load your tasks."))
      .finally(() => alive && setLoading(false));
    return () => { alive = false; };
  }, []);

  const shown = useMemo(() => {
    const range = periodRange(period, today);
    return tasks.filter((t) => inPeriod(t, range, today));
  }, [tasks, period, today]);

  const stats = useMemo(() => myStats(tasks, today), [tasks, today]);

  const move = (task, status) => {
    if (task.status === status) return;
    setTasks((prev) => withStatus(prev, task, status));
    updateMyTaskStatus(task.id, status)
      .then((saved) => {
        setTasks((prev) => prev.map((t) => (t.id === saved.id ? saved : t)));
        const column = COLUMNS.find((c) => c.key === saved.status)?.title ?? saved.status;
        toast.success(`"${saved.name}" moved to ${column}.`, { style: { color: "#16a34a" } });
        // Just finished: offer to add files or links
        if (saved.status === "completed" && saved.can_attach) setAttachingId(saved.id);
        // Completing a recurring task's copy adds its next copy on the server: load it onto the board
        if (saved.status === "completed" && saved.recurring) {
          fetchMyTasks().then(setTasks).catch(() => {});
        }
      })
      .catch((e) => {
        setTasks((prev) => withStatus(prev, { ...task, status }, task.status));
        toast.error(e.message || "Failed to move the task.", { style: { color: "#dc2626" } });
      });
  };

  // Only the newest order's answer counts, when several sub-tasks are dragged quickly
  const orderSeq = useRef(0);
  const reorder = (task, ids) => {
    const mine = ++orderSeq.current;
    const apply = (places) => setTasks((prev) => prev.map((t) => (places.has(t.id) ? { ...t, sort_order: places.get(t.id) } : t)));
    apply(new Map(ids.map((id, i) => [id, i])));
    reorderSubtasks(task.id, ids)
      .then((res) => mine === orderSeq.current && apply(new Map(res.order.map((o) => [o.id, o.sort_order]))))
      .catch((e) => {
        toast.error(e.message || "Failed to save the new order.", { style: { color: "#dc2626" } });
        // Back to the saved order
        fetchMyTasks().then(setTasks).catch(() => {});
      });
  };

  /** Replaces a task's attachments with what `change` makes of them */
  const changeAttachments = (taskId, change) =>
    setTasks((prev) => prev.map((t) => (t.id === taskId ? { ...t, attachments: change(t.attachments ?? []) } : t)));

  // Only roles that may open the Projects pages get a link through to the task's planning
  const openPlanning = can("read", "projects") ? (t) => t.project && navigate(`/projects/${t.project.id}/planning`) : undefined;

  return (
    <div className="space-y-6 p-6">
      <MyTasksHeader
        period={period}
        onPeriodChange={setPeriod}
        // Create Task page (create-task; assign-task also lets them give tasks to other people)
        onCreate={canOpen("/task/tasks/add") ? () => navigate("/task/tasks/add") : undefined}
        showCalendar={canOpen("/task/calendar")}
      />

      {error && <p className="text-sm text-rose-500">{error}</p>}
      {!error && !loading && tasks.length === 0 && (
        <p className="rounded-xl border border-slate-100 bg-white px-4 py-3 text-sm text-slate-500">
          No tasks are assigned to you yet. Tasks given to you with Create Task or on a project's Planning page show up here.
        </p>
      )}

      <div className="grid grid-cols-1 gap-4 xl:grid-cols-[1fr_260px]">
        {loading ? (
          <p className="text-sm text-slate-500">Loading your tasks…</p>
        ) : (
          <KanbanBoard
            tasks={shown}
            today={today}
            onMove={canMove ? move : undefined}
            onOpen={openPlanning}
            // Edit Task, on the cards of the tasks this user created
            onEdit={(t) => navigate(`/task/tasks/${t.id}/edit`, { state: { returnTo: "/task/my-tasks" } })}
            // Split into sub-tasks, on the tasks this user may split
            onSplit={(task, adding = false) => setSplitting({ task, adding })}
            // Files and links, on finished tasks and sub-tasks
            onAttach={(t) => setAttachingId(t.id)}
            // Sub-tasks dragged up or down inside their task's card
            onReorder={reorder}
          />
        )}
        <MyStatsRail stats={stats} />
      </div>

      <AttachmentsDialog
        task={tasks.find((t) => t.id === attachingId) ?? null}
        onClose={() => setAttachingId(null)}
        onAdded={(taskId, added) => changeAttachments(taskId, (list) => [...list, added])}
        onRemoved={(taskId, id) => changeAttachments(taskId, (list) => list.filter((a) => a.id !== id))}
      />

      <SplitTaskDialog
        task={splitting.task}
        adding={splitting.adding}
        onClose={closeSplit}
        onDone={() => {
          closeSplit();
          // The sub-tasks given to this user join the board, and the task shows its "0/N" progress
          fetchMyTasks().then(setTasks).catch(() => {});
        }}
      />
    </div>
  );
}
