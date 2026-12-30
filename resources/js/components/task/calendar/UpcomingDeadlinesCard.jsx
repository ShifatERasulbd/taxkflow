// components/calendar/UpcomingDeadlinesCard.jsx
import { Clock } from "lucide-react";
import { initials } from "@/components/task/projects/constants";
import { Card } from "../overview";
import { dueLabel, taskState, STATUS_META, TONES } from "./data";

/** The next open tasks by due date (overdue first); picking one jumps the calendar to its due date */
export default function UpcomingDeadlinesCard({ tasks, today, onPick }) {
  return (
    <Card className="p-5">
      <div className="mb-4 flex items-center justify-between">
        <h3 className="flex items-center gap-2 font-semibold text-slate-900">
          <span className="flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600">
            <Clock size={16} />
          </span>
          Upcoming Deadlines
        </h3>
      </div>

      {tasks.length === 0 ? (
        <p className="py-4 text-center text-sm text-slate-400">No open tasks with a due date.</p>
      ) : (
        <ul className="space-y-1">
          {tasks.map((t) => {
            const state = taskState(t, today);
            const urgent = state === "overdue" || t.due_date === today;
            return (
              <li key={t.id}>
                <button
                  onClick={() => onPick(t)}
                  className="flex w-full items-center gap-3 rounded-xl px-2 py-2 text-left transition hover:bg-indigo-50/60"
                >
                  <span
                    title={t.assignee?.name}
                    className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-indigo-100 text-xs font-semibold text-indigo-700"
                  >
                    {initials(t.assignee?.name ?? "")}
                  </span>
                  <span className="min-w-0 flex-1">
                    <span className="block truncate text-sm font-semibold text-slate-800">{t.name}</span>
                    <span className={`block truncate text-xs ${urgent ? "font-medium text-rose-500" : "text-slate-500"}`}>
                      {dueLabel(t, today)}
                      {t.project ? ` · ${t.project.name}` : ""}
                    </span>
                  </span>
                  <span className={`h-2.5 w-2.5 shrink-0 rounded-full ${TONES[STATUS_META[state]?.tone ?? "amber"].dot}`} />
                </button>
              </li>
            );
          })}
        </ul>
      )}
    </Card>
  );
}
