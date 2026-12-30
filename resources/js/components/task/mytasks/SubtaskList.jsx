// components/mytasks/SubtaskList.jsx: a main task's sub-tasks, inside its card on My Tasks
import { useState } from "react";
import { CheckCircle2, ChevronDown, ChevronRight, Circle, GripVertical, ListTree, Loader, Paperclip, Pencil, Plus } from "lucide-react";
import AttachmentList from "@/components/task/attachments/AttachmentList";
import { COLUMNS, dueInfo } from "./data";

const TONE = {
  danger: "text-rose-500",
  info: "text-blue-500",
  muted: "text-slate-400",
  success: "text-emerald-600",
};

const STATUS_PILL = {
  pending: "bg-sky-50 text-sky-700",
  in_progress: "bg-violet-50 text-violet-700",
  completed: "bg-emerald-50 text-emerald-700",
};

/** What a dragged sub-task carries, so a column can tell it from a task's card */
export const SUBTASK_DRAG = "application/x-subtask";

/** Keeps clicks on the list's controls from opening the card's project underneath */
const stop = (e) => e.stopPropagation();

/**
 * `drag` (left out when the order can't be changed): { props for the row, dragging, line: "top" | "bottom" | null
 * (where the dragged one would land), onStep(-1 | 1) for the arrow keys }
 */
function SubtaskRow({ task, today, onMove, onEdit, onAttach, drag }) {
  const done = task.status === "completed";
  const due = dueInfo(task, today);
  const StatusIcon = done ? CheckCircle2 : task.status === "in_progress" ? Loader : Circle;

  return (
    <li
      {...drag?.props}
      className={`group relative flex items-start gap-2 rounded-lg px-1.5 py-1.5 hover:bg-slate-50 ${
        drag ? "cursor-grab active:cursor-grabbing" : ""
      } ${drag?.dragging ? "opacity-40" : ""}`}
    >
      {drag?.line && (
        <span
          aria-hidden="true"
          className={`pointer-events-none absolute inset-x-1 h-0.5 rounded-full bg-indigo-500 ${drag.line === "top" ? "-top-0.5" : "-bottom-0.5"}`}
        />
      )}
      {drag && (
        <button
          type="button"
          onKeyDown={(e) => {
            if (e.key !== "ArrowUp" && e.key !== "ArrowDown") return;
            e.preventDefault();
            drag.onStep(e.key === "ArrowUp" ? -1 : 1);
          }}
          title="Drag to reorder (or press the up / down arrow keys)"
          aria-label={`Reorder ${task.name}: press the up or down arrow key`}
          className="-ml-1.5 mt-0.5 shrink-0 cursor-grab rounded text-slate-300 transition group-hover:text-slate-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-300"
        >
          <GripVertical size={14} />
        </button>
      )}
      {onMove ? (
        <button
          type="button"
          onClick={(e) => {
            stop(e);
            onMove(task, done ? "pending" : "completed");
          }}
          title={done ? "Mark as to do" : "Mark as completed"}
          aria-label={done ? `Mark ${task.name} as to do` : `Mark ${task.name} as completed`}
          className="mt-0.5 shrink-0 text-slate-300 transition hover:text-emerald-500"
        >
          <StatusIcon size={16} className={done ? "fill-emerald-500 text-white" : task.status === "in_progress" ? "text-violet-500" : ""} />
        </button>
      ) : (
        <StatusIcon size={16} className={`mt-0.5 shrink-0 ${done ? "fill-emerald-500 text-white" : task.status === "in_progress" ? "text-violet-500" : "text-slate-300"}`} />
      )}

      <div className="min-w-0 flex-1">
        <p className={`text-xs font-medium leading-snug ${done ? "text-slate-400 line-through" : "text-slate-700"}`}>{task.name}</p>
        <div className="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1">
          <span className={`text-[11px] font-medium ${TONE[due.tone]}`}>{due.text}</span>
          {onMove ? (
            <select
              value={task.status}
              onClick={stop}
              onChange={(e) => onMove(task, e.target.value)}
              aria-label={`Status of ${task.name}`}
              className={`cursor-pointer appearance-none rounded-full border-0 px-2 py-0.5 text-[10px] font-semibold outline-none focus-visible:ring-2 focus-visible:ring-indigo-300 ${STATUS_PILL[task.status]}`}
            >
              {COLUMNS.map((c) => (
                <option key={c.key} value={c.key}>
                  {c.title}
                </option>
              ))}
            </select>
          ) : (
            <span className={`rounded-full px-2 py-0.5 text-[10px] font-semibold ${STATUS_PILL[task.status]}`}>
              {COLUMNS.find((c) => c.key === task.status)?.title ?? task.status}
            </span>
          )}
        </div>
        <AttachmentList attachments={task.attachments} className="mt-1.5" />
      </div>

      {onAttach && done && task.can_attach && (
        <button
          type="button"
          onClick={(e) => {
            stop(e);
            onAttach(task);
          }}
          title="Add file or link"
          aria-label={`Add file or link to ${task.name}`}
          className="shrink-0 rounded-md p-1 text-indigo-500 transition hover:bg-indigo-50 hover:text-indigo-700"
        >
          <Paperclip size={13} />
        </button>
      )}
      {onEdit && task.can_edit && (
        <button
          type="button"
          onClick={(e) => {
            stop(e);
            onEdit(task);
          }}
          title="Edit sub-task"
          aria-label={`Edit ${task.name}`}
          className="shrink-0 rounded-md p-1 text-slate-300 transition hover:bg-indigo-50 hover:text-indigo-600"
        >
          <Pencil size={12} />
        </button>
      )}
    </li>
  );
}

