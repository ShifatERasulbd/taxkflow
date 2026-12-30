import { useEffect, useState } from "react";
import { useOnlineTimeContext } from "@/context/OnlineTimeContext";

/** 3725 → "01:02:05" */
export function formatClock(totalSeconds) {
  const safe = Math.max(0, Math.floor(totalSeconds));
  const hrs = String(Math.floor(safe / 3600)).padStart(2, "0");
  const mins = String(Math.floor((safe % 3600) / 60)).padStart(2, "0");
  const secs = String(safe % 60).padStart(2, "0");
  return `${hrs}:${mins}:${secs}`;
}

/**
 * The signed-in user's online time per day, from the heartbeats OnlineTimeProvider sends.
 * Between heartbeats today's time keeps ticking locally, at most idle_gap_seconds past the last
 * answer, so the clock stops if the heartbeats fail; it never ticks while the user is idle.
 */
export function useOnlineTime() {
  const { summary, syncedAt, idle, error } = useOnlineTimeContext();
  const [now, setNow] = useState(() => Date.now());

  useEffect(() => {
    const id = window.setInterval(() => setNow(Date.now()), 1000);
    return () => window.clearInterval(id);
  }, []);

  const online = Boolean(summary?.current) && !idle;
  const capMs = (summary?.idle_gap_seconds ?? 180) * 1000;
  const liveSeconds = online ? Math.min(Math.max(0, now - syncedAt), capMs) / 1000 : 0;

  const days = (summary?.days ?? []).map((d, i) => (i === 0 ? { ...d, seconds: d.seconds + liveSeconds } : d));

  return {
    loading: !summary && !error,
    error,
    idle,
    online,
    onlineSince: online ? summary.current.online_since : null,
    days,
    today: days[0] ?? null,
  };
}
