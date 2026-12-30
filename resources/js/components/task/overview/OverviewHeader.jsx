// components/overview/OverviewHeader.jsx
import { Link } from "react-router-dom";
import { CheckSquare, Calendar } from "lucide-react";
import { PERIODS } from "./data";

export default function OverviewHeader({ period, onPeriodChange }) {
  return (
    <div className="flex flex-wrap items-start justify-between gap-4">
      <div className="flex items-center gap-4">
        <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-indigo-600 text-white shadow">
          <CheckSquare size={24} />
        </div>
        <div>
          <h1 className="text-2xl font-bold text-slate-900">Task Management</h1>
          <p className="text-sm text-slate-500">Track, manage and complete your tasks efficiently.</p>
        </div>
      </div>

      <div className="flex items-center gap-2">
        <div className="flex rounded-xl border border-slate-200 bg-white p-1 shadow-sm">
          {PERIODS.map((p) => (
            <button
              key={p}
              onClick={() => onPeriodChange(p)}
              className={`rounded-lg px-4 py-1.5 text-sm font-medium transition ${
                period === p ? "bg-indigo-600 text-white shadow" : "text-slate-600 hover:bg-slate-50"
              }`}
            >
              {p}
            </button>
          ))}
        </div>
        <Link
          to="/task/calendar"
          title="Open the calendar"
          aria-label="Open the calendar"
          className="flex h-10 w-10 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-600 shadow-sm hover:bg-slate-50"
        >
          <Calendar size={18} />
        </Link>
      </div>
    </div>
  );
}