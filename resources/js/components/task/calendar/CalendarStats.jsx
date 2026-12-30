// components/calendar/CalendarStats.jsx
import { STAT_CARDS } from "./data";

function CalendarStatCard({ card, value, note }) {
  const Icon = card.icon;
  return (
    <div className={`relative overflow-hidden rounded-2xl border bg-gradient-to-br p-5 shadow-sm ${card.card}`}>
      {note && (
        <span className="absolute right-4 top-3 rounded-full bg-white/70 px-2 py-0.5 text-xs font-semibold text-slate-500">
          {note}
        </span>
      )}
      <div className="flex items-center gap-4">
        <div className={`flex h-14 w-14 items-center justify-center rounded-full ${card.iconBg}`}>
          <Icon size={26} />
        </div>
        <div>
          <p className="text-3xl font-bold leading-none text-slate-900">{value}</p>
          <p className="mt-1.5 text-sm text-slate-500">{card.label}</p>
        </div>
      </div>
      <svg viewBox="0 0 200 30" preserveAspectRatio="none" className="pointer-events-none absolute inset-x-0 bottom-0 h-8 w-full">
        <path d="M0 22 C30 8, 60 28, 100 16 S170 6, 200 14 L200 30 L0 30 Z" fill={card.wave} fillOpacity="0.5" />
      </svg>
    </div>
  );
}

/** stats: calendarStats(); monthName labels the "Due This Month" card with the month on screen */
export default function CalendarStats({ stats, monthName }) {
  const notes = {
    total: stats.total ? `${stats.completed} done` : null,
    month: monthName,
  };

  return (
    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
      {STAT_CARDS.map((card) => (
        <CalendarStatCard key={card.key} card={card} value={stats[card.key] ?? 0} note={notes[card.key]} />
      ))}
    </div>
  );
}
