// components/task/allTasks/WorkUpdates.jsx: a person's work updates on their My Team / All Tasks page
import { useEffect, useState } from "react";
import { AlertCircle, CheckCircle2, ClipboardCheck, Clock, ListTodo } from "lucide-react";
import { browserTimezone } from "@/context/OnlineTimeContext";
import { EmptyNote } from "./shared";

const RANGES = [7, 14, 30];
const REFRESH_MS = 60_000;

const timeOf = (iso) => (iso ? new Date(iso).toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" }) : "—");
const dayKey = (iso) => new Date(iso).toDateString();
const dayLabel = (iso) => {
  const d = new Date(iso);
  const today = new Date();
  const yesterday = new Date();
  yesterday.setDate(today.getDate() - 1);
  if (d.toDateString() === today.toDateString()) return "Today";
  if (d.toDateString() === yesterday.toDateString()) return "Yesterday";
  return d.toLocaleDateString([], { weekday: "short", day: "numeric", month: "short", year: "numeric" });
};

/** 200 → "3m", 3900 → "1h 5m" */
function duration(seconds) {
  const mins = Math.max(1, Math.round(seconds / 60));
  if (mins < 60) return `${mins}m`;
  return mins % 60 ? `${Math.floor(mins / 60)}h ${mins % 60}m` : `${mins / 60}h`;
}

/** Loads the person's updates and refreshes them every minute. `fetcher`: fetchMemberWorkUpdates or fetchUserWorkUpdates (stable) */
export function useWorkUpdates(userId, days, fetcher) {
  const [data, setData] = useState(null);
  const [error, setError] = useState("");

  useEffect(() => {
    let alive = true;
    const load = () =>
      fetcher(userId, days, browserTimezone())
        .then((d) => {
          if (!alive) return;
          setData(d);
          setError("");
        })
        .catch((e) => alive && setError(e.message || "Failed to load the updates."));

    load();
    const id = window.setInterval(load, REFRESH_MS);
    return () => {
      alive = false;
      window.clearInterval(id);
    };
  }, [userId, days, fetcher]);

  return { data, error };
}

function StatusBadge({ update }) {
  if (!update.submitted_at) {
    return (
      <span className="inline-flex items-center gap-1 rounded-full bg-rose-50 px-2 py-0.5 text-[11px] font-semibold text-rose-600">
        <AlertCircle size={12} /> Not given yet
      </span>
    );
  }
  if (update.on_time) {
    return (
      <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700">
        <CheckCircle2 size={12} /> On time
      </span>
    );
  }
  return (
    <span className="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-700">
      <Clock size={12} /> Late by {duration(update.late_seconds)}
    </span>
  );
}

function Tile({ label, value, tone }) {
  return (
    <div className="rounded-2xl border border-slate-100 bg-white p-4">
      <p className="text-xs font-medium uppercase tracking-wider text-slate-400">{label}</p>
      <p className={`text-xl font-bold ${tone}`}>{value}</p>
    </div>
  );
}

/** The person's updates by day, newest first, each with its task and whether it was on time */
export function WorkUpdatesSection({ data, error, days, onDaysChange, userName }) {
  const updates = data?.updates ?? [];
  const groups = [];
  updates.forEach((u) => {
    const at = u.submitted_at ?? u.due_at;
    const key = dayKey(at);
    const group = groups[groups.length - 1];
    if (group?.key === key) group.items.push(u);
    else groups.push({ key, label: dayLabel(at), items: [u] });
  });

  return (
    <section className="space-y-4 rounded-2xl border border-slate-100 bg-white p-5 shadow-sm">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="flex items-center gap-2 font-semibold text-slate-900">
            <ClipboardCheck size={18} className="text-indigo-500" /> Work Updates
          </h2>
          <p className="text-xs text-slate-500">
            {data?.interval_label
              ? `${userName} gives an update every ${data.interval_label} while online (their company's Update Timing).`
              : `${userName} isn't asked for updates: there's no Update Timing for them.`}
          </p>
        </div>
        <div className="flex gap-1 rounded-full border border-slate-200 bg-white p-1 shadow-sm">
          {RANGES.map((n) => (
            <button
              key={n}
              type="button"
              onClick={() => onDaysChange(n)}
              className={`rounded-full px-4 py-1.5 text-sm font-medium transition ${
                days === n ? "bg-indigo-600 text-white shadow" : "text-slate-600 hover:bg-slate-50"
              }`}
            >
              {n} days
            </button>
          ))}
        </div>
      </div>

      {error && !data && <p className="text-sm text-rose-500">{error}</p>}
      {!error && !data && <p className="py-6 text-center text-sm text-slate-400">Loading the updates...</p>}

      {data && (
        <>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <Tile label="Given" value={data.given} tone="text-slate-900" />
            <Tile label="On time" value={data.on_time} tone="text-emerald-600" />
            <Tile label="Not given yet" value={data.not_given} tone={data.not_given ? "text-rose-600" : "text-slate-900"} />
          </div>

          {updates.length === 0 ? (
            <EmptyNote>No updates in the last {days} days.</EmptyNote>
          ) : (
            <div className="space-y-5">
              {groups.map((group) => (
                <div key={group.key}>
                  <p className="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-400">{group.label}</p>
                  <ul className="space-y-2">
                    {group.items.map((u) => (
                      <li key={u.id} className="rounded-xl border border-slate-100 p-3">
                        <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-500">
                          <span className="font-semibold text-slate-800 tabular-nums">
                            {u.submitted_at ? timeOf(u.submitted_at) : `Due ${timeOf(u.due_at)}`}
                          </span>
                          {u.submitted_at && u.due_at && <span className="tabular-nums">due {timeOf(u.due_at)}</span>}
                          <StatusBadge update={u} />
                          {u.task && (
                            <span className="inline-flex max-w-full items-center gap-1 truncate rounded-full bg-violet-50 px-2 py-0.5 font-medium text-violet-700">
                              <ListTodo size={12} className="shrink-0" />
                              <span className="truncate">{u.task.project ? `${u.task.name} · ${u.task.project}` : u.task.name}</span>
                            </span>
                          )}
                        </div>
                        {u.body && <p className="mt-2 whitespace-pre-line text-sm text-slate-700">{u.body}</p>}
                      </li>
                    ))}
                  </ul>
                </div>
              ))}
            </div>
          )}
        </>
      )}
    </section>
  );
}
