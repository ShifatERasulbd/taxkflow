// components/mytasks/KanbanColumn.jsx
import { useState } from "react";
import { ListTodo, Loader, CheckCircle2 } from "lucide-react";
import TaskCard from "./TaskCard";
import { SUBTASK_DRAG } from "./SubtaskList";

const ICONS = { pending: ListTodo, in_progress: Loader, completed: CheckCircle2 };

export default function KanbanColumn({
  column, tasks, subtasksOf, onMove, today, draggingId, onDragStart, onDragEnd, onDropTask, onOpen, onEdit, onSplit, onAttach, onReorder, canDrag = true,
}) {
  const [over, setOver] = useState(false);
  const Icon = ICONS[column.key];

  return (
    <div
      onDragOver={(e) => {
        // A sub-task only moves inside its own card
        if (e.dataTransfer.types.includes(SUBTASK_DRAG)) return;
        e.preventDefault();
        setOver(true);
      }}
      onDragLeave={() => setOver(false)}
      onDrop={(e) => { e.preventDefault(); setOver(false); onDropTask(e, column.key); }}
      className={`flex min-h-[420px] flex-col rounded-2xl border p-2 transition ${column.wrap} ${
        over ? "ring-2 ring-indigo-300" : ""
      }`}
    >
      <div className={`mb-3 flex items-center gap-2 rounded-xl px-3 py-2.5 ${column.head}`}>
        <span className={`flex h-7 w-7 items-center justify-center rounded-lg ${column.iconBg}`}>
          <Icon size={15} />
        </span>
        <h3 className="text-sm font-semibold text-slate-800">{column.title}</h3>
        <span className={`text-sm font-semibold ${column.count}`}>{tasks.length}</span>
      </div>

      <div className="flex-1 space-y-3 px-1">
        {tasks.length === 0 && <p className="py-6 text-center text-xs text-slate-400">No tasks here.</p>}
        {tasks.map((t) => (
          <TaskCard
            key={t.id}
            task={t}
            subtasks={subtasksOf?.get(t.id) ?? []}
            onMove={onMove}
            today={today}
            dragging={draggingId === t.id}
            onDragStart={onDragStart}
            onDragEnd={onDragEnd}
            onOpen={onOpen}
            onEdit={onEdit}
            onSplit={onSplit}
            onAttach={onAttach}
            onReorder={onReorder}
            canDrag={canDrag}
          />
        ))}
      </div>
    </div>
  );
}
