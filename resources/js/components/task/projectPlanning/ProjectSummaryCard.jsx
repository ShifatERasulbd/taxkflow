import { Link } from "react-router-dom";
import { Briefcase, Calendar, ArrowRight } from "lucide-react";
import { STATUS_STYLES, statusLabel, fmtDate } from "@/components/task/projects/constants";

export default function ProjectSummaryCard({ project, progress }) {
  const r = 18, c = 2 * Math.PI * r;
  return (
    <div className="flex flex-wrap items-center gap-6 rounded-2xl border border-slate-100 bg-white p-5 shadow-sm">
      <div className="flex h-16 w-16 items-center justify-center rounded-2xl bg-indigo-50 text-indigo-500">
        <Briefcase size={26} />
      </div>

      <div className="min-w-[240px] flex-1">
        <div className="flex items-center gap-2">
          <h2 className="text-lg font-bold text-slate-900">{project.name}</h2>
          <span className={`rounded-md px-2 py-0.5 text-xs font-medium ${STATUS_STYLES[project.status] ?? ""}`}>
            {statusLabel(project.status)}
          </span>
        </div>
        <p className="mt-1 line-clamp-2 text-sm text-slate-500">{project.description || "No description."}</p>
      </div>

      {[["Start Date", project.start_date], ["Deadline", project.end_date]].map(([k, v]) => (
        <div key={k} className="border-l border-slate-100 pl-6">
          <p className="text-xs text-slate-500">{k}</p>
          <p className="mt-1 flex items-center gap-2 text-sm font-semibold text-slate-800">
            <Calendar size={16} className="text-slate-400" /> {fmtDate(v)}
          </p>
        </div>
      ))}

      <div className="border-l border-slate-100 pl-6">
        <p className="text-xs text-slate-500">Progress</p>
        <div className="mt-1 flex items-center gap-2">
          <svg viewBox="0 0 44 44" className="h-11 w-11 -rotate-90">
            <circle cx="22" cy="22" r={r} fill="none" stroke="#eceefb" strokeWidth="5" />
            <circle cx="22" cy="22" r={r} fill="none" stroke="#6366f1" strokeWidth="5" strokeLinecap="round"
              strokeDasharray={c} strokeDashoffset={c - (progress / 100) * c} />
          </svg>
          <span className="text-sm font-semibold text-slate-800">{progress}%</span>
        </div>
      </div>

      <Link to={`/task/projects/${project.id}/edit`}
        className="flex items-center gap-2 rounded-xl bg-indigo-50 px-4 py-2.5 text-sm font-semibold text-indigo-600 hover:bg-indigo-100">
        Project Details <ArrowRight size={14} />
      </Link>
    </div>
  );
}