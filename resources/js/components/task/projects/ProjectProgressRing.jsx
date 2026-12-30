// components/overview/ProjectProgressRing.jsx
export default function ProjectProgressRing({ percent }) {
  const r = 80;
  const c = 2 * Math.PI * r;
  const offset = c - (percent / 100) * c;

  return (
    <div className="relative h-56 w-56 shrink-0">
      <svg viewBox="0 0 200 200" className="h-full w-full -rotate-90">
        <defs>
          <linearGradient id="projGradient" x1="0" y1="1" x2="1" y2="0">
            <stop offset="0%" stopColor="#2dd4bf" />
            <stop offset="55%" stopColor="#3b82f6" />
            <stop offset="100%" stopColor="#8b7cf8" />
          </linearGradient>
        </defs>
        <circle cx="100" cy="100" r={r} fill="none" stroke="#eceefb" strokeWidth="22" />
        <circle
          cx="100" cy="100" r={r} fill="none"
          stroke="url(#projGradient)" strokeWidth="22" strokeLinecap="round"
          strokeDasharray={c} strokeDashoffset={offset}
          style={{ transition: "stroke-dashoffset .6s ease" }}
        />
      </svg>
      <div className="absolute inset-0 flex flex-col items-center justify-center">
        <span className="text-4xl font-bold text-slate-900">{percent}%</span>
        <span className="text-sm font-medium text-slate-700">Completed</span>
      </div>
    </div>
  );
}