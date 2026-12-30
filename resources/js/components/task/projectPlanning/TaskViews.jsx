import { useState } from "react";
import { CornerDownRight, GripVertical, Sparkles } from "lucide-react";
import AttachmentList from "@/components/task/attachments/AttachmentList";
import { ParentLabel, SubtaskProgress } from "@/components/task/subtasks/SubtaskBits";
import { TASK_STATUS, fmtShort, toneClass } from "./planningData";
import { Avatar, RowActions, StatusPill } from "./taskBits";

// Drop line on a table row: an inset shadow on its cells (table rows can't hold a positioned line)
const LIST_LINE = {
  before: "[&>td]:shadow-[inset_0_2px_0_0_#6366f1]",
  after: "[&>td]:shadow-[inset_0_-2px_0_0_#6366f1]",
};

/** Flat table in department order; rows drag up / down (and into another department) like the Gantt. */
export function ListView({ groups, drag, onOpen, onEdit, onDelete, onSplit, emptyText }) {
  const rows = groups.flatMap((g) => g.tasks.map((t) => ({ task: t, group: g })));
  const hasActions = Boolean(onEdit || onDelete || onSplit);
  return (
    <div className="overflow-x-auto">
      <table className="w-full text-left text-sm">
        <thead className="text-xs uppercase text-slate-400">
          <tr>
            <th className="w-6" />
            <th className="py-2">Task</th>
            <th>Department</th>
            <th>Assignee</th>
            <th>Status</th>
            <th>Start Date</th>
            <th>Due Date</th>
            {hasActions && <th className="text-right">Actions</th>}
          </tr>
        </thead>
        <tbody className="divide-y divide-slate-100">
          {rows.length === 0 && <tr><td colSpan={8} className="py-8 text-center text-slate-400">{emptyText}</td></tr>}
          {rows.map(({ task: t, group: g }) => {
            const line = drag.lineFor(t);
            return (
              <tr key={t.id} {...drag.rowProps(t)}
                className={`group/row hover:bg-slate-50 ${drag.dragId === t.id ? "opacity-40" : ""} ${line ? LIST_LINE[line] : ""}`}>
                <td className="w-6 pl-1">
                  {drag.enabled && <GripVertical size={14} className="cursor-grab text-slate-300 opacity-0 group-hover/row:opacity-100" />}
                </td>
                <td className="py-3">
                  <span className={`flex items-center gap-1.5 ${t.parent_id ? "pl-4" : ""}`}>
                    {t.parent_id && <CornerDownRight size={13} className="shrink-0 text-indigo-400" />}
                    <button type="button" onClick={() => onOpen?.(t)} title={t.parent ? `Sub-task of ${t.parent.name}` : undefined}
                      className={`text-left font-medium ${t.parent_id ? "text-slate-600" : "text-slate-800"} ${onOpen ? "hover:text-indigo-600" : "cursor-default"}`}>
                      {t.name}
                    </button>
                    <SubtaskProgress done={t.subtasks?.completed} total={t.subtasks?.total} />
                  </span>
                  <AttachmentList attachments={t.attachments} className={`mt-1 ${t.parent_id ? "pl-9" : ""}`} />
                </td>
                <td className="text-slate-500">
                  <span className="flex items-center gap-2">
                    <span className={`h-2 w-2 shrink-0 rounded-full ${toneClass(g.tone)}`} /> {g.name}
                  </span>
                </td>
                <td><Avatar user={t.assignee} /></td>
                <td><StatusPill status={t.status} /></td>
                <td className="whitespace-nowrap text-slate-500">{fmtShort(t.start_date)}</td>
                <td className="whitespace-nowrap text-slate-500">{fmtShort(t.due_date)}</td>
                {hasActions && (
                  <td><RowActions task={t} onEdit={onEdit} onDelete={onDelete} onSplit={onSplit} className="justify-end" /></td>
                )}
              </tr>
            );
          })}
        </tbody>
      </table>
    </div>
  );
}

