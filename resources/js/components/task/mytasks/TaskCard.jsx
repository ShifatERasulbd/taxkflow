// components/mytasks/TaskCard.jsx
import { CalendarDays, CheckCircle2, Clock, Paperclip, Pencil, RefreshCw, Sparkles, UserCheck } from "lucide-react";
import { useAppContext } from "@/context/AppContext";
import { initials } from "@/components/task/projects/constants";
import { toneClass } from "@/components/task/projectPlanning/planningData";
import { frequencyLabel } from "@/components/task/recurringTask/data";
import AttachmentList from "@/components/task/attachments/AttachmentList";
import { ParentLabel, SubtaskProgress } from "@/components/task/subtasks/SubtaskBits";
import { dueInfo } from "./data";
import SubtaskList from "./SubtaskList";

const TONE = {
  danger: "text-rose-500",
  info: "text-blue-500",
  muted: "text-slate-500",
  success: "text-emerald-600",
};

/**
 * One assigned project task. `onOpen` (left out for roles without the Projects page) opens its project's planning;
 * `onEdit` opens Edit Task, shown only on tasks the user may edit (the ones they created: `task.can_edit`).
 * `onSplit` opens "Split into sub-tasks", on the tasks the user may split (`task.can_split`); with `true` as its
 * second argument it opens to add more sub-tasks to a task that already has some.
 * `onAttach` opens the files and links of a finished task (`task.can_attach`).
 * `subtasks`: its sub-tasks on this board, listed inside the card (SubtaskList); `onMove` changes their status,
 * `onReorder(task, ids)` their order (on the tasks the user may split).
 */
export default function TaskCard({
  task, subtasks = [], today, onDragStart, onDragEnd, dragging, onOpen, onEdit, onSplit, onAttach, onMove, onReorder, canDrag = true,
}) {
  const { user } = useAppContext();
  const done = task.status === "completed";
  const due = dueInfo(task, today);
  // Already split, perhaps all of it given to other people: the list shows, with its "Add sub-task"
  const canAdd = Boolean(onSplit && task.can_split);
  const showList = subtasks.length > 0 || (canAdd && task.subtasks?.total > 0);
  const DateIcon = due.tone === "info" ? Clock : CalendarDays;
  // Only project tasks link anywhere (their project's Planning page); stand-alone tasks live here only
  const open = onOpen && task.project ? () => onOpen(task) : undefined;
  const where = [task.project?.name, task.department?.name ?? "No Department"].filter(Boolean).join(" · ");

  return (
    <div
      draggable={canDrag}
      onDragStart={canDrag ? (e) => onDragStart(e, task.id) : undefined}
      onDragEnd={canDrag ? onDragEnd : undefined}
      onClick={open}
      title={open ? `Open ${task.project.name} planning` : undefined}
      className={`${canDrag ? "cursor-grab active:cursor-grabbing" : open ? "cursor-pointer" : ""} rounded-xl border border-white bg-white p-4 shadow-sm transition hover:shadow-md ${
        dragging ? "opacity-40" : ""
      }`}
    >
      <div className="flex items-start justify-between gap-3">
        <div className="min-w-0">
          {/* A sub-task: the task it was split from */}
          <ParentLabel parent={task.parent} className="mb-1" />
          <div className="flex min-w-0 items-start gap-2">
            {done && <CheckCircle2 size={18} className="mt-0.5 shrink-0 fill-emerald-500 text-white" />}
            <p className="text-sm font-semibold leading-snug text-slate-800">{task.name}</p>
          </div>
        </div>
        <div className="flex shrink-0 items-center gap-1">
          {onSplit && task.can_split && (
            <button
              type="button"
              onClick={(e) => { e.stopPropagation(); onSplit(task); }}
              title="Split into sub-tasks"
              aria-label={`Split ${task.name} into sub-tasks`}
              className="flex h-8 w-8 items-center justify-center rounded-full text-slate-400 transition hover:bg-indigo-50 hover:text-indigo-600"
            >
              <Sparkles size={14} />
            </button>
          )}
          {onEdit && task.can_edit && (
            <button
              type="button"
              onClick={(e) => { e.stopPropagation(); onEdit(task); }}
              title="Edit task"
              aria-label={`Edit ${task.name}`}
              className="flex h-8 w-8 items-center justify-center rounded-full text-slate-400 transition hover:bg-indigo-50 hover:text-indigo-600"
            >
              <Pencil size={14} />
            </button>
          )}
          {!done && (
            <span className="flex h-8 w-8 items-center justify-center rounded-full bg-indigo-100 text-[10px] font-semibold text-indigo-700">
              {initials(task.assignee?.name ?? user?.name ?? "")}
            </span>
          )}
        </div>
      </div>

      <p className="mt-1.5 flex min-w-0 items-center gap-1.5 text-xs text-slate-400">
        <span className={`h-1.5 w-1.5 shrink-0 rounded-full ${toneClass(task.department?.tone)}`} />
        <span className="truncate">{where}</span>
      </p>

      {task.reporters?.length > 0 && (
        <p title="Reporting persons" className="mt-1.5 flex min-w-0 items-start gap-1.5 text-xs text-slate-500">
          <UserCheck size={13} className="mt-px shrink-0 text-indigo-500" />
          <span className="min-w-0 break-words">Report to {task.reporters.map((r) => r.name).join(", ")}</span>
        </p>
      )}

      <div className="mt-3 flex items-center justify-between gap-2">
        <span className={`flex items-center gap-1.5 text-xs font-medium ${TONE[due.tone]}`}>
          <DateIcon size={13} />
          {due.text}
        </span>
        <span className="flex shrink-0 items-center gap-1.5">
          {/* A task split into sub-tasks: how many are done (in the sub-task list instead when some are listed) */}
          {!showList && <SubtaskProgress done={task.subtasks?.completed} total={task.subtasks?.total} />}
          {/* A copy of a recurring task */}
          {task.recurring && (
            <span title={`Repeats ${frequencyLabel(task.recurring.frequency).toLowerCase()}`} className="flex shrink-0 items-center gap-1 rounded-full bg-violet-50 px-2 py-0.5 text-[10px] font-medium text-violet-600">
              <RefreshCw size={10} />
              {frequencyLabel(task.recurring.frequency)}
            </span>
          )}
        </span>
      </div>

      <AttachmentList attachments={task.attachments} className="mt-3" />
      {onAttach && done && task.can_attach && (
        <button
          type="button"
          onClick={(e) => { e.stopPropagation(); onAttach(task); }}
          className="mt-2 inline-flex items-center gap-1.5 rounded-md px-1 py-1 text-xs font-semibold text-indigo-600 hover:bg-indigo-50"
        >
          <Paperclip size={13} /> Add file or link
        </button>
      )}

      {showList && (
        <SubtaskList
          subtasks={subtasks}
          total={Math.max(task.subtasks?.total ?? 0, subtasks.length)}
          done={task.subtasks?.completed ?? subtasks.filter((s) => s.status === "completed").length}
          today={today}
          onMove={onMove}
          onEdit={onEdit}
          onAttach={onAttach}
          onAdd={canAdd ? () => onSplit(task, true) : undefined}
          onReorder={onReorder && task.can_split ? (ids) => onReorder(task, ids) : undefined}
          // A finished task's list starts closed
          defaultOpen={!done}
        />
      )}
    </div>
  );
}