/**
 * The sub-tasks of a main task that are on this board, as a checklist that opens and closes. `total` / `done`: all
 * its sub-tasks (the server's counts), so the ones given to other people show as "+N for others".
 * `onMove(task, status)` (left out without My Tasks → Update Status) changes a sub-task's status.
 * `onAdd()` (left out when the user may not split the task) opens the dialog that adds more sub-tasks.
 * `onReorder(ids)` (left out likewise) gets the listed sub-tasks' new order when one is dragged up or down.
 */
export default function SubtaskList({ subtasks, total = 0, done = 0, today, onMove, onEdit, onAttach, onAdd, onReorder, defaultOpen = true }) {
  const [open, setOpen] = useState(defaultOpen);
  // The sub-task being dragged, and the gap it is over (0 = above the first)
  const [dragId, setDragId] = useState(null);
  const [gap, setGap] = useState(null);
  const canReorder = Boolean(onReorder) && subtasks.length > 1;
  const from = subtasks.findIndex((t) => t.id === dragId);
  // The gaps right above and below the dragged one leave it where it is
  const landing = from >= 0 && gap !== null && gap !== from && gap !== from + 1 ? gap : null;

  const place = (index, toGap) => {
    const ids = subtasks.map((t) => t.id);
    const [id] = ids.splice(index, 1);
    ids.splice(toGap > index ? toGap - 1 : toGap, 0, id);
    onReorder(ids);
  };
  const endDrag = () => {
    setDragId(null);
    setGap(null);
  };

  const listDrag = canReorder && from >= 0 ? {
    onDragOver: (e) => {
      e.preventDefault();
      e.stopPropagation();
      e.dataTransfer.dropEffect = "move";
      const rows = [...e.currentTarget.children];
      setGap(rows.filter((row) => {
        const box = row.getBoundingClientRect();
        return e.clientY > box.top + box.height / 2;
      }).length);
    },
    onDragLeave: (e) => !e.currentTarget.contains(e.relatedTarget) && setGap(null),
    onDrop: (e) => {
      e.preventDefault();
      e.stopPropagation();
      if (landing !== null) place(from, landing);
      endDrag();
    },
  } : {};

  const rowDrag = (t, i) => canReorder ? {
    dragging: t.id === dragId,
    line: landing === i ? "top" : landing === subtasks.length && i === subtasks.length - 1 ? "bottom" : null,
    onStep: (step) => {
      const to = i + step;
      if (to >= 0 && to < subtasks.length) place(i, step > 0 ? to + 1 : to);
    },
    props: {
      draggable: true,
      onDragStart: (e) => {
        // Not the card underneath
        e.stopPropagation();
        e.dataTransfer.setData(SUBTASK_DRAG, String(t.id));
        e.dataTransfer.effectAllowed = "move";
        setDragId(t.id);
      },
      onDragEnd: (e) => {
        e.stopPropagation();
        endDrag();
      },
    },
  } : undefined;

  const others = Math.max(0, total - subtasks.length);
  const complete = total > 0 && done >= total;
  const Chevron = open ? ChevronDown : ChevronRight;

  return (
    <div className="mt-3 border-t border-slate-100 pt-2" onClick={stop}>
      <button
        type="button"
        onClick={() => setOpen((o) => !o)}
        aria-expanded={open}
        className="flex w-full items-center gap-1.5 rounded-md px-1 py-1 text-xs font-semibold text-slate-600 hover:bg-slate-50"
      >
        <Chevron size={14} className="text-slate-400" />
        <ListTree size={13} className="text-indigo-500" />
        Sub-tasks
        <span
          title={`${done} of ${total} sub-tasks done`}
          className={`ml-auto rounded-full px-2 py-0.5 text-[10px] font-medium ${complete ? "bg-emerald-50 text-emerald-600" : "bg-indigo-50 text-indigo-600"}`}
        >
          {done}/{total}
        </span>
      </button>

      {open && (
        <>
          <ul className="mt-1 space-y-0.5" {...listDrag}>
            {subtasks.map((t, i) => (
              <SubtaskRow key={t.id} task={t} today={today} onMove={onMove} onEdit={onEdit} onAttach={onAttach} drag={rowDrag(t, i)} />
            ))}
          </ul>
          {others > 0 && (
            <p className="px-1.5 pt-1 text-[11px] text-slate-400">
              +{others} {others === 1 ? "sub-task" : "sub-tasks"} given to other people
            </p>
          )}
          {onAdd && (
            <button
              type="button"
              onClick={onAdd}
              className="mt-1 flex w-full items-center gap-1.5 rounded-lg px-1.5 py-1.5 text-xs font-semibold text-indigo-600 transition hover:bg-indigo-50"
            >
              <Plus size={14} /> Add sub-task
            </button>
          )}
        </>
      )}
    </div>
  );
}
