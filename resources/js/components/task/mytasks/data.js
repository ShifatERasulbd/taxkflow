// components/mytasks/data.js
import { CheckCircle2, AlertCircle, CalendarDays, Clock } from "lucide-react";

export const PERIODS = ["All", "Today", "This Week", "This Month"];

// Column keys are the project-task statuses (ProjectTask::STATUSES); "pending" shows as "To Do"
export const COLUMNS = [
  { key: "pending", title: "To Do",
    wrap: "bg-sky-50/70 border-sky-100", head: "bg-sky-100/80", iconBg: "bg-sky-200 text-sky-700", count: "text-sky-700" },
  { key: "in_progress", title: "In Progress",
    wrap: "bg-violet-50/70 border-violet-100", head: "bg-violet-100/80", iconBg: "bg-violet-200 text-violet-700", count: "text-violet-700" },
  { key: "completed", title: "Completed",
    wrap: "bg-emerald-50/70 border-emerald-100", head: "bg-emerald-100/80", iconBg: "bg-emerald-200 text-emerald-700", count: "text-emerald-700" },
];

// `key` matches the fields of myStats()
export const STAT_CARDS = [
  { key: "total", label: "Total Assigned", icon: CheckCircle2,
    card: "from-indigo-50 to-white border-indigo-100", iconBg: "text-indigo-600 border-indigo-200", wave: "#a5b4fc" },
  { key: "overdue", label: "Overdue", icon: AlertCircle,
    card: "from-rose-50 to-white border-rose-100", iconBg: "text-rose-500 border-rose-200", wave: "#fda4af" },
  { key: "today", label: "Due Today", icon: CalendarDays,
    card: "from-emerald-50 to-white border-emerald-100", iconBg: "text-emerald-600 border-emerald-200", wave: "#86efac" },
  { key: "week", label: "Due This Week", icon: Clock,
    card: "from-amber-50 to-white border-amber-100", iconBg: "text-amber-500 border-amber-200", wave: "#fcd34d" },
];

/* ---- dates: everything is a local "YYYY-MM-DD" string, compared as text ---- */

const pad = (n) => String(n).padStart(2, "0");
const iso = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
const addDays = (s, n) => {
  const d = new Date(`${s}T00:00:00`);
  d.setDate(d.getDate() + n);
  return iso(d);
};

/** Inclusive [from, to] a period covers; null for "All". "This Week" is today and the 6 days after it. */
export function periodRange(period, today) {
  if (period === "Today") return [today, today];
  if (period === "This Week") return [today, addDays(today, 6)];
  if (period === "This Month") {
    const [y, m] = today.split("-").map(Number);
    return [`${y}-${pad(m)}-01`, `${y}-${pad(m)}-${pad(new Date(y, m, 0).getDate())}`];
  }
  return null;
}

const isOpen = (t) => t.status !== "completed";

/** A task belongs to a period when its start–due span overlaps it; unfinished overdue work always shows. */
export function inPeriod(t, range, today) {
  if (!range) return true;
  const [from, to] = range;
  return (t.start_date <= to && t.due_date >= from) || (isOpen(t) && t.due_date < today);
}

export function myStats(tasks, today) {
  const open = tasks.filter(isOpen);
  const weekEnd = addDays(today, 6);
  return {
    total: tasks.length,
    overdue: open.filter((t) => t.due_date < today).length,
    today: open.filter((t) => t.due_date === today).length,
    week: open.filter((t) => t.due_date >= today && t.due_date <= weekEnd).length,
  };
}

/** Due-date text + colour for a card. tone: "danger" | "info" | "muted" | "success" */
export function dueInfo(t, today) {
  const d = new Date(`${t.due_date}T00:00:00`);
  const opts = { month: "short", day: "2-digit", ...(t.due_date.slice(0, 4) !== today.slice(0, 4) && { year: "numeric" }) };
  const date = d.toLocaleDateString("en-US", opts);
  if (!isOpen(t)) return { text: date, tone: "success" };
  if (t.due_date < today) return { text: `${date} · Overdue`, tone: "danger" };
  if (t.due_date === today) return { text: "Today", tone: "danger" };
  if (t.due_date === addDays(today, 1)) return { text: "Tomorrow", tone: "info" };
  return { text: date, tone: "muted" };
}
