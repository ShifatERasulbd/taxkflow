// components/task/allTasks/OnlineTime.jsx: a person's online time on their All Tasks page (super admin) or My Team page
import { Fragment, useEffect, useState } from "react";
import { CalendarDays, ChevronDown, ChevronRight, Clock, Hourglass, Wifi } from "lucide-react";
import { browserTimezone } from "@/context/OnlineTimeContext";
import { fetchUserOnlineTime } from "@/pages/Task/Project/api";
import { EmptyNote } from "./shared";

const RANGES = [7, 14, 30];
/** A full bar is a working day, or the longest day shown when that's longer */
const DAY_SCALE_SECONDS = 8 * 3600;
const REFRESH_MS = 60_000;

/** 3725 → "1h 2m", 1500 → "25m", 20 → "<1m", 0 → "—" */
function formatHours(totalSeconds) {
  if (!totalSeconds || totalSeconds <= 0) return "—";
  const mins = Math.floor(totalSeconds / 60);
  if (mins < 1) return "<1m";
  if (mins < 60) return `${mins}m`;
  const hrs = Math.floor(mins / 60);
  return mins % 60 ? `${hrs}h ${mins % 60}m` : `${hrs}h`;
}

const timeOf = (iso) => (iso ? new Date(iso).toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" }) : "—");

/** "2026-11-19" as a local date (new Date("2026-11-19") would be UTC midnight) */
const dateOf = (key) => {
  const [y, m, d] = key.split("-").map(Number);
  return new Date(y, m - 1, d);
};

const sameDay = (a, b) => a.toDateString() === b.toDateString();

/** "today 05:40 PM", "yesterday 05:40 PM" or "19 Nov, 05:40 PM" */
function lastSeenLabel(iso) {
  const d = new Date(iso);
  const yesterday = new Date();
  yesterday.setDate(yesterday.getDate() - 1);
  if (sameDay(d, new Date())) return `today ${timeOf(iso)}`;
  if (sameDay(d, yesterday)) return `yesterday ${timeOf(iso)}`;
  return `${d.toLocaleDateString([], { day: "numeric", month: "short", year: "numeric" })}, ${timeOf(iso)}`;
}

/**
 * Loads the person's online time and refreshes it every minute, so "Online now" stays true.
 * `fetcher`: fetchUserOnlineTime (super admin) or fetchMemberOnlineTime (My Team); keep it a stable function.
 */
export function useUserOnlineTime(userId, days, fetcher = fetchUserOnlineTime) {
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
        .catch((e) => alive && setError(e.message || "Failed to load the online time."));

    load();
    const id = window.setInterval(load, REFRESH_MS);
    return () => {
      alive = false;
      window.clearInterval(id);
    };
  }, [userId, days, fetcher]);

  return { data, error };
}

/** "● Online now · since 09:12 AM" / "● Offline · last seen …" */
export function OnlineStatusPill({ data }) {
  if (!data) return null;

  if (data.current) {
    return (
      <span className="inline-flex items-center gap-2 rounded-full bg-emerald-50 px-3 py-1.5 text-sm font-medium text-emerald-700">
        <span className="h-2 w-2 rounded-full bg-emerald-500" />
        Online now · since {timeOf(data.current.online_since)}
      </span>
    );
  }

  return (
    <span className="inline-flex items-center gap-2 rounded-full bg-slate-100 px-3 py-1.5 text-sm font-medium text-slate-600">
      <span className="h-2 w-2 rounded-full bg-slate-400" />
      {data.last_seen_at ? `Offline · last seen ${lastSeenLabel(data.last_seen_at)}` : "Never online yet"}
    </span>
  );
}

