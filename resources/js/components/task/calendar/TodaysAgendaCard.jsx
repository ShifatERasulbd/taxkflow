// components/calendar/TodaysAgendaCard.jsx
import { Link } from "react-router-dom";
import { CalendarDays } from "lucide-react";
import { Card } from "../overview";
import { STATUS_META, TONES } from "./data";

/** The tasks on the selected day: due or repeating that day, and the ones running through it */
export default function TodaysAgendaCard({ date, isToday, items }) {
  const label = date.toLocaleDateString("en-US", { weekday: "short", month: "short", day: "numeric", year: "numeric" });

  return (
    <Card className="p-5">
      <div className="mb-1 flex items-center justify-between">
        <h3 className="flex items-center gap-2 font-semibold text-slate-900">
          <span className="flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600">
            <CalendarDays size={16} />
          </span>
          {isToday ? "Today" : "On this Day"}
        </h3>
        <Link to="/task/my-tasks" className="text-xs font-medium text-indigo-600 hover:underline">My Tasks →</Link>
      </div>
      <p className="mb-3 text-sm font-semibold text-slate-700">{label}</p>

      {items.length === 0 ? (
        <p className="py-6 text-center text-sm text-slate-400">No tasks on this day.</p>
      ) : (
        <ul className="space-y-4">
          {items.map((e) => {
            const meta = STATUS_META[e.state] ?? STATUS_META.pending;
            return (
              <li key={e.id} className="flex items-start gap-3">
                <span className={`mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full ${TONES[e.tone].dot}`} />
                <div className="min-w-0 flex-1">
                  <p className="truncate text-sm font-semibold text-slate-800">{e.title}</p>
                  <p className="truncate text-xs text-slate-500">
                    {e.task.project?.name ?? "Stand-alone task"}
                    {e.task.assignee ? ` · ${e.task.assignee.name}` : ""}
                  </p>
                </div>
                <span className={`shrink-0 rounded-full px-2.5 py-0.5 text-[11px] font-medium ${TONES[meta.tone].badge}`}>
                  {meta.label}
                </span>
              </li>
            );
          })}
        </ul>
      )}
    </Card>
  );
}
