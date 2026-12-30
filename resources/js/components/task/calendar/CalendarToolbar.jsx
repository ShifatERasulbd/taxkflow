// components/calendar/CalendarToolbar.jsx
import { ChevronLeft, ChevronRight } from "lucide-react";
import { LEGEND, STATUS_META, TONES } from "./data";

export default function CalendarToolbar({ label, onPrev, onNext, onToday }) {
  return (
    <div className="flex flex-wrap items-center justify-between gap-3 p-5">
      <div className="flex items-center gap-2">
        <button onClick={onPrev} aria-label="Previous" className="flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50">
          <ChevronLeft size={18} />
        </button>
        <button onClick={onNext} aria-label="Next" className="flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50">
          <ChevronRight size={18} />
        </button>
        <h2 className="ml-2 text-lg font-semibold text-slate-900">{label}</h2>
      </div>

      <div className="flex flex-wrap items-center gap-4">
        {LEGEND.map((l) => (
          <span key={l.key} className="flex items-center gap-1.5 text-xs text-slate-500">
            <span className={`h-2.5 w-2.5 rounded-full ${TONES[STATUS_META[l.key].tone].dot}`} /> {l.label}
          </span>
        ))}
        <button onClick={onToday} className="rounded-xl bg-indigo-50 px-5 py-2 text-sm font-medium text-indigo-700 hover:bg-indigo-100">
          Today
        </button>
      </div>
    </div>
  );
}
