import { CheckCircle2, ClipboardList, FolderKanban, PauseCircle } from "lucide-react";

// Values must match Project::STATUSES on the backend
export const STATUS_OPTIONS = [
  { value: "pending", label: "Planning" },
  { value: "in_progress", label: "In Progress" },
  { value: "on_hold", label: "On Hold" },
  { value: "completed", label: "Completed" },
];

export const STATUS_STYLES = {
  pending: "bg-rose-50 text-rose-500",
  in_progress: "bg-blue-50 text-blue-600",
  on_hold: "bg-amber-50 text-amber-600",
  completed: "bg-emerald-50 text-emerald-600",
};

/** Icon + tile colour per status (Recent Projects card) */
export const STATUS_ICONS = {
  pending: { icon: ClipboardList, bg: "bg-rose-100 text-rose-500" },
  in_progress: { icon: FolderKanban, bg: "bg-blue-100 text-blue-600" },
  on_hold: { icon: PauseCircle, bg: "bg-amber-100 text-amber-600" },
  completed: { icon: CheckCircle2, bg: "bg-emerald-100 text-emerald-600" },
};

export const statusLabel = (v) => STATUS_OPTIONS.find((s) => s.value === v)?.label ?? v;

/** "2026-11-15" → "Nov 15, 2026" */
export const fmtDate = (d) =>
  d
    ? new Date(`${String(d).slice(0, 10)}T00:00:00`).toLocaleDateString("en-US", {
        month: "short", day: "2-digit", year: "numeric",
      })
    : "—";

/** "Nov 15, 2026 – Dec 15, 2026", or whichever end is set */
export const fmtRange = (start, end) => {
  if (start && end) return `${fmtDate(start)} – ${fmtDate(end)}`;
  if (end) return `Due ${fmtDate(end)}`;
  if (start) return `From ${fmtDate(start)}`;
  return "No dates set";
};

export const toInputDate = (d) => (d ? String(d).slice(0, 10) : "");

/** Local "YYYY-MM-DD" for today (toISOString would give the UTC date) */
export const todayISO = () => {
  const d = new Date();
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`;
};

export const isOverdue = (p) =>
  Boolean(p?.end_date) && p.status !== "completed" && toInputDate(p.end_date) < todayISO();

/** Whole days from today to `d` (negative = in the past) */
export const daysFrom = (d) =>
  Math.round((new Date(`${toInputDate(d)}T00:00:00`) - new Date(`${todayISO()}T00:00:00`)) / 86400000);

/** "AB" from "Arbella Brands" */
export const initials = (name = "") =>
  name.split(/\s+/).filter(Boolean).slice(0, 2).map((w) => w[0].toUpperCase()).join("") || "?";