/**
 * One column per status; dropping a card on another column changes its status (`onStatusChange`).
 * A sub-task's card names the task it was split from; `onSplit` adds the ✨ button on the ones that can be split.
 */
export function BoardView({ groups, onOpen, onStatusChange, onSplit, emptyText }) {
  const [dragId, setDragId] = useState(null);
  const [overCol, setOverCol] = useState(null);
  const tasks = groups.flatMap((g) => g.tasks.map((t) => ({ ...t, group: g })));

  const reset = () => {
    setDragId(null);
    setOverCol(null);
  };

  if (tasks.length === 0) return <p className="py-8 text-center text-sm text-slate-400">{emptyText}</p>;

  return (
    <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
      {Object.entries(TASK_STATUS).map(([key, st]) => {
        const col = tasks.filter((t) => t.status === key);
        const dropProps = onStatusChange
          ? {
              onDragOver: (e) => {
                if (dragId === null) return;
                e.preventDefault();
                e.dataTransfer.dropEffect = "move";
                if (overCol !== key) setOverCol(key);
              },
              onDrop: (e) => {
                e.preventDefault();
                const task = tasks.find((t) => t.id === dragId);
                if (task && task.status !== key) onStatusChange(task, key);
                reset();
              },
            }
          : {};
        return (
          <div key={key} {...dropProps}
            className={`rounded-xl p-3 transition-colors ${overCol === key ? "bg-indigo-50 ring-2 ring-indigo-200" : "bg-slate-50"}`}>
            <div className="mb-3 flex items-center justify-between">
              <span className={`rounded-md px-2 py-0.5 text-xs font-medium ${st.pill}`}>{st.label}</span>
              <span className="text-xs text-slate-400">{col.length}</span>
            </div>
            <div className="min-h-16 space-y-2">
              {col.map((t) => (
                <div key={t.id}
                  draggable={Boolean(onStatusChange)}
                  onDragStart={(e) => {
                    e.dataTransfer.effectAllowed = "move";
                    e.dataTransfer.setData("text/plain", String(t.id));
                    setDragId(t.id);
                  }}
                  onDragEnd={reset}
                  onClick={() => onOpen?.(t)}
                  className={`rounded-lg border border-slate-100 bg-white p-3 shadow-sm ${onStatusChange ? "cursor-grab" : ""} ${onOpen ? "hover:border-indigo-200" : ""} ${dragId === t.id ? "opacity-40" : ""}`}>
                  <ParentLabel parent={t.parent} className="mb-1" />
                  <div className="flex items-start justify-between gap-2">
                    <p className="text-sm font-medium text-slate-800">{t.name}</p>
                    {onSplit && t.can_split && (
                      <button type="button" title="Split into sub-tasks" aria-label={`Split ${t.name} into sub-tasks`}
                        onClick={(e) => { e.stopPropagation(); onSplit(t); }}
                        className="-mr-1 -mt-1 shrink-0 rounded-md p-1 text-slate-400 hover:bg-indigo-50 hover:text-indigo-600">
                        <Sparkles size={13} />
                      </button>
                    )}
                  </div>
                  <p className="mt-0.5 flex items-center gap-1.5 text-xs text-slate-400">
                    <span className={`h-1.5 w-1.5 rounded-full ${toneClass(t.group.tone)}`} /> {t.group.name}
                  </p>
                  <AttachmentList attachments={t.attachments} className="mt-2" />
                  <div className="mt-3 flex items-center justify-between">
                    <Avatar user={t.assignee} />
                    <span className="flex items-center gap-1.5">
                      <SubtaskProgress done={t.subtasks?.completed} total={t.subtasks?.total} />
                      <span className="text-xs text-slate-500">{fmtShort(t.due_date)}</span>
                    </span>
                  </div>
                </div>
              ))}
            </div>
          </div>
        );
      })}
    </div>
  );
}
