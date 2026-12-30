// components/overview/StayOnTrackBanner.jsx
import { Link } from "react-router-dom";
import { ArrowRight } from "lucide-react";

const Rocket = () => (
  <svg viewBox="0 0 120 140" className="h-36 w-32 drop-shadow-lg">
    <g transform="rotate(35 60 70)">
      <path d="M50 92 H70 L60 130Z" fill="#fbbf24" />
      <path d="M54 92 H66 L60 114Z" fill="#fb923c" />
      <path d="M42 68 L22 98 L44 92Z" fill="#8b5cf6" />
      <path d="M78 68 L98 98 L76 92Z" fill="#8b5cf6" />
      <path d="M60 8 C80 28 84 60 78 92 H42 C36 60 40 28 60 8Z" fill="#ffffff" />
      <path d="M60 8 C70 18 76 30 78 44 H42 C44 30 50 18 60 8Z" fill="#a78bfa" />
      <circle cx="60" cy="62" r="11" fill="#c4b5fd" stroke="#7c3aed" strokeWidth="4" />
    </g>
  </svg>
);

/** `count` = open projects due in the next 7 days (overview.deadlines_week) */
export default function StayOnTrackBanner({ count = 0, className = "" }) {
  return (
    <div className={`relative overflow-hidden rounded-2xl bg-gradient-to-br from-violet-500 via-indigo-500 to-purple-600 p-7 text-white shadow-lg ${className}`}>
      <div className="relative z-10 max-w-[60%]">
        <h3 className="text-2xl font-bold">Stay on track!</h3>
        <p className="mt-2 text-sm text-white/80">
          {count === 0
            ? "No project deadlines in the next 7 days."
            : `You have ${count} upcoming project deadline${count === 1 ? "" : "s"} in the next 7 days.`}
        </p>
        <Link
          to="/task/projects/all"
          className="mt-5 inline-flex items-center gap-2 rounded-lg bg-white px-4 py-2 text-sm font-semibold text-indigo-700 shadow hover:bg-indigo-50"
        >
          View Projects <ArrowRight size={15} />
        </Link>
      </div>

      <div className="absolute -right-4 top-1/2 -translate-y-1/2">
        <Rocket />
      </div>
      <span className="absolute right-28 top-6 h-1.5 w-1.5 rounded-full bg-white/60" />
      <span className="absolute right-10 bottom-8 h-2 w-2 rounded-full bg-white/40" />
      <span className="absolute right-44 bottom-10 h-1 w-1 rounded-full bg-white/50" />
    </div>
  );
}