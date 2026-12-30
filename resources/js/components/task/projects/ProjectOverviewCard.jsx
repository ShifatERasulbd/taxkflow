// components/task/projects/ProjectOverviewCard.jsx
import { Card } from "@/components/task/overview";
import ProjectProgressRing from "./ProjectProgressRing";

const LEGEND = [
  { key: "completed", label: "Completed", dot: "bg-emerald-500" },
  { key: "in_progress", label: "In Progress", dot: "bg-blue-500" },
  { key: "pending", label: "Planning", dot: "bg-violet-400" },
  { key: "on_hold", label: "On Hold", dot: "bg-amber-400" },
  { key: "overdue", label: "Overdue", dot: "bg-rose-500" },
];

export default function ProjectOverviewCard({ counts = {}, percent = 0, className = "" }) {
  return (
    <Card className={`p-6 ${className}`}>
      <h3 className="mb-4 text-lg font-bold text-slate-900">Project Overview</h3>
      <div className="flex flex-wrap items-center justify-center gap-8 py-2">
        <ProjectProgressRing percent={percent} />
        <ul className="min-w-[180px] space-y-4">
          {LEGEND.map((l) => (
            <li key={l.key} className="flex items-center justify-between gap-6 text-sm">
              <span className="flex items-center gap-3 text-slate-700">
                <span className={`h-3 w-3 rounded-full ${l.dot}`} /> {l.label}
              </span>
              <span className="font-bold text-slate-900">{counts[l.key] ?? 0}</span>
            </li>
          ))}
        </ul>
      </div>
    </Card>
  );
}
