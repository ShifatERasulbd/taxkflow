import { useEffect, useRef, useState } from "react";
import { Loader2, Plus, RefreshCw, Sparkles, X } from "lucide-react";
import { toast } from "sonner";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { fmtDate, fmtRange, todayISO } from "@/components/task/projects/constants";
import { createSubtasks, suggestSubtasks } from "@/pages/Task/Project/api";

const DAY = 86400000;
const toDay = (s) => new Date(`${String(s).slice(0, 10)}T00:00:00`).getTime();
const field = "w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 focus:border-indigo-300 focus:outline-none focus:ring-2 focus:ring-indigo-100";

let lastKey = 0;
const withKey = (row) => ({ description: "", ...row, key: ++lastKey });

/** Where one sub-task falls inside the task's own start → due span */
function TimelineBar({ from, to, start, due }) {
  const span = toDay(to) - toDay(from) + DAY;
  const s = Math.max(toDay(start), toDay(from));
  const e = Math.min(toDay(due) + DAY, toDay(to) + DAY);
  const ok = Number.isFinite(s) && Number.isFinite(e) && e > s && span > 0;
  return (
    <div className="relative h-1.5 rounded-full bg-slate-100" aria-hidden="true">
      {ok && (
        <div className="absolute inset-y-0 rounded-full bg-indigo-400"
          style={{ left: `${((s - toDay(from)) / span) * 100}%`, width: `${Math.max(((e - s) / span) * 100, 2)}%` }} />
      )}
    </div>
  );
}

/**
 * "Split into sub-tasks": the app's planner suggests smaller tasks for `task` ({ id, name }; null = closed), each
 * with dates inside the task's own and someone to do it. The user edits the list, then "Add" saves them as tasks
 * under it, which show on each person's My Tasks, the boards, the Gantt and the calendar. `onDone` runs after
 * saving (reload the page's tasks there).
 * `adding` ("Add sub-task" on a task already split): opens as "Add sub-tasks" with one empty row to fill in;
 * suggestions come only when asked for, below the rows the user has typed.
 */
