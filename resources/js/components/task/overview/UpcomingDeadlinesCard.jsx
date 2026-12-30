// components/overview/UpcomingDeadlinesCard.jsx
import { Link } from "react-router-dom";
import { CalendarDays, ChevronRight } from "lucide-react";
import Card from "./Card";

/** items: [{ id, title, sub, date, dot, today (urgent) }] */
export default function UpcomingDeadlinesCard({ items = [], className = "" }) {
  return (
    <Card className={`p-5 ${className}`}>
      <div className="mb-3 flex items-center justify-between">
        <h3 className="flex items-center gap-2 font-semibold text-slate-900">
          <CalendarDays size={18} className="text-indigo-500" /> Upcoming Deadlines
        </h3>
        <Link to="/task/calendar" className="text-xs font-medium text-indigo-600 hover:underline">View All →</Link>
      </div>
      {items.length === 0 ? (
        <p className="py-8 text-center text-sm text-slate-400">No open tasks with a due date.</p>
      ) : (
        <ul className="divide-y divide-slate-100">
          {items.map((d) => (
            <li key={d.id} className="flex items-center gap-3 py-3">
              <span className={`h-2.5 w-2.5 shrink-0 rounded-full ${d.dot}`} />
              <div className="min-w-0 flex-1">
                <p className="truncate text-sm font-semibold text-slate-800">{d.title}</p>
                <p className="truncate text-xs text-slate-500">{d.sub}</p>
              </div>
              <span
                className={`shrink-0 rounded-full px-3 py-1 text-xs font-medium ${
                  d.today ? "bg-rose-50 text-rose-500" : "bg-indigo-50 text-indigo-600"
                }`}
              >
                {d.date}
              </span>
              <Link
                to="/task/calendar"
                aria-label="Open the calendar"
                className="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-slate-50 text-slate-500 hover:bg-indigo-50 hover:text-indigo-600"
              >
                <ChevronRight size={15} />
              </Link>
            </li>
          ))}
        </ul>
      )}
    </Card>
  );
}