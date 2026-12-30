// components/calendar/EventPopover.jsx
import { Link } from "react-router-dom";
import { Building2, CalendarDays, Clock, CornerDownRight, FolderKanban, ListTree, Pencil, RefreshCw, User } from "lucide-react";
import { fmtRange } from "@/components/task/projects/constants";
import { frequencyLabel } from "@/components/task/recurringTask/data";
import { STATUS_META, TONES } from "./data";
import { fromKey } from "./utils";

const fmtDay = (key) => fromKey(key).toLocaleDateString("en-US", { month: "short", day: "numeric" });

/**
 * Details of one task, or of a recurring task's repeat still to come (`task.scheduled`); `to` (left
 * out when there is nowhere to go) adds a "View Details" link
 */
export default function EventPopover({ event, placement = "above", to }) {
  const { task } = event;
  const meta = STATUS_META[event.state] ?? STATUS_META.pending;

  return (
    <div
      onClick={(e) => e.stopPropagation()}
      className={`absolute left-1/2 z-30 w-64 -translate-x-1/2 rounded-2xl border border-slate-100 bg-white p-4 text-left shadow-xl ${
        placement === "below" ? "top-full mt-2" : "bottom-full mb-2"
      }`}
    >
      <div className="flex items-start gap-2 text-sm font-semibold text-slate-900">
        <CalendarDays size={15} className="mt-0.5 shrink-0 text-indigo-600" />
        <span className="min-w-0 break-words">{event.title}</span>
      </div>
      <span className={`mt-2 inline-block rounded-full px-2.5 py-0.5 text-[11px] font-medium ${TONES[meta.tone].badge}`}>
        {meta.label}
      </span>

      <div className="mt-2 space-y-1.5 text-xs text-slate-500">
        <p className="flex items-center gap-2">
          <Clock size={13} className="shrink-0" /> {fmtRange(task.start_date, task.due_date)}
        </p>
        <p className="flex items-center gap-2">
          <FolderKanban size={13} className="shrink-0" /> {task.project?.name ?? "Stand-alone task"}
        </p>
        {/* Split into sub-tasks: the task this one was split from, or how far its own sub-tasks are */}
        {task.parent && (
          <p className="flex items-center gap-2 text-indigo-600">
            <CornerDownRight size={13} className="shrink-0" />
            <span className="min-w-0 truncate">Sub-task of {task.parent.name}</span>
          </p>
        )}
        {task.subtasks?.total > 0 && (
          <p className="flex items-center gap-2 text-indigo-600">
            <ListTree size={13} className="shrink-0" /> {task.subtasks.completed} of {task.subtasks.total} sub-tasks done
          </p>
        )}
        {task.department && (
          <p className="flex items-center gap-2">
            <Building2 size={13} className="shrink-0" /> {task.department.name}
          </p>
        )}
        {task.assignee && (
          <p className="flex items-center gap-2">
            <User size={13} className="shrink-0" /> {task.assignee.name}
          </p>
        )}
        {task.recurring && (
          <p className="flex items-center gap-2 text-violet-600">
            <RefreshCw size={13} className="shrink-0" /> Repeats {frequencyLabel(task.recurring.frequency).toLowerCase()}
          </p>
        )}
        {task.scheduled && (
          <p className="text-violet-600">This copy is added to My Tasks on {fmtDay(task.start_date)}.</p>
        )}
      </div>

      {(to || task.can_edit) && (
        <div className="mt-3 flex gap-2">
          {/* The tasks the user created (a repeat still to come has no can_edit) */}
          {task.can_edit && (
            <Link
              to={`/task/tasks/${task.id}/edit`}
              state={{ returnTo: "/task/calendar" }}
              className="flex flex-1 items-center justify-center gap-1.5 rounded-full border border-indigo-100 px-4 py-2 text-sm font-semibold text-indigo-700 hover:bg-indigo-50"
            >
              <Pencil size={13} /> Edit
            </Link>
          )}
          {to && (
            <Link
              to={to}
              className="block flex-1 rounded-full bg-indigo-50 px-4 py-2 text-center text-sm font-semibold text-indigo-700 hover:bg-indigo-100"
            >
              View Details →
            </Link>
          )}
        </div>
      )}
    </div>
  );
}
