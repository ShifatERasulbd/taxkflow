// components/mytasks/MyTasksHeader.jsx
import { Link } from "react-router-dom";
import { CheckSquare, Calendar, Plus } from "lucide-react";
import { PERIODS } from "./data";

/**
 * `onCreate` (left out for roles without the Create Task page) shows the Create Task button;
 * `showCalendar` (the Calendar page) shows the calendar shortcut.
 */
export default function MyTasksHeader({ period, onPeriodChange, onCreate, showCalendar = true }) {
  return (
    <div className="flex flex-wrap items-start justify-between gap-4">
      <div className="flex items-center gap-4">
        <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-indigo-600 text-white shadow">
          <CheckSquare size={24} />
        </div>
        <div>
          <h1 className="text-2xl font-bold text-slate-900">My Tasks</h1>
          <p className="text-sm text-slate-500">Track and manage your tasks with ease.</p>
        </div>
      </div>

      <div className="flex items-center gap-2">
        <div className="flex rounded-full border border-slate-200 bg-white p-1 shadow-sm">
          {PERIODS.map((p) => (
            <button
              key={p}
              onClick={() => onPeriodChange(p)}
              className={`rounded-full px-5 py-1.5 text-sm font-medium transition ${
                period === p ? "bg-indigo-600 text-white shadow" : "text-slate-600 hover:bg-slate-50"
              }`}
            >
              {p}
            </button>
          ))}
        </div>
        {showCalendar && (
          <Link
            to="/task/calendar"
            title="Open the calendar"
            aria-label="Open the calendar"
            className="flex h-10 w-10 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-600 shadow-sm hover:bg-slate-50"
          >
            <Calendar size={18} />
          </Link>
        )}
        {onCreate && (
          <button onClick={onCreate}
            className="flex h-10 items-center gap-2 rounded-xl bg-indigo-600 px-5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700">
            <Plus size={16} /> Create Task
          </button>
        )}
      </div>
    </div>
  );
}