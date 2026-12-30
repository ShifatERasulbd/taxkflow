// components/calendar/DayTaskList.jsx
import { Link } from "react-router-dom";
import { fmtRange } from "@/components/task/projects/constants";
import { STATUS_META, TONES } from "./data";

function Row({ event, to }) {
  const { task } = event;
  const meta = STATUS_META[event.state] ?? STATUS_META.pending;
  const body = (
    <>
      <span className={`mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full ${TONES[event.tone].dot}`} />
      <span className="min-w-0 flex-1">
        <span className={`block truncate text-sm font-semibold text-slate-800 ${event.state === "completed" ? "line-through opacity-70" : ""}`}>
          {event.title}
        </span>
        <span className="block truncate text-xs text-slate-500">
          {task.project?.name ?? "Stand-alone task"}
          {task.department ? ` · ${task.department.name}` : ""}
          {task.assignee ? ` · ${task.assignee.name}` : ""}
        </span>
        <span className="block text-xs text-slate-400">{fmtRange(task.start_date, task.due_date)}</span>
      </span>
      <span className={`shrink-0 rounded-full px-2.5 py-0.5 text-[11px] font-medium ${TONES[meta.tone].badge}`}>{meta.label}</span>
    </>
  );

  const cls = "flex items-start gap-3 rounded-xl border border-slate-100 px-4 py-3";
  return (
    <li>
      {to ? <Link to={to} className={`${cls} transition hover:bg-indigo-50/50`}>{body}</Link> : <div className={cls}>{body}</div>}
    </li>
  );
}

function Section({ title, events, linkFor, empty }) {
  return (
    <section>
      <h3 className="mb-2 text-sm font-semibold text-slate-700">
        {title} <span className="text-slate-400">{events.length}</span>
      </h3>
      {events.length === 0 ? (
        <p className="rounded-xl border border-dashed border-slate-200 px-4 py-6 text-center text-sm text-slate-400">{empty}</p>
      ) : (
        <ul className="space-y-2">
          {events.map((e) => <Row key={e.id} event={e} to={linkFor?.(e.task)} />)}
        </ul>
      )}
    </section>
  );
}

/**
 * Day view: the tasks on that day (due, or a recurring task repeating), and the ones still running
 * through it (shown on another day: started before it and due later, or a repeat that began before)
 */
export default function DayTaskList({ onDay, running, linkFor }) {
  return (
    <div className="space-y-5 px-5 pb-5">
      <Section title="On this day" events={onDay} linkFor={linkFor} empty="Nothing due or repeating this day." />
      <Section title="In progress this day" events={running} linkFor={linkFor} empty="No other tasks running this day." />
    </div>
  );
}
