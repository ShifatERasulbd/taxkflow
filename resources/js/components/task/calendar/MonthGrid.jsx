// components/calendar/MonthGrid.jsx
import { useEffect, useMemo, useState } from "react";
import { RefreshCw } from "lucide-react";
import EventPopover from "./EventPopover";
import { TONES } from "./data";
import { isSameDay, layoutWeek, toKey } from "./utils";

const WEEKDAYS = ["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"];

/** One week's bar: the part of a task that falls in this week */
function Bar({ segment, tall, active, onToggle, placement, to }) {
  const { event: e, continuesBefore, continuesAfter } = segment;
  const tone = TONES[e.tone];

  return (
    <div
      className={`relative z-10 pb-1 ${continuesBefore ? "" : "pl-1.5"} ${continuesAfter ? "" : "pr-1.5"}`}
      style={{ gridColumn: `${segment.col + 1} / span ${segment.span}`, gridRow: segment.lane + 2 }}
    >
      <button
        onClick={(ev) => { ev.stopPropagation(); onToggle(); }}
        title={e.title}
        className={`flex w-full items-start gap-1.5 rounded-md px-2 py-1 text-left text-[11px] font-medium leading-tight ${tone.chip} ${
          continuesBefore ? "rounded-l-none" : ""
        } ${continuesAfter ? "rounded-r-none" : ""} ${e.state === "completed" ? "opacity-70" : ""} ${
          e.state === "scheduled" ? "border border-dashed border-purple-300" : ""
        }`}
      >
        {/* A recurring task's repeat gets ↻ in place of the status dot */}
        {e.recurring ? (
          <RefreshCw size={10} className="mt-[1px] shrink-0" aria-label="Recurring" />
        ) : (
          <span className={`mt-1 h-1.5 w-1.5 shrink-0 rounded-full ${tone.dot}`} />
        )}
        <span className="min-w-0">
          <span className={`block truncate ${e.state === "completed" ? "line-through" : ""}`}>{e.title}</span>
          {tall && e.task.project && <span className="block truncate opacity-70">{e.task.project.name}</span>}
        </span>
      </button>
      {active && <EventPopover event={e} placement={placement} to={to} />}
    </div>
  );
}

/**
 * A Sunday-first grid of `days` (whole weeks). Each task is a bar from its start date to its due date,
 * broken at the end of each week. Month view: the month's weeks, days outside `month` greyed, at most
 * 3 rows of bars a week ("+N more" for the rest). Week view: one week, `tall` cells, every bar.
 * `linkFor(task)` gives the popover's "View Details" path (null = no link).
 */
export default function MonthGrid({ days, month = null, tall = false, events, selected, today, onSelect, linkFor }) {
  // The open popover: one segment, since a task running over several weeks has a bar in each
  const [activeKey, setActiveKey] = useState(null);
  const maxLanes = tall ? Infinity : 3;

  const weeks = useMemo(
    () => Array.from({ length: Math.ceil(days.length / 7) }, (_, i) => {
      const week = days.slice(i * 7, i * 7 + 7);
      return { week, ...layoutWeek(week, events) };
    }),
    [days, events]
  );

  useEffect(() => {
    const close = () => setActiveKey(null);
    document.addEventListener("click", close);
    return () => document.removeEventListener("click", close);
  }, []);

  return (
    <div className="px-5 pb-5">
      <div className="rounded-xl border border-slate-100">
        <div className="grid grid-cols-7 border-b border-slate-100 bg-slate-50/60">
          {WEEKDAYS.map((d) => (
            <div key={d} className="py-2.5 text-center text-xs font-semibold text-slate-600">{d}</div>
          ))}
        </div>

        {weeks.map(({ week, keys, segments, laneCount }, row) => {
          const lanes = Math.min(laneCount, maxLanes);
          const shown = segments.filter((s) => s.lane < lanes);
          // Bars that didn't fit, counted on every day they cover
          const hidden = Array(7).fill(0);
          segments.filter((s) => s.lane >= lanes).forEach((s) => {
            for (let c = s.col; c < s.col + s.span; c++) hidden[c] += 1;
          });

          return (
            <div
              key={keys[0]}
              className={`relative grid grid-cols-7 ${shown.some((s) => s.key === activeKey) ? "z-20" : ""}`}
              // the day numbers, a row per lane of bars, the "+N more" row, then the rest of the cell
              style={{ gridTemplateRows: ["2rem", ...Array(lanes).fill("auto"), "auto", "1fr"].join(" ") }}
            >
              {week.map((date, col) => {
                const inMonth = month === null || date.getMonth() === month;
                const isToday = isSameDay(date, today);
                const isSelected = isSameDay(date, selected);
                return (
                  <div
                    key={keys[col]}
                    onClick={() => onSelect(date)}
                    style={{ gridColumn: col + 1, gridRow: "1 / -1" }}
                    className={`cursor-pointer border-b border-r border-slate-100 p-2 transition hover:bg-indigo-50/40 ${
                      tall ? "min-h-[260px]" : "min-h-[104px]"
                    } ${isSelected ? "bg-indigo-50/60" : ""}`}
                  >
                    <span
                      className={`inline-flex h-6 min-w-6 items-center justify-center rounded-full px-1 text-xs font-semibold ${
                        isToday ? "bg-indigo-600 text-white" : inMonth ? "text-slate-800" : "text-slate-300"
                      }`}
                    >
                      {date.getDate()}
                    </span>
                  </div>
                );
              })}

              {shown.map((s) => (
                <Bar
                  key={s.key}
                  segment={s}
                  tall={tall}
                  active={activeKey === s.key}
                  onToggle={() => setActiveKey(activeKey === s.key ? null : s.key)}
                  placement={tall || row < 2 ? "below" : "above"}
                  to={linkFor?.(s.event.task)}
                />
              ))}

              {hidden.map((n, col) =>
                n > 0 ? (
                  <button
                    key={`more-${col}`}
                    type="button"
                    onClick={() => onSelect(week[col])}
                    style={{ gridColumn: col + 1, gridRow: lanes + 2 }}
                    className="relative z-10 px-3 pb-1 text-left text-[11px] font-medium text-slate-500 hover:text-indigo-600"
                  >
                    +{n} more
                  </button>
                ) : null
              )}
            </div>
          );
        })}
      </div>
    </div>
  );
}
