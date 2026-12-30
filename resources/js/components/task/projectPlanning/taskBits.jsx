import { useState } from "react";
import { Pencil, Trash2 } from "lucide-react";
import { initials } from "@/components/task/projects/constants";
import { SplitButton } from "@/components/task/subtasks/SubtaskBits";
import { TASK_STATUS, avatarClass } from "./planningData";

export function Avatar({ user }) {
  if (!user) {
    return (
      <span title="Unassigned" className="flex h-7 w-7 items-center justify-center rounded-full border border-dashed border-slate-300 text-[10px] text-slate-400">
        —
      </span>
    );
  }
  return (
    <span title={user.name} className={`flex h-7 w-7 items-center justify-center rounded-full text-[10px] font-semibold ${avatarClass(user.name)}`}>
      {initials(user.name)}
    </span>
  );
}

export function StatusPill({ status }) {
  const st = TASK_STATUS[status] ?? TASK_STATUS.pending;
  return <span className={`whitespace-nowrap rounded-md px-2 py-0.5 text-xs ${st.pill}`}>{st.label}</span>;
}

/**
 * Sparkles / pencil / bin buttons; each only shows when its handler is given (i.e. the role may do it).
 * Sparkles (split into sub-tasks) also needs the task's own `can_split`.
 */
export function RowActions({ task, onEdit, onDelete, onSplit, className = "" }) {
  const split = onSplit && task.can_split;
  if (!onEdit && !onDelete && !split) return null;
  return (
    <span className={`flex shrink-0 items-center gap-0.5 ${className}`}>
      {split && <SplitButton task={task} onSplit={onSplit} />}
      {onEdit && (
        <button type="button" title="Edit task" onClick={() => onEdit(task)}
          className="rounded-md p-1 text-slate-400 hover:bg-indigo-50 hover:text-indigo-600">
          <Pencil size={13} />
        </button>
      )}
      {onDelete && (
        <button type="button" title="Delete task" onClick={() => onDelete(task)}
          className="rounded-md p-1 text-slate-400 hover:bg-rose-50 hover:text-rose-600">
          <Trash2 size={13} />
        </button>
      )}
    </span>
  );
}

/** The indigo line that shows where a dragged task will land */
export function DropLine({ place }) {
  return (
    <span className={`pointer-events-none absolute inset-x-0 z-30 h-0.5 bg-indigo-500 ${place === "before" ? "top-0" : "bottom-0"}`}>
      <span className="absolute -left-0.5 -top-[3px] h-2 w-2 rounded-full bg-indigo-500" />
    </span>
  );
}

/**
 * Up / down drag-and-drop of task rows (native HTML5 drag events).
 * `onMove(taskId, target)` runs on drop, where target is
 *   { id, place: "before" | "after" }  — next to another task (and into that task's department), or
 *   { group: departmentId }            — onto a department header: to the top of that department.
 * Tasks can't be dropped into "No Department" (department_id null): every task needs a department.
 */
export function useTaskDrag({ enabled, onMove }) {
  const [dragId, setDragId] = useState(null);
  const [over, setOver] = useState(null);

  const reset = () => {
    setDragId(null);
    setOver(null);
  };

  const setTarget = (next) =>
    setOver((prev) =>
      prev && next && prev.id === next.id && prev.place === next.place && prev.group === next.group ? prev : next
    );

  const drop = (e) => {
    e.preventDefault();
    if (dragId !== null && over) onMove(dragId, over);
    reset();
  };

  const rowProps = (task) => {
    if (!enabled) return {};
    return {
      draggable: true,
      onDragStart: (e) => {
        e.dataTransfer.effectAllowed = "move";
        e.dataTransfer.setData("text/plain", String(task.id)); // Firefox won't start a drag without data
        setDragId(task.id);
      },
      onDragEnd: reset,
      onDragOver: (e) => {
        if (dragId === null) return;
        if (task.department_id == null) {
          setTarget(null);
          return;
        }
        e.preventDefault();
        e.dataTransfer.dropEffect = "move";
        const r = e.currentTarget.getBoundingClientRect();
        setTarget({ id: task.id, place: e.clientY < r.top + r.height / 2 ? "before" : "after" });
      },
      onDrop: drop,
    };
  };

  const groupProps = (group) => {
    if (!enabled || group.id === null) return {};
    return {
      onDragOver: (e) => {
        if (dragId === null) return;
        e.preventDefault();
        e.dataTransfer.dropEffect = "move";
        setTarget({ group: group.id });
      },
      onDrop: drop,
    };
  };

  return {
    enabled,
    dragId,
    rowProps,
    groupProps,
    /** "before" / "after" when the drop line belongs on this task's row */
    lineFor: (task) => (over && over.id === task.id && task.id !== dragId ? over.place : null),
    isGroupTarget: (group) => Boolean(over && over.group === group.id),
  };
}