export default function SplitTaskDialog({ task, adding = false, onClose, onDone }) {
  const [phase, setPhase] = useState("loading"); // loading | ready | error
  const [error, setError] = useState("");
  const [plan, setPlan] = useState(null); // { task: { start_date, due_date }, people, basis }
  const [rows, setRows] = useState([]);
  const [note, setNote] = useState("");
  const [saving, setSaving] = useState(false);
  const [rowErrors, setRowErrors] = useState({});
  // Only the newest request may fill the list (an older "Suggest again" answer arriving late is dropped)
  const seq = useRef(0);
  // "Suggest again" with the same note asks for the next variant (more detailed, an alternative, more compact, …)
  const asked = useRef({ note: "", variant: 0 });

  /** An empty row, starting after `last` (the row above it), or today when it is the first */
  const blankRow = (res, last) => {
    const { start_date: from, due_date: to } = res.task;
    const today = todayISO();
    const mine = res.people.find((p) => p.id === task.assignee?.id) ?? res.people[0];
    return withKey({
      name: "",
      assigned_to: last?.assigned_to ?? mine?.id ?? "",
      start_date: last?.due_date ?? (!adding || today < from ? from : today > to ? to : today),
      due_date: to,
      own: true,
    });
  };

  /** Adding: the people and dates come with a suggestion, which is left out of the list */
  const startBlank = () => {
    const mine = ++seq.current;
    // The first "Suggest" then asks for variant 0
    asked.current = { note: "", variant: -1 };
    setPhase("loading");
    setError("");
    setRowErrors({});
    suggestSubtasks(task.id)
      .then((res) => {
        if (mine !== seq.current) return;
        setPlan({ ...res, basis: "" });
        setRows([blankRow(res)]);
        setPhase("ready");
      })
      .catch((e) => {
        if (mine !== seq.current) return;
        setError(e.message || "Could not open this task.");
        setPhase("error");
      });
  };

  const suggest = (withNote, again = false) => {
    const mine = ++seq.current;
    const trimmed = withNote.trim();
    const sameNote = trimmed === asked.current.note;
    const variant = !sameNote ? 0 : again ? asked.current.variant + 1 : asked.current.variant;
    asked.current = { note: trimmed, variant };
    setPhase("loading");
    setError("");
    setRowErrors({});
    suggestSubtasks(task.id, trimmed, variant)
      .then((res) => {
        if (mine !== seq.current) return;
        setPlan(res);
        // Adding: the rows the user typed stay, above the suggested ones
        setRows((prev) => [...(adding ? prev.filter((r) => r.own && r.name.trim()) : []), ...res.subtasks.map(withKey)]);
        setPhase("ready");
      })
      .catch((e) => {
        if (mine !== seq.current) return;
        setError(e.status === 429 ? "That's a lot of suggestions in a short time. Wait a minute and try again." : e.message || "Could not split this task.");
        setPhase("error");
      });
  };

  useEffect(() => {
    if (!task) return undefined;
    setNote("");
    setRows([]);
    setPlan(null);
    asked.current = { note: "", variant: 0 };
    if (adding) startBlank();
    else suggest("");
    return () => { seq.current++; };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [task?.id]);

  const update = (key, patch) => {
    setRows((prev) => prev.map((r) => (r.key === key ? { ...r, ...patch } : r)));
    setRowErrors((prev) => (prev[key] ? { ...prev, [key]: undefined } : prev));
  };
  const remove = (key) => setRows((prev) => prev.filter((r) => r.key !== key));
  const addRow = () => setRows((prev) => [...prev, blankRow(plan, prev[prev.length - 1])]);

  const save = () => {
    const blank = rows.filter((r) => !r.name.trim());
    if (blank.length) {
      setRowErrors(Object.fromEntries(blank.map((r) => [r.key, "Give this sub-task a name, or remove it."])));
      return;
    }
    setSaving(true);
    createSubtasks(task.id, rows.map((r) => ({
      name: r.name.trim(),
      description: r.description?.trim() || null,
      assigned_to: Number(r.assigned_to),
      start_date: r.start_date,
      due_date: r.due_date,
    })))
      .then((res) => {
        toast.success(`${res.message} Each one is on its person's My Tasks.`, { style: { color: "#16a34a" } });
        onDone?.(res);
      })
      .catch((e) => {
        // "subtasks.2.due_date" → the third row
        const byRow = {};
        Object.entries(e.payload?.errors ?? {}).forEach(([k, messages]) => {
          const index = Number(k.split(".")[1]);
          if (rows[index] && !byRow[rows[index].key]) byRow[rows[index].key] = messages[0];
        });
        setRowErrors(byRow);
        toast.error(e.message || "Failed to add the sub-tasks.", { style: { color: "#dc2626" } });
      })
      .finally(() => setSaving(false));
  };

  const people = plan?.people ?? [];
  const span = plan?.task;

  return (
    <Dialog open={Boolean(task)} onOpenChange={(open) => !open && !saving && onClose()}>
      <DialogContent className="max-h-[90vh] gap-0 overflow-hidden p-0 sm:max-w-3xl">
        <DialogHeader className="border-b border-slate-100 px-6 py-5 text-left">
          <DialogTitle className="flex items-center gap-2 text-slate-900">
            <span className="flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600">
              {adding ? <Plus size={16} /> : <Sparkles size={16} />}
            </span>
            {adding ? "Add sub-tasks" : "Split into sub-tasks"}
          </DialogTitle>
          <DialogDescription className="pt-1 text-slate-500">
            <span className="font-medium text-slate-700">{task?.name}</span>
            {span && <> · {fmtRange(span.start_date, span.due_date)}</>}
          </DialogDescription>
        </DialogHeader>

        <div className="max-h-[60vh] overflow-y-auto px-6 py-5">
          {phase === "loading" && (
            <div className="space-y-3" role="status">
              <p className="flex items-center gap-2 text-sm text-slate-500">
                <Loader2 size={15} className="animate-spin text-indigo-500" /> {adding && !plan ? "Loading…" : "Breaking the task into steps…"}
              </p>
              {[0, 1, 2].map((i) => <div key={i} className="h-24 animate-pulse rounded-xl bg-slate-100" />)}
            </div>
          )}

          {phase === "error" && (
            <div className="rounded-xl border border-rose-100 bg-rose-50 px-4 py-3 text-sm text-rose-600">
              <p>{error}</p>
              <button type="button" onClick={() => (plan || !adding ? suggest(asked.current.note) : startBlank())}
                className="mt-2 inline-flex items-center gap-1.5 font-semibold text-rose-700 hover:underline">
                <RefreshCw size={13} /> Try again
              </button>
            </div>
          )}

          {phase === "ready" && (
            <div className="space-y-3">
              {plan?.basis && (
                <p className="flex items-start gap-1.5 rounded-lg bg-indigo-50/60 px-3 py-2 text-xs text-indigo-700">
                  <Sparkles size={12} className="mt-0.5 shrink-0" /> <span>{plan.basis}</span>
                </p>
              )}
              {rows.length === 0 ? (
                <p className="rounded-xl border border-slate-100 bg-slate-50 px-4 py-3 text-sm text-slate-500">
                  No more sub-tasks to suggest. Add your own below, or press “{adding ? "Suggest more" : "Suggest again"}” or add a note for more.
                </p>
              ) : (
                <div className="flex justify-between px-1 text-[11px] font-medium text-slate-400">
                  <span>{fmtDate(span.start_date)}</span>
                  <span>Timeline</span>
                  <span>{fmtDate(span.due_date)}</span>
                </div>
              )}

              {rows.map((r, i) => (
                <div key={r.key} className={`rounded-xl border bg-white p-3 ${rowErrors[r.key] ? "border-rose-200" : "border-slate-200"}`}>
                  <div className="flex items-start gap-3">
                    <span className="mt-2 flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-indigo-50 text-[10px] font-semibold text-indigo-600">
                      {i + 1}
                    </span>
                    <div className="min-w-0 flex-1 space-y-2">
                      <input value={r.name} onChange={(e) => update(r.key, { name: e.target.value })} maxLength={150} autoFocus={r.own}
                        placeholder="Sub-task name" aria-label={`Sub-task ${i + 1} name`} className={`${field} font-medium`} />
                      <textarea value={r.description ?? ""} onChange={(e) => update(r.key, { description: e.target.value })} rows={2}
                        placeholder="What's done when it's finished (optional)" aria-label={`Sub-task ${i + 1} description`}
                        className={`${field} resize-y text-xs`} />
                      <div className="grid grid-cols-1 gap-2 sm:grid-cols-[1.4fr_1fr_1fr]">
                        <label className="space-y-1 text-[11px] font-medium text-slate-500">
                          <span>Assigned to</span>
                          <select value={r.assigned_to ?? ""} onChange={(e) => update(r.key, { assigned_to: e.target.value })} className={field}>
                            {people.map((p) => (
                              <option key={p.id} value={p.id}>{p.name}{p.department ? ` · ${p.department}` : ""}</option>
                            ))}
                          </select>
                        </label>
                        <label className="space-y-1 text-[11px] font-medium text-slate-500">
                          <span>Start</span>
                          <input type="date" value={r.start_date} min={span.start_date} max={span.due_date}
                            onChange={(e) => update(r.key, { start_date: e.target.value })} className={field} />
                        </label>
                        <label className="space-y-1 text-[11px] font-medium text-slate-500">
                          <span>Due</span>
                          <input type="date" value={r.due_date} min={r.start_date || span.start_date} max={span.due_date}
                            onChange={(e) => update(r.key, { due_date: e.target.value })} className={field} />
                        </label>
                      </div>
                      <TimelineBar from={span.start_date} to={span.due_date} start={r.start_date} due={r.due_date} />
                      {rowErrors[r.key] && <p className="text-xs text-rose-500">{rowErrors[r.key]}</p>}
                    </div>
                    <button type="button" onClick={() => remove(r.key)} title="Remove this sub-task" aria-label={`Remove sub-task ${i + 1}`}
                      className="rounded-md p-1.5 text-slate-400 hover:bg-rose-50 hover:text-rose-600">
                      <X size={15} />
                    </button>
                  </div>
                </div>
              ))}

              <button type="button" onClick={addRow}
                className="flex w-full items-center justify-center gap-1.5 rounded-xl border border-dashed border-slate-300 py-2.5 text-sm font-medium text-slate-500 hover:border-indigo-300 hover:text-indigo-600">
                <Plus size={15} /> Add a sub-task
              </button>
            </div>
          )}
        </div>

        <div className="space-y-3 border-t border-slate-100 px-6 py-4">
          {phase !== "loading" && (plan || !adding) && (
            <div className="flex flex-col gap-2 sm:flex-row">
              <input value={note} onChange={(e) => setNote(e.target.value)} maxLength={500}
                onKeyDown={(e) => e.key === "Enter" && !saving && suggest(note, true)}
                placeholder="Ask for changes, e.g. “only 3 steps”, “add a review step”, “spread across the team”"
                aria-label="Note for the suggestion" className={`${field} flex-1`} />
              <button type="button" onClick={() => suggest(note, true)} disabled={saving}
                title="Same note again: a more detailed, alternative or more compact plan"
                className="inline-flex items-center justify-center gap-1.5 rounded-lg border border-indigo-100 px-4 py-2 text-sm font-semibold text-indigo-700 hover:bg-indigo-50 disabled:opacity-50">
                {adding ? <Sparkles size={14} /> : <RefreshCw size={14} />} {adding ? "Suggest more" : "Suggest again"}
              </button>
            </div>
          )}
          <DialogFooter className="items-center sm:justify-between">
            <p className="text-xs text-slate-400">
              {adding ? "They join the sub-tasks this task already has." : "Suggested from the task’s title, description and dates. Check them before adding."}
            </p>
            <div className="flex gap-2">
              <button type="button" onClick={onClose} disabled={saving}
                className="rounded-lg border border-slate-200 px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50 disabled:opacity-50">
                Cancel
              </button>
              <button type="button" onClick={save} disabled={phase !== "ready" || rows.length === 0 || saving}
                className="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-50">
                {saving && <Loader2 size={14} className="animate-spin" />}
                {saving ? "Adding…" : `Add ${rows.length} sub-task${rows.length === 1 ? "" : "s"}`}
              </button>
            </div>
          </DialogFooter>
        </div>
      </DialogContent>
    </Dialog>
  );
}
