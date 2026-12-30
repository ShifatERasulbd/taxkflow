// Values must match ProjectTask::STATUSES on the backend
export const TASK_STATUS = {
  completed:   { label: "Completed",   pill: "bg-emerald-50 text-emerald-600", bar: "bg-emerald-200 text-emerald-900 border-emerald-300" },
  in_progress: { label: "In Progress", pill: "bg-blue-50 text-blue-600",       bar: "bg-blue-100 text-blue-900 border-blue-200" },
  pending:     { label: "Pending",     pill: "bg-orange-50 text-orange-500",   bar: "bg-orange-200 text-orange-900 border-orange-300" },
};

export const TASK_STATUS_OPTIONS = [
  { value: "pending", label: "Pending" },
  { value: "in_progress", label: "In Progress" },
  { value: "completed", label: "Completed" },
];

/** Department `tone` (set on the Departments page) → the group's dot / summary bar colour */
const TONES = {
  violet: "bg-violet-500",
  blue: "bg-blue-500",
  orange: "bg-orange-500",
  pink: "bg-pink-500",
  teal: "bg-teal-500",
};
export const toneClass = (tone) => TONES[tone] ?? "bg-slate-400";

const AV = ["bg-violet-200 text-violet-800", "bg-rose-200 text-rose-800", "bg-sky-200 text-sky-800", "bg-amber-200 text-amber-800"];
export const avatarClass = (s = "") => AV[[...s].reduce((a, c) => a + c.charCodeAt(0), 0) % AV.length];

export const parseDate = (s) => new Date(`${String(s).slice(0, 10)}T00:00:00`);
export const fmtShort = (s) =>
  s ? parseDate(s).toLocaleDateString("en-US", { month: "short", day: "2-digit", year: "numeric" }) : "—";

const byOrder = (a, b) => a.sort_order - b.sort_order || a.id - b.id;

/** One department's tasks in their drag-and-drop order (`null` = tasks whose department was deleted) */
export const tasksOf = (tasks, departmentId) =>
  tasks.filter((t) => (t.department_id ?? null) === departmentId).sort(byOrder);

/**
 * Tasks grouped under their department: [{ id, name, tone, tasks }], departments in Departments-page
 * order, with tasks whose department was deleted last under "No Department".
 */
export function groupByDepartment(tasks) {
  const groups = new Map();
  for (const t of tasks) {
    const id = t.department_id ?? null;
    if (!groups.has(id)) {
      groups.set(id, { id, name: t.department?.name ?? "No Department", tone: t.department?.tone ?? null, tasks: [] });
    }
    groups.get(id).tasks.push(t);
  }
  return [...groups.values()]
    .map((g) => ({ ...g, tasks: g.tasks.sort(byOrder) }))
    .sort((a, b) => (a.id === null) - (b.id === null) || a.id - b.id);
}
