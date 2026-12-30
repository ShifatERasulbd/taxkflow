// components/overview/OverviewHero.jsx
import { Link } from "react-router-dom";
import { ArrowRight } from "lucide-react";

function Clipboard({ className = "" }) {
  return (
    <svg viewBox="0 0 200 200" className={className} fill="none" aria-hidden="true">
      <rect x="40" y="30" width="110" height="140" rx="16" fill="#DCC3F9" transform="rotate(-8 95 100)" />
      <rect x="48" y="40" width="94" height="124" rx="12" fill="#fff" transform="rotate(-8 95 100)" />
      <rect x="74" y="22" width="44" height="20" rx="8" fill="#9A4FE0" transform="rotate(-8 95 100)" />
      <g stroke="#9A4FE0" strokeWidth="5" strokeLinecap="round" strokeLinejoin="round" transform="rotate(-8 95 100)">
        <path d="M60 66l6 6 10-12" />
        <path d="M60 96l6 6 10-12" />
        <path d="M60 126l6 6 10-12" />
      </g>
      <g fill="#DCC3F9" transform="rotate(-8 95 100)">
        <rect x="86" y="64" width="44" height="6" rx="3" />
        <rect x="86" y="94" width="44" height="6" rx="3" />
        <rect x="86" y="124" width="34" height="6" rx="3" />
      </g>
      <circle cx="146" cy="136" r="36" fill="#fff" stroke="#9A4FE0" strokeWidth="8" />
      <circle cx="146" cy="136" r="26" fill="#F6F0FE" />
      <path d="M146 120v16l11 7" stroke="#7E3AD6" strokeWidth="5" strokeLinecap="round" strokeLinejoin="round" />
    </svg>
  );
}

/** `canCreate` (create-task) shows the Create New Task button */
export default function OverviewHero({ canCreate = true }) {
  return (
    <div className="relative flex min-h-[220px] items-center overflow-hidden rounded-3xl bg-gradient-to-br from-indigo-950 via-indigo-800 to-violet-600 p-8 text-white shadow-lg">
      <div className="pointer-events-none absolute -right-10 -top-16 h-72 w-72 rounded-full bg-violet-400/30" />
      <div className="pointer-events-none absolute -bottom-24 right-40 h-56 w-56 rounded-full bg-indigo-400/20" />

      <div className="relative z-10 max-w-md">
        <span className="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-3 py-1 text-xs font-medium backdrop-blur">
          <span>👋</span> Welcome back!
        </span>
        <h2 className="mt-3 text-4xl font-extrabold leading-tight">Let’s Get Things Done</h2>
        <p className="mt-2 text-sm text-indigo-100">Track, manage and complete your tasks efficiently.</p>
        {canCreate && (
          <Link
            to="/task/tasks/add"
            className="mt-5 inline-flex items-center gap-2 rounded-full bg-white px-5 py-2.5 text-sm font-semibold text-indigo-900 shadow hover:bg-indigo-50"
          >
            Create New Task <ArrowRight size={16} />
          </Link>
        )}
      </div>

      <Clipboard className="absolute right-6 top-1/2 hidden h-52 w-52 -translate-y-1/2 md:block" />
    </div>
  );
}