// components/task/allTasks: shared pieces of the All Tasks pages (super admin only)
import { Link } from "react-router-dom";
import { AlertCircle, CheckCircle2, ChevronRight, ClipboardList, Clock, Search } from "lucide-react";
import Preloader from "@/components/Preloader";

/** The pages' URLs: companies → /companies/:id ("none" = without a company) → /users/:id */
export const ALL_TASKS_PATH = "/task/all";
export const companyPath = (id) => `${ALL_TASKS_PATH}/companies/${id}`;
export const userPath = (id) => `${ALL_TASKS_PATH}/users/${id}`;

const EMPTY = { total: 0, completed: 0, open: 0, overdue: 0 };

/** Adds up { total, completed, open, overdue } objects */
export const sumCounts = (list) =>
  list.reduce(
    (acc, c) => ({
      total: acc.total + (c?.total ?? 0),
      completed: acc.completed + (c?.completed ?? 0),
      open: acc.open + (c?.open ?? 0),
      overdue: acc.overdue + (c?.overdue ?? 0),
    }),
    EMPTY,
  );

const percent = (c) => (c?.total ? Math.round((c.completed / c.total) * 100) : 0);

/** "All Tasks › Avant Fashion › Jane": every crumb but the last is a link */
function Breadcrumbs({ items }) {
  return (
    <nav aria-label="Breadcrumb" className="mb-1 flex flex-wrap items-center gap-1 text-xs text-slate-400">
      {items.map((item, i) => (
        <span key={i} className="flex items-center gap-1">
          {i > 0 && <ChevronRight size={12} />}
          {item.to ? (
            <Link to={item.to} className="font-medium text-indigo-600 hover:underline">
              {item.label}
            </Link>
          ) : (
            <span className="font-medium text-slate-500">{item.label}</span>
          )}
        </span>
      ))}
    </nav>
  );
}

export function AllTasksHeader({ icon: Icon, title, subtitle, crumbs, children }) {
  return (
    <div className="flex flex-wrap items-start justify-between gap-4">
      <div className="flex min-w-0 items-center gap-4">
        <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-indigo-600 text-white shadow">
          <Icon size={24} />
        </div>
        <div className="min-w-0">
          {crumbs?.length > 0 && <Breadcrumbs items={crumbs} />}
          <h1 className="truncate text-2xl font-bold text-slate-900">{title}</h1>
          {subtitle && <p className="text-sm text-slate-500">{subtitle}</p>}
        </div>
      </div>
      {children}
    </div>
  );
}

const TILES = [
  { key: "total", label: "Total Tasks", icon: ClipboardList, tone: "bg-indigo-50 text-indigo-600" },
  { key: "open", label: "Open", icon: Clock, tone: "bg-sky-50 text-sky-600" },
  { key: "overdue", label: "Overdue", icon: AlertCircle, tone: "bg-rose-50 text-rose-500" },
  { key: "completed", label: "Completed", icon: CheckCircle2, tone: "bg-emerald-50 text-emerald-600" },
];

/** Total / Open / Overdue / Completed tiles */
export function CountTiles({ counts = EMPTY }) {
  return (
    <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
      {TILES.map(({ key, label, icon: Icon, tone }) => (
        <div key={key} className="flex items-center gap-4 rounded-2xl border border-slate-100 bg-white p-5 shadow-sm">
          <div className={`flex h-11 w-11 shrink-0 items-center justify-center rounded-xl ${tone}`}>
            <Icon size={20} />
          </div>
          <div className="min-w-0">
            <p className="text-xs font-medium uppercase tracking-wider text-slate-400">{label}</p>
            <p className="text-2xl font-bold text-slate-900">{counts?.[key] ?? 0}</p>
          </div>
        </div>
      ))}
    </div>
  );
}

/** "8 tasks · 2 overdue" with a completion bar */
export function TaskProgress({ counts = EMPTY, className = "" }) {
  const pct = percent(counts);
  return (
    <div className={className}>
      <div className="flex items-center justify-between gap-2 text-xs">
        <span className="text-slate-500">
          <span className="font-semibold text-slate-700">{counts.total}</span> task{counts.total === 1 ? "" : "s"}
          {counts.overdue > 0 && <span className="font-medium text-rose-500"> · {counts.overdue} overdue</span>}
        </span>
        <span className="font-medium text-slate-500">{pct}% done</span>
      </div>
      <div className="mt-1.5 h-1.5 overflow-hidden rounded-full bg-slate-100">
        <div className="h-full rounded-full bg-emerald-500 transition-all" style={{ width: `${pct}%` }} />
      </div>
    </div>
  );
}

export function SearchBox({ value, onChange, placeholder, className = "" }) {
  return (
    <div className={`relative ${className}`}>
      <Search className="absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-indigo-600" />
      <input
        type="search"
        value={value}
        onChange={(e) => onChange(e.target.value)}
        placeholder={placeholder}
        className="h-10 w-full rounded-full border border-slate-200 bg-white pl-11 pr-4 text-sm shadow-sm outline-none focus:border-indigo-300 focus:ring-2 focus:ring-indigo-100"
      />
    </div>
  );
}

export function PageLoading({ message }) {
  return (
    <div className="relative min-h-[calc(100vh-220px)] overflow-hidden rounded-2xl bg-background">
      <Preloader message={message} fullScreen={false} />
    </div>
  );
}

export function PageError({ message, backTo, backLabel }) {
  return (
    <div className="space-y-3 p-6">
      <p className="text-sm text-rose-500">{message}</p>
      {backTo && (
        <Link to={backTo} className="inline-flex text-sm font-medium text-indigo-600 hover:underline">
          ← {backLabel}
        </Link>
      )}
    </div>
  );
}

export function EmptyNote({ children }) {
  return <p className="rounded-xl border border-dashed border-slate-200 px-4 py-6 text-center text-sm text-slate-500">{children}</p>;
}
