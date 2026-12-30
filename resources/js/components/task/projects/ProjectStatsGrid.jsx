// components/task/projects/ProjectStatsGrid.jsx
import { AlertTriangle, CheckSquare, FolderKanban, Package } from "lucide-react";
import { StatCard } from "@/components/task/overview";

const CARDS = [
  { key: "total", label: "Total Projects", icon: FolderKanban,
    card: "from-violet-50 to-white border-violet-100", iconBg: "bg-violet-100 text-violet-600", badge: "bg-emerald-50 text-emerald-600" },
  { key: "in_progress", label: "In Progress", icon: Package,
    card: "from-blue-50 to-white border-blue-100", iconBg: "bg-blue-100 text-blue-600", badge: "bg-emerald-50 text-emerald-600" },
  { key: "completed", label: "Completed", icon: CheckSquare,
    card: "from-emerald-50 to-white border-emerald-100", iconBg: "bg-emerald-100 text-emerald-600", badge: "bg-emerald-50 text-emerald-600" },
  { key: "overdue", label: "Overdue", icon: AlertTriangle,
    card: "from-rose-50 to-white border-rose-100", iconBg: "bg-rose-100 text-rose-500", badge: "bg-rose-50 text-rose-500" },
];

/** `counts` / `recent` come from GET /api/projects/overview (counts, new_last_30_days) */
export default function ProjectStatsGrid({ counts = {}, recent = {} }) {
  return (
    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
      {CARDS.map((c) => (
        <StatCard
          key={c.key}
          stat={{
            ...c,
            value: counts[c.key] ?? 0,
            change: `+${recent[c.key] ?? 0}`,
            hint: "Added in the last 30 days",
          }}
        />
      ))}
    </div>
  );
}
