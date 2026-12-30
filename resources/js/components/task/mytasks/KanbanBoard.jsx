// components/mytasks/KanbanBoard.jsx
import { useMemo, useState } from "react";
import KanbanColumn from "./KanbanColumn";
import { COLUMNS } from "./data";

// The order they were dragged into, else by start date (as ProjectTask::subtasks)
const byPlannedOrder = (a, b) => (a.sort_order ?? 0) - (b.sort_order ?? 0) || (a.start_date ?? "").localeCompare(b.start_date ?? "") || a.id - b.id;

/**
 * Sub-tasks go inside their main task's card: { cards, subtasksOf }. A sub-task whose main task isn't on the board
 * (given to someone else, or outside the period shown) keeps a card of its own.
 */
function nest(tasks) {
  const ids = new Set(tasks.map((t) => t.id));
  const subtasksOf = new Map();
  const cards = [];

  tasks.forEach((t) => {
    if (t.parent_id && ids.has(t.parent_id)) {
      if (!subtasksOf.has(t.parent_id)) subtasksOf.set(t.parent_id, []);
      subtasksOf.get(t.parent_id).push(t);
    } else {
      cards.push(t);
    }
  });
  subtasksOf.forEach((list) => list.sort(byPlannedOrder));

  return { cards, subtasksOf };
}

// Tailwind needs literal class names, so map column count -> grid class.
const GRID_COLS = {
  1: "grid-cols-1",
  2: "md:grid-cols-2",
  3: "md:grid-cols-2 lg:grid-cols-3",
  4: "md:grid-cols-2 xl:grid-cols-4",
};

/**
 * Columns per status. Dropping a card on another column calls `onMove(task, status)`; without
 * `onMove` (no My Tasks → Update Status permission) the cards can't be dragged. `onEdit(task)` opens
 * Edit Task, offered on the cards of the tasks the user may edit (`task.can_edit`); `onSplit(task)` opens
 * "Split into sub-tasks" on the ones they may split (`task.can_split`).
 * `onAttach(task)` opens the files and links of a finished one (`task.can_attach`).
 * Sub-tasks show inside their main task's card, where `onMove` changes their status too, and
 * `onReorder(task, ids)` gets their new order when one is dragged up or down.
 */
export default function KanbanBoard({ tasks, today, onMove, onOpen, onEdit, onSplit, onAttach, onReorder }) {
  const [draggingId, setDraggingId] = useState(null);
  const { cards, subtasksOf } = useMemo(() => nest(tasks), [tasks]);

  const handleDragStart = (e, id) => {
    e.dataTransfer.setData("text/plain", String(id));
    e.dataTransfer.effectAllowed = "move";
    setDraggingId(id);
  };

  const handleDrop = (e, status) => {
    const id = Number(e.dataTransfer.getData("text/plain"));
    const task = tasks.find((t) => t.id === id);
    if (onMove && task && task.status !== status) onMove(task, status);
    setDraggingId(null);
  };

  return (
    <div className={`grid grid-cols-1 gap-4 ${GRID_COLS[COLUMNS.length] ?? GRID_COLS[4]}`}>
      {COLUMNS.map((col) => (
        <KanbanColumn
          key={col.key}
          column={col}
          tasks={cards.filter((t) => t.status === col.key)}
          subtasksOf={subtasksOf}
          onMove={onMove}
          today={today}
          draggingId={draggingId}
          onDragStart={handleDragStart}
          onDragEnd={() => setDraggingId(null)}
          onDropTask={handleDrop}
          onOpen={onOpen}
          onEdit={onEdit}
          onSplit={onSplit}
          onAttach={onAttach}
          onReorder={onReorder}
          canDrag={Boolean(onMove)}
        />
      ))}
    </div>
  );
}
