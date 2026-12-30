// components/calendar/data.js
import { CheckCircle2, AlertCircle, CalendarDays, Clock, Plus, ListChecks, LayoutDashboard, FolderKanban } from "lucide-react";
import { addDays } from "./utils";

export const VIEWS = ["Month", "Week", "Day"];

/*
 * ---- task status → colour. Statuses are ProjectTask::STATUSES; "overdue" is an open task past its due
 * date; "scheduled" is a recurring task's repeat whose copy isn't added yet (GET /api/tasks/calendar/scheduled)
 */

export const STATUS_META = {
  pending:     { label: "To Do",       tone: "amber" },
  in_progress: { label: "In Progress", tone: "blue" },
  completed:   { label: "Completed",   tone: "green" },
  overdue:     { label: "Overdue",     tone: "rose" },
  scheduled:   { label: "Scheduled",   tone: "purple" },
};

export const LEGEND = ["pending", "in_progress", "completed", "overdue", "scheduled"].map((key) => ({
  key,
  label: STATUS_META[key].label,
}));

export const TONES = {
  rose:   { chip: "bg-rose-100 text-rose-700",       dot: "bg-rose-500",    badge: "bg-rose-50 text-rose-600" },
  blue:   { chip: "bg-blue-100 text-blue-700",       dot: "bg-blue-500",    badge: "bg-blue-50 text-blue-600" },
  green:  { chip: "bg-emerald-100 text-emerald-700", dot: "bg-emerald-500", badge: "bg-emerald-50 text-emerald-600" },
  amber:  { chip: "bg-amber-100 text-amber-700",     dot: "bg-amber-500",   badge: "bg-amber-50 text-amber-600" },
  purple: { chip: "bg-purple-100 text-purple-700",   dot: "bg-purple-500",  badge: "bg-purple-50 text-purple-600" },
};

/** "pending" | "in_progress" | "completed" | "overdue" | "scheduled" for one task (today: "YYYY-MM-DD") */
export const taskState = (task, today) => {
  if (task.scheduled) return "scheduled";
  return task.status !== "completed" && task.due_date && task.due_date < today ? "overdue" : task.status;
};

/**
 * A calendar entry for a task. The Month / Week grid draws it as a bar over every day from `start`
 * (its start date) to `end` (its due date). `date` is the one day it is "on" for the Day view and the
 * agenda: its due date, except a recurring task's copy, which is on its repeat date (its start date).
 */
export const toEvent = (task, today) => {
  const state = taskState(task, today);
  const start = task.start_date || task.due_date;
  return {
    id: task.id,
    date: (task.recurring && task.start_date) || task.due_date || task.start_date,
    start,
    // A due date before the start date (bad data) would give a bar that ends before it begins
    end: task.due_date && task.due_date > start ? task.due_date : start,
    recurring: Boolean(task.recurring),
    title: task.name,
    state,
    tone: STATUS_META[state]?.tone ?? "purple",
    task,
  };
};

/* ---- stat cards; `key` matches the fields of calendarStats() ---- */

export const STAT_CARDS = [
  { key: "total", label: "Total Tasks", icon: CheckCircle2,
    card: "from-indigo-50 to-white border-indigo-100", iconBg: "bg-indigo-100 text-indigo-600", wave: "#c7d2fe" },
  { key: "overdue", label: "Overdue", icon: AlertCircle,
    card: "from-rose-50 to-white border-rose-100", iconBg: "bg-rose-100 text-rose-500", wave: "#fecdd3" },
  { key: "today", label: "Due Today", icon: CalendarDays,
    card: "from-emerald-50 to-white border-emerald-100", iconBg: "bg-emerald-100 text-emerald-600", wave: "#bbf7d0" },
  { key: "month", label: "Due This Month", icon: Clock,
    card: "from-sky-50 to-white border-sky-100", iconBg: "bg-sky-100 text-sky-600", wave: "#bae6fd" },
];

/** Counts for the stat cards. `month` is [first, last] day of the month on screen. */
export function calendarStats(tasks, today, [monthStart, monthEnd]) {
  const open = tasks.filter((t) => t.status !== "completed");
  return {
    total: tasks.length,
    completed: tasks.length - open.length,
    overdue: open.filter((t) => t.due_date < today).length,
    today: open.filter((t) => t.due_date === today).length,
    month: tasks.filter((t) => t.due_date >= monthStart && t.due_date <= monthEnd).length,
  };
}

/** Open tasks by due date, overdue first, for the Upcoming Deadlines card */
export const upcomingDeadlines = (tasks, limit = 5) =>
  tasks
    .filter((t) => t.status !== "completed" && t.due_date)
    .sort((a, b) => a.due_date.localeCompare(b.due_date) || a.id - b.id)
    .slice(0, limit);

/** "Today" / "Tomorrow" / "Overdue · Nov 10" / "Nov 25" */
export function dueLabel(task, today) {
  if (!task.due_date) return "No due date";
  const date = new Date(`${task.due_date}T00:00:00`).toLocaleDateString("en-US", {
    month: "short", day: "numeric", ...(task.due_date.slice(0, 4) !== today.slice(0, 4) && { year: "numeric" }),
  });
  if (task.status === "completed") return date;
  if (task.due_date < today) return `Overdue · ${date}`;
  if (task.due_date === today) return "Today";
  if (task.due_date === addDays(today, 1)) return "Tomorrow";
  return date;
}

/**
 * Only the links whose page the user may open: `canOpen(path)` from AppContext (page-based access).
 * The last slot is Projects, or Recurring for roles without the Projects page.
 */
export const quickActions = (canOpen = () => true) => {
  const projects = { label: "Projects", to: "/task/projects", icon: FolderKanban, color: "text-amber-500" };
  const recurring = { label: "Recurring", to: "/task/recurring-tasks", icon: Clock, color: "text-amber-500" };

  return [
    { label: "Create Task", to: "/task/tasks/add", icon: Plus, color: "text-indigo-600" },
    { label: "My Tasks", to: "/task/my-tasks", icon: ListChecks, color: "text-blue-600" },
    { label: "Overview", to: "/task/overview", icon: LayoutDashboard, color: "text-emerald-600" },
    canOpen(projects.to) ? projects : recurring,
  ].filter((action) => canOpen(action.to));
};
