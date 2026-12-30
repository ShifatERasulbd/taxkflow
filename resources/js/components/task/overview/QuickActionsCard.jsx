// components/overview/QuickActionsCard.jsx
import { Link } from "react-router-dom";
import { Zap } from "lucide-react";
import Card from "./Card";
import { quickActions } from "./data";

const TINTS = {
  indigo: { tile: "bg-indigo-50/70 hover:bg-indigo-50", icon: "bg-indigo-100 text-indigo-600" },
  sky: { tile: "bg-sky-50/70 hover:bg-sky-50", icon: "bg-sky-100 text-sky-600" },
  orange: { tile: "bg-orange-50/70 hover:bg-orange-50", icon: "bg-orange-100 text-orange-500" },
  teal: { tile: "bg-teal-50/70 hover:bg-teal-50", icon: "bg-teal-100 text-teal-600" },
};

export default function QuickActionsCard({ actions = quickActions(), className = "" }) {
  return (
    <Card className={`p-5 ${className}`}>
      <h3 className="mb-4 flex items-center gap-2 font-semibold text-slate-900">
        <Zap size={18} className="text-indigo-500" /> Quick Actions
      </h3>
      <div className="grid grid-cols-2 gap-3">
        {actions.map((a) => {
          const Icon = a.icon;
          const t = TINTS[a.tint] ?? TINTS.indigo;
          return (
            <Link
              key={a.label}
              to={a.to}
              state={a.state}
              className={`flex flex-col items-center justify-center gap-2 rounded-2xl px-3 py-5 text-center text-xs font-semibold text-slate-700 shadow-sm transition ${t.tile}`}
            >
              <span className={`flex h-11 w-11 items-center justify-center rounded-full ${t.icon}`}>
                <Icon size={20} />
              </span>
              <span className="leading-tight">{a.label}</span>
            </Link>
          );
        })}
      </div>
    </Card>
  );
}