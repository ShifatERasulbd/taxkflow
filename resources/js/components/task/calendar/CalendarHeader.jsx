// components/calendar/CalendarHeader.jsx
import { CalendarDays, Filter, Plus } from "lucide-react";
import { Popover, PopoverContent, PopoverTrigger } from "@/components/ui/popover";
import { LEGEND, TONES, STATUS_META, VIEWS } from "./data";

/**
 * filters: { states: [] (empty = every status), mineOnly: bool }.
 * `canFilterMine` shows "Only my tasks" (when the calendar holds other people's tasks too).
 */
export default function CalendarHeader({ view, onViewChange, onCreate, filters, onFiltersChange, canFilterMine }) {
  const active = filters.states.length + (filters.mineOnly ? 1 : 0);

  const toggleState = (key) =>
    onFiltersChange({
      ...filters,
      states: filters.states.includes(key) ? filters.states.filter((s) => s !== key) : [...filters.states, key],
    });

  return (
    <div className="flex flex-wrap items-start justify-between gap-4">
      <div className="flex items-center gap-4">
        <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-indigo-600 text-white shadow">
          <CalendarDays size={24} />
        </div>
        <div>
          <h1 className="text-2xl font-bold text-slate-900">Calendar</h1>
          <p className="text-sm text-slate-500">Your tasks by due date, and recurring tasks on every repeat day.</p>
        </div>
      </div>

      <div className="flex flex-wrap items-center gap-3">
        <div className="flex rounded-full border border-slate-200 bg-white p-1 shadow-sm">
          {VIEWS.map((v) => (
            <button
              key={v}
              onClick={() => onViewChange(v)}
              className={`rounded-full px-5 py-1.5 text-sm font-medium transition ${
                view === v ? "bg-indigo-600 text-white shadow" : "text-slate-600 hover:bg-slate-50"
              }`}
            >
              {v}
            </button>
          ))}
        </div>

        <Popover>
          <PopoverTrigger asChild>
            <button className="flex items-center gap-2 rounded-full border border-slate-200 bg-white px-5 py-2.5 text-sm font-medium text-slate-700 shadow-sm hover:bg-slate-50">
              <Filter size={16} /> Filters
              {active > 0 && (
                <span className="flex h-5 min-w-5 items-center justify-center rounded-full bg-indigo-600 px-1 text-[11px] font-semibold text-white">
                  {active}
                </span>
              )}
            </button>
          </PopoverTrigger>
          <PopoverContent align="end" className="w-60 rounded-2xl p-4">
            <p className="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">Status</p>
            <div className="space-y-1">
              {LEGEND.map((s) => (
                <label key={s.key} className="flex cursor-pointer items-center gap-2.5 rounded-lg px-2 py-1.5 text-sm text-slate-700 hover:bg-slate-50">
                  <input
                    type="checkbox"
                    checked={filters.states.includes(s.key)}
                    onChange={() => toggleState(s.key)}
                    className="h-4 w-4 accent-indigo-600"
                  />
                  <span className={`h-2.5 w-2.5 rounded-full ${TONES[STATUS_META[s.key].tone].dot}`} />
                  {s.label}
                </label>
              ))}
            </div>

            {canFilterMine && (
              <label className="mt-3 flex cursor-pointer items-center gap-2.5 border-t border-slate-100 px-2 pt-3 text-sm text-slate-700">
                <input
                  type="checkbox"
                  checked={filters.mineOnly}
                  onChange={(e) => onFiltersChange({ ...filters, mineOnly: e.target.checked })}
                  className="h-4 w-4 accent-indigo-600"
                />
                Only tasks assigned to me
              </label>
            )}

            {active > 0 && (
              <button
                onClick={() => onFiltersChange({ states: [], mineOnly: false })}
                className="mt-3 w-full rounded-full bg-indigo-50 px-4 py-1.5 text-sm font-medium text-indigo-700 hover:bg-indigo-100"
              >
                Clear filters
              </button>
            )}
          </PopoverContent>
        </Popover>

        <button
          onClick={onCreate}
          className="flex items-center gap-2 rounded-full bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white shadow-md shadow-indigo-200 hover:bg-indigo-700"
        >
          <Plus size={16} /> Create Task
        </button>
      </div>
    </div>
  );
}
