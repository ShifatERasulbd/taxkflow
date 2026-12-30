// components/task/projects/UpcomingMilestonesCard.jsx
import { Link } from "react-router-dom";
import { Card } from "@/components/task/overview";
import { fmtDate } from "./constants";

const DOTS = ["bg-blue-500", "bg-orange-500", "bg-amber-400"];

/** `items` = overview.milestones: [{ id, title, date }] (next open deadlines) */
export default function UpcomingMilestonesCard({ items = [], className = "" }) {
  return (
    <Card className={`p-6 ${className}`}>
      <div className="mb-3 flex items-center justify-between">
        <h3 className="text-lg font-bold text-slate-900">Upcoming Milestones</h3>
        <Link to="/task/projects/milestones" className="text-xs font-semibold text-indigo-600 hover:underline">View All →</Link>
      </div>

      {items.length === 0 ? (
        <p className="py-8 text-center text-sm text-slate-400">No upcoming deadlines.</p>
      ) : (
        <ul className="divide-y divide-slate-100">
          {items.map((m, i) => (
            <li key={m.id} className="flex items-center gap-3 py-3.5">
              <span className={`h-2.5 w-2.5 shrink-0 rounded-full ${DOTS[i % DOTS.length]}`} />
              <p className="min-w-0 flex-1 truncate text-sm font-medium text-slate-800">{m.title}</p>
              <span className="shrink-0 text-sm text-slate-500">{fmtDate(m.date)}</span>
            </li>
          ))}
        </ul>
      )}
    </Card>
  );
}
