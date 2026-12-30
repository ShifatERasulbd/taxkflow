import { CornerDownRight, ListTree, Sparkles } from "lucide-react";

/** "↳ <parent task>" on a task that was split from another (`parent`: { id, name }) */
export function ParentLabel({ parent, className = "" }) {
  if (!parent) return null;
  return (
    <span title={`Sub-task of ${parent.name}`} className={`flex min-w-0 items-center gap-1 text-[11px] text-indigo-500 ${className}`}>
      <CornerDownRight size={11} className="shrink-0" />
      <span className="truncate">{parent.name}</span>
    </span>
  );
}

/** "2/5": how many of a task's sub-tasks are done; nothing for a task that wasn't split */
export function SubtaskProgress({ done = 0, total = 0, className = "" }) {
  if (!total) return null;
  const complete = done >= total;
  return (
    <span title={`${done} of ${total} sub-tasks done`}
      className={`inline-flex shrink-0 items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-medium ${
        complete ? "bg-emerald-50 text-emerald-600" : "bg-indigo-50 text-indigo-600"} ${className}`}>
      <ListTree size={10} /> {done}/{total}
    </span>
  );
}

/** The ✨ button that opens SplitTaskDialog; stops the click from opening the card / row underneath */
export function SplitButton({ task, onSplit, className = "" }) {
  return (
    <button type="button" title="Split into sub-tasks" aria-label={`Split ${task.name} into sub-tasks`}
      onClick={(e) => { e.stopPropagation(); onSplit(task); }}
      className={`rounded-md p-1 text-slate-400 hover:bg-indigo-50 hover:text-indigo-600 ${className}`}>
      <Sparkles size={13} />
    </button>
  );
}
