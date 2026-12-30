// components/overview/MyTasksCard.jsx
import { useMemo, useState } from "react";
import { Link } from "react-router-dom";
import { CalendarDays, Check, CheckSquare, MoreVertical } from "lucide-react";
import Card from "./Card";
import { bucket, shortDate } from "./data";

const PRIORITY = {
  high: "bg-rose-50 text-rose-500",
  medium: "bg-amber-50 text-amber-600",
  low: "bg-sky-50 text-sky-600",
};

const FILTERS = [
  { key: "all", label: "All" },
  { key: "pending", label: "Pending" },
  { key: "overdue", label: "Overdue" },
  { key: "completed", label: "Completed" },
];

/** tasks: the signed-in user's tasks */
export default function MyTasksCard({ tasks = [], today, limit = 5, className = "" }) {
  const [filter, setFilter] = useState("all");

  const counts = useMemo(() => {
    const c = { all: tasks.length, pending: 0, overdue: 0, completed: 0 };
    tasks.forEach((t) => { c[bucket(t, today)] += 1; });
    return c;
  }, [tasks, today]);

  const rows = useMemo(
    () =>
      tasks
        .filter((t) => filter === "all" || bucket(t, today) === filter)
        .sort((a, b) => (a.status === "completed") - (b.status === "completed") || (a.due_date ?? "").localeCompare(b.due_date ?? ""))
        .slice(0, limit),
    [tasks, filter, today, limit]
  );

  return (
    <Card className={`p-5 ${className}`}>
      <div className="mb-3 flex items-center justify-between">
        <h3 className="flex items-center gap-2 font-semibold text-slate-900">
          <CheckSquare size={18} className="text-indigo-500" /> My Tasks
        </h3>
        <Link to="/task/my-tasks" className="text-xs font-medium text-indigo-600 hover:underline">View All →</Link>
      </div>

      <div className="mb-3 flex flex-wrap gap-2">
        {FILTERS.map((f) => (
          <button
            key={f.key}
            onClick={() => setFilter(f.key)}
            className={`rounded-full border px-4 py-1 text-xs font-medium transition ${
              filter === f.key
                ? "border-indigo-300 bg-indigo-50 text-indigo-700"
                : "border-transparent bg-slate-50 text-slate-600 hover:bg-indigo-50"
            }`}
          >
            {f.label} ({counts[f.key]})
          </button>
        ))}
      </div>

      {rows.length === 0 ? (
        <p className="py-8 text-center text-sm text-slate-400">No tasks here.</p>
      ) : (
        <ul className="divide-y divide-slate-100 border-t border-slate-100">
          {rows.map((t) => {
            const done = t.status === "completed";
            const pr = String(t.priority ?? "").toLowerCase();
            return (
              <li key={t.id} className="flex items-center gap-3 py-3">
                <span
                  className={`flex h-5 w-5 shrink-0 items-center justify-center rounded-full border ${
                    done ? "border-emerald-500 bg-emerald-500 text-white" : "border-slate-300"
                  }`}
                >
                  {done && <Check size={12} />}
                </span>
                <p className={`min-w-0 flex-1 truncate text-sm font-medium ${done ? "text-slate-400 line-through" : "text-slate-800"}`}>
                  {t.name}
                </p>
                {PRIORITY[pr] && (
                  <span className={`hidden rounded-full px-2.5 py-0.5 text-[11px] font-semibold capitalize sm:inline ${PRIORITY[pr]}`}>
                    {pr}
                  </span>
                )}
                <span className="flex w-20 shrink-0 items-center gap-1.5 text-xs text-slate-500">
                  <CalendarDays size={13} /> {shortDate(t.due_date)}
                </span>
                <Link to="/task/my-tasks" aria-label="Open My Tasks" className="text-slate-400 hover:text-slate-600">
                  <MoreVertical size={16} />
                </Link>
              </li>
            );
          })}
        </ul>
      )}
    </Card>
  );
}