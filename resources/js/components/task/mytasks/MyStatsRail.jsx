// components/mytasks/MyStatsRail.jsx
import MyStatCard from "./MyStatCard";
import { STAT_CARDS } from "./data";

/** `stats`: the counts from myStats() */
export default function MyStatsRail({ stats, className = "" }) {
  return (
    <div className={`grid grid-cols-2 gap-4 xl:grid-cols-1 xl:content-start ${className}`}>
      {STAT_CARDS.map((s) => <MyStatCard key={s.key} stat={{ ...s, value: stats?.[s.key] ?? 0 }} />)}
    </div>
  );
}