function Tile({ icon: Icon, tone, label, value, sub }) {
  return (
    <div className="flex items-center gap-4 rounded-2xl border border-slate-100 bg-white p-4">
      <div className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-xl ${tone}`}>
        <Icon size={18} />
      </div>
      <div className="min-w-0">
        <p className="text-xs font-medium uppercase tracking-wider text-slate-400">{label}</p>
        <p className="text-xl font-bold text-slate-900">{value}</p>
        {sub && <p className="truncate text-xs text-slate-500">{sub}</p>}
      </div>
    </div>
  );
}

const headCls = "px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500";

function DayRow({ day, isToday, onlineNow, scale, expanded, onToggle }) {
  const hasSessions = day.sessions > 0;
  const live = isToday && onlineNow;

  return (
    <Fragment>
      <tr
        className={`border-t border-slate-100 ${hasSessions ? "cursor-pointer hover:bg-slate-50/60" : ""}`}
        onClick={hasSessions ? onToggle : undefined}
      >
        <td className="whitespace-nowrap px-4 py-3">
          <span className="flex items-center gap-2">
            {hasSessions ? (
              <button
                type="button"
                aria-expanded={expanded}
                aria-label={`${expanded ? "Hide" : "Show"} the sessions of ${day.date}`}
                className="text-slate-400 hover:text-indigo-600"
                onClick={(e) => {
                  e.stopPropagation();
                  onToggle();
                }}
              >
                {expanded ? <ChevronDown size={16} /> : <ChevronRight size={16} />}
              </button>
            ) : (
              <span className="w-4" />
            )}
            <span className={hasSessions ? "font-medium text-slate-800" : "text-slate-400"}>
              {dateOf(day.date).toLocaleDateString([], { weekday: "short", day: "numeric", month: "short", year: "numeric" })}
            </span>
            {isToday && <span className="rounded-full bg-indigo-50 px-2 py-0.5 text-[10px] font-semibold text-indigo-600">Today</span>}
          </span>
        </td>
        <td className="whitespace-nowrap px-4 py-3 text-slate-600">{hasSessions ? timeOf(day.first_login_at) : "—"}</td>
        <td className="whitespace-nowrap px-4 py-3 text-slate-600">
          {live ? <span className="font-medium text-emerald-600">Online now</span> : hasSessions ? timeOf(day.last_seen_at) : "—"}
        </td>
        <td className="px-4 py-3 text-slate-600 tabular-nums">{hasSessions ? day.sessions : "—"}</td>
        <td className="px-4 py-3">
          {hasSessions ? (
            <div className="flex items-center gap-3">
              <div className="h-2 w-28 shrink-0 overflow-hidden rounded-full bg-indigo-50" aria-hidden="true">
                <div className="h-full rounded-full bg-indigo-500" style={{ width: `${Math.max(2, (day.seconds / scale) * 100)}%` }} />
              </div>
              <span className="font-semibold text-slate-800 tabular-nums">{formatHours(day.seconds)}</span>
            </div>
          ) : (
            <span className="text-slate-400">Not online</span>
          )}
        </td>
      </tr>

      {expanded && hasSessions && (
        <tr className="bg-slate-50/70">
          <td colSpan={5} className="px-4 py-3 pl-12">
            <ul className="space-y-1.5">
              {(day.sessions_list ?? []).map((s, i) => (
                <li key={s.logged_in_at} className="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-600">
                  <span className="w-16 font-medium text-slate-500">Session {i + 1}</span>
                  <span className="tabular-nums">
                    {timeOf(s.logged_in_at)} → {s.live ? "now" : timeOf(s.last_seen_at)}
                  </span>
                  <span className="font-semibold text-slate-800 tabular-nums">{formatHours(s.seconds)}</span>
                  {s.live && <span className="rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold text-emerald-700">Online now</span>}
                </li>
              ))}
            </ul>
          </td>
        </tr>
      )}
    </Fragment>
  );
}

/** Status, today, the range's total and daily average, then one row per day (click a day for its sessions) */
export function OnlineTimeSection({ data, error, days, onDaysChange, userName }) {
  const [expanded, setExpanded] = useState(() => new Set());

  const list = data?.days ?? [];
  const today = list[0];
  const activeDays = list.filter((d) => d.seconds > 0).length;
  const average = activeDays ? (data?.total_seconds ?? 0) / activeDays : 0;
  const scale = Math.max(DAY_SCALE_SECONDS, ...list.map((d) => d.seconds));
  const otherTimezone = data && data.timezone !== browserTimezone();

  const toggle = (date) =>
    setExpanded((prev) => {
      const next = new Set(prev);
      if (next.has(date)) next.delete(date);
      else next.add(date);
      return next;
    });

  return (
    <section className="space-y-4 rounded-2xl border border-slate-100 bg-white p-5 shadow-sm">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="flex items-center gap-2 font-semibold text-slate-900">
            <Clock size={18} className="text-indigo-500" /> Online Time
          </h2>
          <p className="text-xs text-slate-500">
            Hours {userName} had the app open and in use, per day.
            {otherTimezone && ` Days follow their time zone (${data.timezone}).`}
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
      {!error && !data && <p className="py-6 text-center text-sm text-slate-400">Loading the online time...</p>}

      {data && (
        <>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <Tile
              icon={Wifi}
              tone={data.current ? "bg-emerald-50 text-emerald-600" : "bg-slate-100 text-slate-500"}
              label="Status"
              value={data.current ? "Online" : "Offline"}
              sub={
                data.current
                  ? `since ${timeOf(data.current.online_since)}`
                  : data.last_seen_at
                    ? `last seen ${lastSeenLabel(data.last_seen_at)}`
                    : "never online yet"
              }
            />
            <Tile
              icon={Clock}
              tone="bg-indigo-50 text-indigo-600"
              label="Today"
              value={formatHours(today?.seconds)}
              sub={today?.first_login_at ? `first login ${timeOf(today.first_login_at)}` : "not online today"}
            />
            <Tile
              icon={CalendarDays}
              tone="bg-sky-50 text-sky-600"
              label={`Last ${days} days`}
              value={formatHours(data.total_seconds)}
              sub={`online on ${activeDays} of ${days} days`}
            />
            <Tile
              icon={Hourglass}
              tone="bg-amber-50 text-amber-600"
              label="Daily average"
              value={formatHours(average)}
              sub="on the days online"
            />
          </div>

          {data.total_seconds === 0 && !data.current ? (
            <EmptyNote>{userName} wasn't online in the last {days} days.</EmptyNote>
          ) : (
            <div className="overflow-x-auto rounded-xl border border-slate-100">
              <table className="w-full min-w-[720px] text-sm">
                <thead className="bg-indigo-50/60">
                  <tr>
                    <th className={headCls}>Date</th>
                    <th className={headCls}>First login</th>
                    <th className={headCls}>Last activity</th>
                    <th className={headCls}>Sessions</th>
                    <th className={headCls}>Hours online</th>
                  </tr>
                </thead>
                <tbody>
                  {list.map((day, i) => (
                    <DayRow
                      key={day.date}
                      day={day}
                      isToday={i === 0}
                      onlineNow={Boolean(data.current)}
                      scale={scale}
                      expanded={expanded.has(day.date)}
                      onToggle={() => toggle(day.date)}
                    />
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </>
      )}
    </section>
  );
}
