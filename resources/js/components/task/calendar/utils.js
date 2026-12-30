// components/calendar/utils.js
const pad = (n) => String(n).padStart(2, "0");

/** Local "YYYY-MM-DD" for a Date */
export const toKey = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;

export const fromKey = (s) => new Date(`${s}T00:00:00`);

export const isSameDay = (a, b) => toKey(a) === toKey(b);

/** "YYYY-MM-DD" n days later (n may be negative) */
export const addDays = (s, n) => {
  const d = fromKey(s);
  d.setDate(d.getDate() + n);
  return toKey(d);
};

// Sunday-first grid, only as many weeks as the month needs
export function buildMonthGrid(year, month) {
  const first = new Date(year, month, 1);
  const daysInMonth = new Date(year, month + 1, 0).getDate();
  const weeks = Math.ceil((first.getDay() + daysInMonth) / 7);
  return Array.from({ length: weeks * 7 }, (_, i) => new Date(year, month, 1 - first.getDay() + i));
}

/** Sunday–Saturday week holding `date` */
export const buildWeek = (date) =>
  Array.from({ length: 7 }, (_, i) => new Date(date.getFullYear(), date.getMonth(), date.getDate() - date.getDay() + i));

/** ["YYYY-MM-01", "YYYY-MM-<last>"] of the month holding `date` */
export const monthRange = (date) => {
  const y = date.getFullYear();
  const m = date.getMonth();
  return [toKey(new Date(y, m, 1)), toKey(new Date(y, m + 1, 0))];
};

/** Move the focused date one month / week / day; a month step keeps the day, clamped to the new month's length */
export function shiftDate(date, view, delta) {
  if (view === "Week") return new Date(date.getFullYear(), date.getMonth(), date.getDate() + 7 * delta);
  if (view === "Day") return new Date(date.getFullYear(), date.getMonth(), date.getDate() + delta);
  const y = date.getFullYear();
  const m = date.getMonth() + delta;
  const last = new Date(y, m + 1, 0).getDate();
  return new Date(y, m, Math.min(date.getDate(), last));
}

/** Toolbar title: "November 2026" / "Nov 8 – 14, 2026" / "Thursday, Nov 12, 2026" */
export function rangeLabel(date, view) {
  if (view === "Day") {
    return date.toLocaleDateString("en-US", { weekday: "long", month: "short", day: "numeric", year: "numeric" });
  }
  if (view === "Week") {
    // Built by hand: Intl formats a bare { day, year } as "2026 (day: 14)"
    const [first, , , , , , last] = buildWeek(date);
    const mon = (d) => d.toLocaleDateString("en-US", { month: "short" });
    if (first.getFullYear() !== last.getFullYear()) {
      return `${mon(first)} ${first.getDate()}, ${first.getFullYear()} – ${mon(last)} ${last.getDate()}, ${last.getFullYear()}`;
    }
    const to = first.getMonth() === last.getMonth() ? last.getDate() : `${mon(last)} ${last.getDate()}`;
    return `${mon(first)} ${first.getDate()} – ${to}, ${last.getFullYear()}`;
  }
  return date.toLocaleDateString("en-US", { month: "long", year: "numeric" });
}

// Overdue first, then in progress, to do, scheduled repeats, completed; ties by name
const STATE_ORDER = { overdue: 0, in_progress: 1, pending: 2, scheduled: 3, completed: 4 };
export const sortEvents = (a, b) =>
  (STATE_ORDER[a.state] ?? 9) - (STATE_ORDER[b.state] ?? 9) || a.title.localeCompare(b.title);

/**
 * Lays one week (7 Dates) of the grid out: each event running through it (`start`–`end`, see toEvent)
 * becomes a segment from column `col` over `span` days, on the first `lane` (row of bars) that is free
 * there. `continuesBefore` / `continuesAfter`: the task started in an earlier week / runs into a later one.
 */
export function layoutWeek(week, events) {
  const keys = week.map(toKey);
  const [first, last] = [keys[0], keys[6]];

  const segments = events
    .filter((e) => e.start <= last && e.end >= first)
    .map((e) => {
      const col = keys.indexOf(e.start < first ? first : e.start);
      const endCol = keys.indexOf(e.end > last ? last : e.end);
      return {
        key: `${e.id}@${first}`,
        event: e,
        col,
        span: endCol - col + 1,
        continuesBefore: e.start < first,
        continuesAfter: e.end > last,
      };
    })
    // Earliest first, longer bars before shorter, then by state (overdue on top)
    .sort((a, b) => a.col - b.col || b.span - a.span || sortEvents(a.event, b.event));

  const laneEnds = []; // the last column taken in each lane
  for (const s of segments) {
    s.lane = laneEnds.findIndex((end) => end < s.col);
    if (s.lane === -1) s.lane = laneEnds.length;
    laneEnds[s.lane] = s.col + s.span - 1;
  }

  return { keys, segments, laneCount: laneEnds.length };
}
