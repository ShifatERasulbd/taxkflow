// components/task/projects/RecentProjectsCard.jsx
import { Link } from "react-router-dom";
import { MoreHorizontal } from "lucide-react";
import { Card } from "@/components/task/overview";
import { STATUS_ICONS, STATUS_STYLES, fmtRange, initials, statusLabel } from "./constants";

/** `items` = overview.recent: [{ id, name, status, organization, start_date, end_date }] */
export default function RecentProjectsCard({ items = [], canEdit = false, className = "" }) {
  return (
    <Card className={`p-6 ${className}`}>
      <div className="mb-3 flex items-center justify-between">
        <h3 className="text-lg font-bold text-slate-900">Recent Projects</h3>
        <Link to="/task/projects/all" className="text-xs font-semibold text-indigo-600 hover:underline">View All →</Link>
      </div>

      {items.length === 0 ? (
        <p className="py-8 text-center text-sm text-slate-400">No projects yet.</p>
      ) : (
        <ul className="divide-y divide-slate-100">
          {items.map((p) => {
            const { icon: Icon, bg } = STATUS_ICONS[p.status] ?? STATUS_ICONS.pending;
            return (
              <li key={p.id} className="flex items-center gap-4 py-4">
                <span className={`flex h-12 w-12 shrink-0 items-center justify-center rounded-xl ${bg}`}>
                  <Icon size={22} />
                </span>

                <div className="min-w-0 flex-1">
                  <p className="truncate text-sm font-semibold text-slate-900">{p.name}</p>
                  <p className="text-xs text-slate-400">{fmtRange(p.start_date, p.end_date)}</p>
                </div>

                <span className={`hidden shrink-0 rounded-full px-3 py-1 text-xs font-medium sm:inline-block ${STATUS_STYLES[p.status] ?? ""}`}>
                  {statusLabel(p.status)}
                </span>

                {p.organization && (
                  <span
                    title={p.organization}
                    className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full border-2 border-white bg-indigo-200 text-[10px] font-semibold text-indigo-800"
                  >
                    {initials(p.organization)}
                  </span>
                )}

                {canEdit && (
                  <Link
                    to={`/task/projects/${p.id}/edit`}
                    aria-label={`Edit ${p.name}`}
                    title="Edit project"
                    className="shrink-0 text-slate-400 hover:text-slate-700"
                  >
                    <MoreHorizontal size={18} />
                  </Link>
                )}
              </li>
            );
          })}
        </ul>
      )}
    </Card>
  );
}
