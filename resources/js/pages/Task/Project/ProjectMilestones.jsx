// resources/js/pages/Task/Project/ProjectMilestones.jsx
import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { AlertTriangle, CalendarClock } from "lucide-react";

import { Card } from "@/components/task/overview";
import { STATUS_STYLES, daysFrom, fmtDate, statusLabel } from "@/components/task/projects/constants";
import Preloader from "@/components/Preloader";
import { useAppContext } from "@/context/AppContext";
import { fetchProjectMilestones } from "./api";

const plural = (n, word) => `${n} ${word}${n === 1 ? "" : "s"}`;

function dueText(date) {
  const d = daysFrom(date);
  if (d === 0) return "Due today";
  if (d === 1) return "Due tomorrow";
  return d > 0 ? `${plural(d, "day")} left` : `${plural(-d, "day")} overdue`;
}

function MilestoneSection({ title, icon: Icon, tone, items, empty, canEdit }) {
  return (
    <Card className="p-6">
      <div className="mb-3 flex items-center gap-3">
        <span className={`flex h-9 w-9 items-center justify-center rounded-xl ${tone.icon}`}>
          <Icon size={18} />
        </span>
        <h3 className="text-lg font-bold text-slate-900">{title}</h3>
        <span className="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">{items.length}</span>
      </div>

      {items.length === 0 ? (
        <p className="py-6 text-center text-sm text-slate-400">{empty}</p>
      ) : (
        <ul className="divide-y divide-slate-100">
          {items.map((p) => (
            <li key={p.id} className="flex flex-wrap items-center gap-3 py-3.5">
              <span className={`h-2.5 w-2.5 shrink-0 rounded-full ${tone.dot}`} />
              <div className="min-w-0 flex-1">
                {canEdit ? (
                  <Link to={`/task/projects/${p.id}/edit`} className="block truncate text-sm font-medium text-slate-800 hover:underline">
                    {p.name} – Deadline
                  </Link>
                ) : (
                  <p className="truncate text-sm font-medium text-slate-800">{p.name} – Deadline</p>
                )}
                {p.organization && <p className="truncate text-xs text-slate-400">{p.organization}</p>}
              </div>
              <span className={`rounded-full px-3 py-1 text-xs font-medium ${STATUS_STYLES[p.status] ?? ""}`}>
                {statusLabel(p.status)}
              </span>
              <div className="w-32 shrink-0 text-right">
                <p className="text-sm text-slate-700">{fmtDate(p.end_date)}</p>
                <p className={`text-xs ${tone.text}`}>{dueText(p.end_date)}</p>
              </div>
            </li>
          ))}
        </ul>
      )}
    </Card>
  );
}

export default function ProjectMilestones() {
  const { setPageTitle, can } = useAppContext();
  const [data, setData] = useState(null);
  const [error, setError] = useState("");

  useEffect(() => {
    setPageTitle("Project Milestones");
  }, [setPageTitle]);

  useEffect(() => {
    let ignore = false;
    fetchProjectMilestones()
      .then((d) => !ignore && setData(d))
      .catch((e) => !ignore && setError(e.message || "Failed to load milestones."));
    return () => {
      ignore = true;
    };
  }, []);

  if (error) return <p className="p-6 text-sm text-destructive">{error}</p>;

  if (!data) {
    return (
      <div className="relative min-h-[calc(100vh-220px)] overflow-hidden rounded-2xl bg-background">
        <Preloader message="Loading Milestones..." fullScreen={false} />
      </div>
    );
  }

  const canEdit = can("update", "projects");
  // Re-split on the viewer's local date (the server splits on its own UTC date), so this page
  // agrees with the "(Overdue)" marks on All Projects. Both lists are already sorted by deadline.
  const all = [...(data.overdue ?? []), ...(data.upcoming ?? [])];
  const overdue = all.filter((p) => daysFrom(p.end_date) < 0);
  const upcoming = all.filter((p) => daysFrom(p.end_date) >= 0);

  return (
    <div className="space-y-6 p-6">
      <div className="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-slate-900">Milestones</h1>
          <p className="text-sm text-slate-500">Deadlines of every project that isn't completed yet.</p>
        </div>
        <Link to="/task/projects" className="text-sm font-semibold text-indigo-600 hover:underline">
          ← Back to Projects
        </Link>
      </div>

      <MilestoneSection
        title="Overdue"
        icon={AlertTriangle}
        tone={{ icon: "bg-rose-100 text-rose-500", dot: "bg-rose-500", text: "text-rose-500" }}
        items={overdue}
        empty="No overdue projects. Nice work!"
        canEdit={canEdit}
      />
      <MilestoneSection
        title="Upcoming"
        icon={CalendarClock}
        tone={{ icon: "bg-blue-100 text-blue-600", dot: "bg-blue-500", text: "text-slate-400" }}
        items={upcoming}
        empty="No upcoming deadlines."
        canEdit={canEdit}
      />
    </div>
  );
}
