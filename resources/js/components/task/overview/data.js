// components/overview/data.js
import {
  CheckCircle2, AlertCircle, CalendarCheck, Users,
  Plus, Calendar, FolderOpen, RefreshCw,
} from "lucide-react";
import { buildWeek, fromKey, monthRange, toKey } from "@/components/task/calendar/utils";

export const PERIODS = ["This Week", "This Month", "Last 3 Months"];

// `key` matches the fields of overviewStats()
export const STAT_CARDS = [
  { key: "total", label: "Total Tasks", icon: CheckCircle2, spark: "wave",
    card: "from-[#2b0757] via-[#4b0d80] to-[#873dde] border-white/10", iconBg: "bg-white/15 text-white", line: "text-white/75", gradient: true },
  { key: "overdue", label: "Overdue Tasks", icon: AlertCircle, spark: "up",
    card: "from-[#511078] via-[#7825a8] to-[#a647cf] border-white/10", iconBg: "bg-white/15 text-white", line: "text-white/75", gradient: true },
  { key: "today", label: "Due Today", icon: CalendarCheck, spark: "wave",
    card: "from-[#6420a2] via-[#8536c5] to-[#ad55e8] border-white/10", iconBg: "bg-white/15 text-white", line: "text-white/75", gradient: true },
  { key: "mine", label: "Assigned to Me", icon: Users, spark: "up",
    card: "from-[#8530c3] via-[#a344da] to-[#c45de8] border-white/10", iconBg: "bg-white/15 text-white", line: "text-white/75", gradient: true },
];

/** Only the actions whose page the user may open: `canOpen(path)` from AppContext (page-based access) */
export const quickActions = (canOpen = () => true) => [
  { label: "Create New Task", to: "/task/tasks/add", icon: Plus, tint: "indigo" },
  { label: "View Calendar", to: "/task/calendar", icon: Calendar, tint: "sky" },
  { label: "View Projects", to: "/task/projects", icon: FolderOpen, tint: "orange" },
  {
    label: "Create Recurring Task", to: "/task/tasks/add", icon: RefreshCw, tint: "teal",
    state: { prefill: { repeat: true }, returnTo: "/task/recurring-tasks" },
  },
].filter((action) => canOpen(action.to));

/** Inclusive ["YYYY-MM-DD", "YYYY-MM-DD"] a period covers. Last 3 Months = this month and the two before it. */
export function periodRange(period, todayDate) {
  if (period === "This Week") {
    const week = buildWeek(todayDate);
    return [toKey(week[0]), toKey(week[6])];
  }
  const [, monthEnd] = monthRange(todayDate);
  if (period === "Last 3 Months") {
    return [toKey(new Date(todayDate.getFullYear(), todayDate.getMonth() - 2, 1)), monthEnd];
  }
  return monthRange(todayDate);
}

const isOpen = (t) => t.status !== "completed";

/** Tasks whose start–due span overlaps the period; unfinished overdue work always counts */
export const inPeriod = (t, [from, to], today) =>
  (t.start_date <= to && t.due_date >= from) || (isOpen(t) && t.due_date < today);

/** completed | overdue | pending */
export const bucket = (t, today) =>
  !isOpen(t) ? "completed" : t.due_date && t.due_date < today ? "overdue" : "pending";

export function overviewStats(tasks, today, userId) {
  const open = tasks.filter(isOpen);
  const overdue = open.filter((t) => t.due_date < today).length;
  return {
    total: tasks.length,
    completed: tasks.length - open.length,
    pending: open.length - overdue,
    overdue,
    today: open.filter((t) => t.due_date === today).length,
    mine: tasks.filter((t) => t.assignee?.id === userId).length,
  };
}

const addDays = (key, n) => {
  const d = fromKey(key);
  d.setDate(d.getDate() + n);
  return toKey(d);
};

/** Completion rate of the tasks due in each day (week view) or each 7-day block (longer periods) */
export function trendSeries(tasks, [from, to]) {
  const span = Math.round((fromKey(to) - fromKey(from)) / 864e5) + 1;
  const step = span <= 7 ? 1 : 7;
  const out = [];
  for (let s = from; s <= to; s = addDays(s, step)) {
    let e = addDays(s, step - 1);
    if (e > to) e = to;
    const due = tasks.filter((t) => t.due_date >= s && t.due_date <= e);
    const done = due.filter((t) => !isOpen(t)).length;
    out.push({
      label: fromKey(s).toLocaleDateString("en-US", step === 1 ? { weekday: "short" } : { month: "short", day: "numeric" }),
      pct: due.length ? Math.round((done / due.length) * 100) : 0,
      total: due.length,
    });
  }
  return out;
}

export const shortDate = (key) =>
  key ? fromKey(key).toLocaleDateString("en-US", { month: "short", day: "numeric" }) : "—";

function timeAgo(iso) {
  const mins = Math.max(1, Math.round((Date.now() - new Date(iso)) / 60000));
  if (mins < 60) return `${mins} min ago`;
  const hrs = Math.round(mins / 60);
  if (hrs < 24) return `${hrs} hour${hrs === 1 ? "" : "s"} ago`;
  const days = Math.round(hrs / 24);
  return `${days} day${days === 1 ? "" : "s"} ago`;
}

const ACTIVITY_TITLE = { completed: "Task completed", created: "New task created", updated: "Task updated" };

/** Latest changes, from the tasks' own timestamps */
export function recentActivity(tasks, limit = 3) {
  return tasks
    .filter((t) => t.updated_at || t.created_at)
    .sort((a, b) => new Date(b.updated_at || b.created_at) - new Date(a.updated_at || a.created_at))
    .slice(0, limit)
    .map((t) => {
      const at = t.updated_at || t.created_at;
      const kind = !isOpen(t) ? "completed" : t.created_at && t.updated_at === t.created_at ? "created" : "updated";
      return { id: t.id, kind, title: ACTIVITY_TITLE[kind], sub: t.name, time: timeAgo(at) };
    });
}