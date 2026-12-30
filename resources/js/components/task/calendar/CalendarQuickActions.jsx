// components/calendar/CalendarQuickActions.jsx
import { Link } from "react-router-dom"; // Inertia: import { Link } from "@inertiajs/react" and use href=
import { Card } from "../overview";
import { quickActions } from "./data";

export default function CalendarQuickActions({ actions = quickActions() }) {
  return (
    <Card className="p-5">
      <h3 className="mb-3 font-semibold text-slate-900">Quick Actions</h3>
      <div className="grid grid-cols-4 gap-2">
        {actions.map((a) => {
          const Icon = a.icon;
          return (
            <Link
              key={a.label}
              to={a.to}
              className="flex flex-col items-center gap-1.5 rounded-xl bg-slate-50 px-1 py-3 text-center transition hover:bg-indigo-50"
            >
              <Icon size={22} className={a.color} />
              <span className="text-[11px] font-medium leading-tight text-slate-700">{a.label}</span>
            </Link>
          );
        })}
      </div>
    </Card>
  );
}
