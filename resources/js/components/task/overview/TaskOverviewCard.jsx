// components/overview/TaskOverviewCard.jsx
import { useState } from "react";
import { BarChart3 } from "lucide-react";
import Card from "./Card";
import { PERIODS } from "./data";

const R = 54;
const C = 2 * Math.PI * R;

function Donut({ stats }) {
  const { completed, pending, overdue, total } = stats;
  const percent = total ? Math.round((completed / total) * 100) : 0;
  const segs = [
    { n: completed, color: "#5B3FE4" },
    { n: pending, color: "#C9C2F7" },
    { n: overdue, color: "#F87171" },
  ];
  let acc = 0;
  return (
    <div className="relative h-36 w-36 shrink-0">
      <svg viewBox="0 0 140 140" className="h-full w-full -rotate-90">
        <circle cx="70" cy="70" r={R} fill="none" stroke="#EEF0F6" strokeWidth="14" />
        {total > 0 &&
          segs.map((s, i) => {
            const len = (s.n / total) * C;
            const el = (
              <circle
                key={i} cx="70" cy="70" r={R} fill="none" stroke={s.color} strokeWidth="14"
                strokeDasharray={`${len} ${C - len}`} strokeDashoffset={-acc}
              />
            );
            acc += len;
            return len > 0 ? el : null;
          })}
      </svg>
      <div className="absolute inset-0 flex flex-col items-center justify-center">
        <span className="text-3xl font-bold text-slate-900">{percent}%</span>
        <span className="text-xs text-slate-500">Completed</span>
      </div>
    </div>
  );
}

const W = 480;
const H = 90;

function Trend({ data }) {
  const [hover, setHover] = useState(null);
  const n = data.length;
  const pts = data.map((d, i) => ({ x: ((i + 0.5) / n) * W, y: H - 14 - (d.pct / 100) * (H - 30) }));
  const line = pts.reduce((d, p, i) => {
    if (i === 0) return `M${p.x},${p.y}`;
    const q = pts[i - 1];
    const mx = (q.x + p.x) / 2;
    return `${d} C${mx},${q.y} ${mx},${p.y} ${p.x},${p.y}`;
  }, "");
  const area = `${line} L${pts[n - 1].x},${H} L${pts[0].x},${H} Z`;
  const active = hover ?? n - 1;

  return (
    <div className="mt-4">
      <div className="relative">
        <svg viewBox={`0 0 ${W} ${H}`} className="h-24 w-full overflow-visible">
          <defs>
            <linearGradient id="trendFill" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stopColor="#6D5DFC" stopOpacity=".25" />
              <stop offset="100%" stopColor="#6D5DFC" stopOpacity="0" />
            </linearGradient>
          </defs>
          <path d={area} fill="url(#trendFill)" />
          <path d={line} fill="none" stroke="#8B7CF6" strokeWidth="2" strokeLinecap="round" />
          {pts.map((p, i) => (
            <circle
              key={i} cx={p.x} cy={p.y} r={i === active ? 5 : 3.5}
              fill={i === active ? "#5B3FE4" : "#8B7CF6"} stroke="#fff" strokeWidth="1.5"
              onMouseEnter={() => setHover(i)} onMouseLeave={() => setHover(null)}
              style={{ cursor: "pointer" }}
            />
          ))}
        </svg>
        <span
          className="pointer-events-none absolute -translate-x-1/2 -translate-y-full rounded-lg bg-indigo-600 px-2 py-0.5 text-xs font-semibold text-white"
          style={{ left: `${(pts[active].x / W) * 100}%`, top: `${(pts[active].y / H) * 100}%`, marginTop: -8 }}
        >
          {data[active].pct}%
        </span>
      </div>
      <div className="grid" style={{ gridTemplateColumns: `repeat(${n}, minmax(0, 1fr))` }}>
        {data.map((d, i) => (
          <span key={i} className="text-center text-[11px] text-slate-500">
            {n <= 8 || i % 2 === 0 ? d.label : ""}
          </span>
        ))}
      </div>
    </div>
  );
}

const LEGEND = [
  { key: "completed", label: "Completed", dot: "bg-indigo-600" },
  { key: "pending", label: "Pending", dot: "bg-indigo-200" },
  { key: "overdue", label: "Overdue", dot: "bg-rose-400" },
];

/** stats: { completed, pending, overdue, total } · trend: [{ label, pct }] */
export default function TaskOverviewCard({ period, onPeriodChange, stats, trend = [], className = "" }) {
  return (
    <Card className={`p-5 ${className}`}>
      <div className="mb-4 flex items-center justify-between">
        <h3 className="flex items-center gap-2 font-semibold text-slate-900">
          <BarChart3 size={18} className="text-indigo-500" /> Task Overview
        </h3>
        <select
          value={period}
          onChange={(e) => onPeriodChange(e.target.value)}
          className="rounded-lg border border-slate-100 bg-slate-50 px-3 py-1.5 text-sm font-medium text-slate-700 outline-none"
        >
          {PERIODS.map((p) => <option key={p}>{p}</option>)}
        </select>
      </div>

      <div className="flex flex-wrap items-center gap-6">
        <Donut stats={stats} />
        <ul className="min-w-[150px] flex-1 space-y-3 border-slate-100 sm:border-l sm:pl-6">
          {LEGEND.map((l) => (
            <li key={l.key} className="flex items-center gap-3 text-sm text-slate-700">
              <span className={`h-3 w-3 rounded-full ${l.dot}`} />
              <span className="flex-1">{l.label}</span>
              <span className="font-semibold text-slate-900">{stats[l.key]}</span>
            </li>
          ))}
        </ul>
      </div>

      {trend.length > 0 && <Trend data={trend} />}
    </Card>
  );
}