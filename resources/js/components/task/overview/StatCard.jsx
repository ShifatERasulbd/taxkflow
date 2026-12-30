// components/overview/StatCard.jsx
const PATHS = {
  wave: "M2 16 C10 6 16 20 26 12 S42 4 58 10",
  up: "M2 20 C12 18 18 12 28 14 S44 6 58 2",
};

export default function StatCard({ stat }) {
  const Icon = stat.icon;
  return (
    <div className={`flex items-center justify-between rounded-2xl border bg-gradient-to-br p-5 shadow-sm ${stat.gradient ? "shadow-violet-950/15" : ""} ${stat.card}`}>
      <div className="flex items-center gap-4">
        <div className={`flex h-14 w-14 shrink-0 items-center justify-center rounded-full shadow-sm ${stat.iconBg}`}>
          <Icon size={26} />
        </div>
        <div>
          <p className={`text-3xl font-bold leading-none ${stat.gradient ? "text-white" : "text-slate-900"}`}>{stat.value}</p>
          <p className={`mt-1.5 text-sm ${stat.gradient ? "text-white/75" : "text-slate-500"}`}>{stat.label}</p>
        </div>
      </div>
      <svg viewBox="0 0 60 24" className={`h-8 w-14 ${stat.line}`} fill="none" aria-hidden="true">
        <path d={PATHS[stat.spark] ?? PATHS.wave} stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" />
      </svg>
    </div>
  );
}