// components/overview/ProductivityRing.jsx
export default function ProductivityRing({ completed, total }) {
  const percent = total ? Math.round((completed / total) * 100) : 0;
  const r = 62;
  const c = 2 * Math.PI * r;
  const offset = c - (percent / 100) * c;

  return (
    <div className="flex flex-col items-center">
      <div className="relative h-44 w-44">
        <svg viewBox="0 0 160 160" className="h-full w-full -rotate-90">
          <defs>
            <linearGradient id="prodGradient" x1="0" y1="0" x2="1" y2="1">
              <stop offset="0%" stopColor="#34d399" />
              <stop offset="50%" stopColor="#3b82f6" />
              <stop offset="100%" stopColor="#6d5dfc" />
            </linearGradient>
          </defs>
          <circle cx="80" cy="80" r={r} fill="none" stroke="#eef0f6" strokeWidth="14" />
          <circle
            cx="80" cy="80" r={r} fill="none"
            stroke="url(#prodGradient)" strokeWidth="14" strokeLinecap="round"
            strokeDasharray={c} strokeDashoffset={offset}
            style={{ transition: "stroke-dashoffset .6s ease" }}
          />
        </svg>
        <div className="absolute inset-0 flex items-center justify-center">
          <span className="text-4xl font-bold text-slate-900">{percent}%</span>
        </div>
      </div>
      <p className="mt-3 text-sm font-medium text-slate-700">{completed} of {total} Tasks</p>
      <p className="text-sm text-slate-500">Completed</p>
    </div>
  );
}