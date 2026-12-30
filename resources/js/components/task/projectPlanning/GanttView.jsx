import { useState } from "react";
import { ChevronDown, ChevronRight, CornerDownRight, GripVertical, Plus } from "lucide-react";
import { SubtaskProgress } from "@/components/task/subtasks/SubtaskBits";
import { TASK_STATUS, parseDate, fmtShort, toneClass } from "./planningData";
import { Avatar, DropLine, RowActions, StatusPill } from "./taskBits";

const LEFT = 440; // px width of the task table
const addDays = (d, n) => new Date(d.getFullYear(), d.getMonth(), d.getDate() + n);
const addMonths = (d, n) => new Date(d.getFullYear(), d.getMonth() + n, 1);
const mon = (d, o = {}) => d.toLocaleDateString("en-US", { month: "short", ...o });

export const ZOOMS = {
  week: {
    cols: 5,
    snap: (d) => d,
    step: (d, n) => addDays(d, 7 * n),
    label: (s, e) => {
      const last = addDays(e, -1);
      return `${mon(s)} ${String(s.getDate()).padStart(2, "0")} – ${
        s.getMonth() === last.getMonth() ? "" : mon(last) + " "
      }${String(last.getDate()).padStart(2, "0")}`;
    },
  },
  month: {
    cols: 6,
    snap: (d) => new Date(d.getFullYear(), d.getMonth(), 1),
    step: (d, n) => addMonths(d, n),
    label: (s) => `${mon(s)} ${s.getFullYear()}`,
  },
  quarter: {
    cols: 4,
    snap: (d) => new Date(d.getFullYear(), Math.floor(d.getMonth() / 3) * 3, 1),
    step: (d, n) => addMonths(d, 3 * n),
    label: (s) => `Q${Math.floor(s.getMonth() / 3) + 1} ${s.getFullYear()}`,
  },
  year: {
    cols: 3,
    snap: (d) => new Date(d.getFullYear(), 0, 1),
    step: (d, n) => new Date(d.getFullYear() + n, 0, 1),
    label: (s) => String(s.getFullYear()),
  },
};

/**
 * `groups`: departments with their (filtered) tasks, from groupByDepartment().
 * `drag`: useTaskDrag() — rows move up / down and between departments.
 * onOpen / onEdit / onDelete / onAddTo / onSplit are left out for roles that can't do them.
 * Sub-tasks (`parent_id`) are indented under the task they were split from; that task shows "done/total".
 */
