// components/overview/StatsGrid.jsx
import StatCard from "./StatCard";

export default function StatsGrid({ stats = [] }) {
  return (
    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
      {stats.map((s) => <StatCard key={s.label} stat={s} />)}
    </div>
  );
}