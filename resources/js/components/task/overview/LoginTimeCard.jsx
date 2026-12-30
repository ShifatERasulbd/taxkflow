import { Clock } from "lucide-react";
import Card from "./Card";
import { IDLE_AFTER_MS } from "@/context/OnlineTimeContext";
import { formatClock, useOnlineTime } from "@/hooks/useOnlineTime";

const timeOf = (iso) => (iso ? new Date(iso).toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" }) : "");

/** "2026-11-19" as a local date (new Date("2026-11-19") would be UTC midnight) */
const dateOf = (key) => {
  const [y, m, d] = key.split("-").map(Number);
  return new Date(y, m - 1, d);
};

function StatusLine({ online, idle, onlineSince, today }) {
  if (online) {
    return (
      <p className="flex items-center justify-center gap-1.5 text-xs text-slate-600">
        <span className="h-2 w-2 rounded-full bg-emerald-500" /> Online now · since {timeOf(onlineSince)}
      </p>
    );
  }
  if (idle) {
    return (
      <p className="flex items-center justify-center gap-1.5 text-xs text-slate-600">
        <span className="h-2 w-2 rounded-full bg-amber-400" /> Away · paused after {IDLE_AFTER_MS / 60000} min without activity
      </p>
    );
  }
  return (
    <p className="flex items-center justify-center gap-1.5 text-xs text-slate-500">
      <span className="h-2 w-2 rounded-full bg-slate-300" />
      {today?.last_seen_at ? `Offline · last seen ${timeOf(today.last_seen_at)}` : "Offline"}
    </p>
  );
}

/** The signed-in user's online time today (live); every day's total is kept on the server (OnlineTimeTracker) */
export default function LoginTimeCard({ className = "" }) {
  const { loading, error, idle, online, onlineSince, today } = useOnlineTime();

  return (
    <Card className={`p-5 ${className}`}>
      <div className="mb-3 flex items-center justify-between gap-2">
        <h3 className="flex items-center gap-2 font-semibold text-slate-900">
          <Clock size={18} className="text-indigo-500" /> Online Time
        </h3>
        {today && (
          <span className="text-xs font-medium text-slate-500">
            {dateOf(today.date).toLocaleDateString([], { weekday: "short", day: "numeric", month: "short", year: "numeric" })}
          </span>
        )}
      </div>

      <div className="rounded-2xl bg-slate-50 px-4 py-5 text-center">
        <p className="text-4xl font-bold tracking-tight text-slate-900 tabular-nums">
          {loading || !today ? "--:--:--" : formatClock(today.seconds)}
        </p>
        <p className="mb-2 mt-0.5 text-xs text-slate-500">online today</p>
        {today && <StatusLine online={online} idle={idle} onlineSince={onlineSince} today={today} />}
        {today?.first_login_at && (
          <p className="mt-1 text-xs text-slate-500">
            First login {timeOf(today.first_login_at)} · {today.sessions} {today.sessions === 1 ? "session" : "sessions"}
          </p>
        )}
        {error && (
          <p className="mt-2 text-xs text-rose-600">
            {today ? "Couldn't reach the server — the time will catch up on the next try." : error}
          </p>
        )}
      </div>
    </Card>
  );
}