export default function GanttView({ groups, zoom, anchor, drag, onOpen, onEdit, onDelete, onSplit, onAddTo, emptyText }) {
  const [collapsed, setCollapsed] = useState({});
  const z = ZOOMS[zoom];

  const cols = Array.from({ length: z.cols }, (_, i) => {
    const s = z.step(anchor, i);
    const e = z.step(anchor, i + 1);
    return { s, e, label: z.label(s, e) };
  });
  const rs = cols[0].s.getTime();
  const re = cols[cols.length - 1].e.getTime();
  const total = re - rs;
  const pct = (ms) => ((ms - rs) / total) * 100;

  const bar = (start, due) => {
    if (!start || !due) return null;
    const s = Math.max(parseDate(start).getTime(), rs);
    const e = Math.min(addDays(parseDate(due), 1).getTime(), re);
    if (e <= s) return null;
    return { left: `${pct(s)}%`, width: `${((e - s) / total) * 100}%` };
  };

  const todayMs = new Date().setHours(0, 0, 0, 0);
  const showToday = todayMs >= rs && todayMs <= re;
  const key = (g) => g.id ?? "none";

  return (
    <div className="overflow-x-auto rounded-xl border border-slate-100">
      <div className="relative min-w-[1000px]">
        {/* header */}
        <div className="flex border-b border-slate-100 bg-slate-50/60 text-xs font-medium text-slate-500">
          <div className="sticky left-0 z-20 flex shrink-0 items-center bg-slate-50" style={{ width: LEFT }}>
            <span className="flex-1 px-4 py-3">Task Name</span>
            <span className="w-20 text-center">Assignee</span>
            <span className="w-24 text-center">Status</span>
            <span className="w-28 text-center">Due Date</span>
          </div>
          <div className="relative flex flex-1">
            {cols.map((c, i) => (
              <div key={i} className="border-l border-slate-100 py-3 text-center"
                style={{ width: `${((c.e - c.s) / total) * 100}%` }}>
                {c.label}
              </div>
            ))}
          </div>
        </div>

        {/* grid lines + today marker */}
        <div className="pointer-events-none absolute bottom-0 right-0 top-0 z-0" style={{ left: LEFT }}>
          {cols.map((c, i) => (
            <div key={i} className="absolute inset-y-0 border-l border-slate-100"
              style={{ left: `${pct(c.s.getTime())}%` }} />
          ))}
          {showToday && (
            <div className="absolute inset-y-0 w-px bg-violet-400" style={{ left: `${pct(todayMs)}%` }}>
              <span className="absolute -top-0 left-1/2 -translate-x-1/2 rounded-full border border-violet-300 bg-white px-2 text-[10px] text-violet-500">
                Today
              </span>
            </div>
          )}
        </div>

        {/* rows */}
        {groups.length === 0 && (
          <div className="relative z-[1] py-10 text-center text-sm text-slate-400">
            <span className="bg-white px-2">{emptyText}</span>
          </div>
        )}
        {groups.map((g) => {
          const starts = g.tasks.map((t) => t.start_date).sort();
          const dues = g.tasks.map((t) => t.due_date).sort();
          const gb = bar(starts[0], dues[dues.length - 1]);
          const open = !collapsed[key(g)];
          const target = drag.isGroupTarget(g);
          return (
            <div key={key(g)}>
              <div {...drag.groupProps(g)} className="group/head relative z-[1] flex h-10 items-center">
                <div className={`sticky left-0 z-10 flex h-full shrink-0 items-center gap-2 px-3 text-sm font-semibold text-slate-800 ${target ? "bg-indigo-50" : "bg-white"}`}
                  style={{ width: LEFT }}>
                  <button type="button" onClick={() => setCollapsed((c) => ({ ...c, [key(g)]: open }))} className="text-slate-400">
                    {open ? <ChevronDown size={14} /> : <ChevronRight size={14} />}
                  </button>
                  <span className={`h-2 w-2 shrink-0 rounded-full ${toneClass(g.tone)}`} />
                  <span className="truncate">{g.name}</span>
                  <span className="text-xs font-normal text-slate-400">{g.tasks.length}</span>
                  {onAddTo && g.id !== null && (
                    <button type="button" title={`Add a task to ${g.name}`} onClick={() => onAddTo(g.id)}
                      className="ml-1 rounded-md p-1 text-slate-400 opacity-0 hover:bg-indigo-50 hover:text-indigo-600 focus:opacity-100 group-hover/head:opacity-100">
                      <Plus size={14} />
                    </button>
                  )}
                </div>
                <div className="relative h-full flex-1">
                  {gb && (
                    <div className={`absolute top-2 h-6 truncate rounded px-2 text-xs font-medium leading-6 text-white ${toneClass(g.tone)}`}
                      style={gb}>{g.name}</div>
                  )}
                </div>
                {target && <DropLine place="after" />}
              </div>

              {open && g.tasks.map((t) => {
                const tb = bar(t.start_date, t.due_date);
                const st = TASK_STATUS[t.status] ?? TASK_STATUS.pending;
                const line = drag.lineFor(t);
                return (
                  <div key={t.id} {...drag.rowProps(t)}
                    className={`group/row relative z-[1] flex h-10 items-center ${drag.dragId === t.id ? "opacity-40" : ""}`}>
                    <div className="sticky left-0 z-10 flex h-full shrink-0 items-center bg-white text-sm text-slate-700 group-hover/row:bg-slate-50"
                      style={{ width: LEFT }}>
                      <span className="flex w-10 shrink-0 justify-end pr-1.5">
                        {drag.enabled && (
                          <GripVertical size={14} className="cursor-grab text-slate-300 opacity-0 group-hover/row:opacity-100" />
                        )}
                      </span>
                      <span className={`flex min-w-0 flex-1 items-center gap-1 pr-2 ${t.parent_id ? "pl-3" : ""}`}>
                        {t.parent_id && <CornerDownRight size={12} className="shrink-0 text-indigo-400" />}
                        <button type="button" onClick={() => onOpen?.(t)} title={t.parent ? `${t.name} · sub-task of ${t.parent.name}` : t.name}
                          className={`truncate text-left ${t.parent_id ? "text-slate-600" : ""} ${onOpen ? "hover:text-indigo-600" : "cursor-default"}`}>
                          {t.name}
                        </button>
                        <SubtaskProgress done={t.subtasks?.completed} total={t.subtasks?.total} />
                        <span className="ml-auto hidden group-hover/row:block">
                          <RowActions task={t} onEdit={onEdit} onDelete={onDelete} onSplit={onSplit} />
                        </span>
                      </span>
                      <span className="flex w-20 justify-center"><Avatar user={t.assignee} /></span>
                      <span className="flex w-24 justify-center"><StatusPill status={t.status} /></span>
                      <span className="w-28 text-center text-xs text-slate-500">{fmtShort(t.due_date)}</span>
                    </div>
                    <div className="relative h-full flex-1">
                      {tb && (
                        <button type="button" onClick={() => onOpen?.(t)}
                          title={`${t.name} · ${fmtShort(t.start_date)} – ${fmtShort(t.due_date)}`}
                          className={`absolute top-2 h-6 truncate rounded border px-2 text-left text-xs leading-6 ${st.bar} ${onOpen ? "" : "cursor-default"}`}
                          style={tb}>
                          {t.name}
                        </button>
                      )}
                    </div>
                    {line && <DropLine place={line} />}
                  </div>
                );
              })}
            </div>
          );
        })}
      </div>
    </div>
  );
}
