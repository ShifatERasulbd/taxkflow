// components/mytasks/MyStatCard.jsx
import { TrendingUp } from "lucide-react";

export default function MyStatCard({ stat }) {
  const Icon = stat.icon;
  return (
    <div className={`relative overflow-hidden rounded-2xl border bg-gradient-to-br p-4 shadow-sm ${stat.card}`}>
      {stat.change && (
        <span className={`absolute right-3 top-3 inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold ${stat.badge}`}>
          <TrendingUp size={11} /> {stat.change}
        </span>
      )}

      <div className="flex items-center gap-3">
        <div className={`flex h-12 w-12 items-center justify-center rounded-full border-2 bg-white shadow-sm ${stat.iconBg}`}>
          <Icon size={22} />
        </div>
        <div>
          <p className="text-sm text-slate-500">{stat.label}</p>
          <p className="text-3xl font-bold leading-tight text-slate-900">{stat.value}</p>
        </div>
      </div>

      <svg viewBox="0 0 200 30" preserveAspectRatio="none" className="pointer-events-none absolute inset-x-0 bottom-0 h-8 w-full opacity-60">
        <path d="M0 22 C30 8, 60 28, 100 16 S170 6, 200 14 L200 30 L0 30 Z" fill={stat.wave} fillOpacity="0.35" />
      </svg>
    </div>
  );
}