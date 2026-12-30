// components/overview/RecentActivityCard.jsx
import { Link } from "react-router-dom";
import { Activity, Check, Pencil, Plus } from "lucide-react";
import Card from "./Card";

const KINDS = {
  updated: { icon: Pencil, cls: "bg-violet-100 text-violet-600" },
  completed: { icon: Check, cls: "bg-emerald-500 text-white" },
  created: { icon: Plus, cls: "bg-indigo-100 text-indigo-600" },
};

/** items: [{ id, kind, title, sub, time }] */
export default function RecentActivityCard({ items = [], className = "" }) {
  return (
    <Card className={`p-5 ${className}`}>
      <div className="mb-3 flex items-center justify-between">
        <h3 className="flex items-center gap-2 font-semibold text-slate-900">
          <Activity size={18} className="text-indigo-500" /> Recent Activity
        </h3>
        <Link to="/task/my-tasks" className="text-xs font-medium text-indigo-600 hover:underline">View All →</Link>
      </div>
      {items.length === 0 ? (
        <p className="py-8 text-center text-sm text-slate-400">No recent activity.</p>
      ) : (
        <ul className="space-y-4">
          {items.map((a) => {
            const { icon: Icon, cls } = KINDS[a.kind] ?? KINDS.updated;
            return (
              <li key={a.id} className="flex items-center gap-3">
                <span className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-full ${cls}`}>
                  <Icon size={16} />
                </span>
                <div className="min-w-0 flex-1">
                  <p className="text-sm font-semibold text-slate-800">{a.title}</p>
                  <p className="truncate text-xs text-slate-500">{a.sub}</p>
                </div>
                <span className="shrink-0 text-xs text-slate-500">{a.time}</span>
              </li>
            );
          })}
        </ul>
      )}
    </Card>
  );
}