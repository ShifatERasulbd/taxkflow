import { useEffect, useMemo, useState } from "react";
import {
  OverviewHero,
  StatsGrid,
  TaskOverviewCard,
  QuickActionsCard,
  UpcomingDeadlinesCard,
  MyTasksCard,
  LoginTimeCard
} from "@/components/task/overview";
import {
  STAT_CARDS, inPeriod, overviewStats, periodRange, quickActions, recentActivity, trendSeries,
} from "@/components/task/overview/data";
import { STATUS_META, TONES, dueLabel, taskState, upcomingDeadlines } from "@/components/task/calendar/data";
import { toKey } from "@/components/task/calendar/utils";
import { useAppContext } from "@/context/AppContext";
import { fetchCalendarTasks } from "@/pages/Task/Project/api";

/** Task Management overview over the same tasks as the Calendar: your own, plus every project's for project readers */
export default function TaskOverview() {
  const { user, setPageTitle, canOpen } = useAppContext();
  const [period, setPeriod] = useState("This Week");
  const [tasks, setTasks] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const todayDate = useMemo(() => new Date(), []);
  const today = toKey(todayDate);

  useEffect(() => {
    setPageTitle("Task Overview");
  }, [setPageTitle]);

  useEffect(() => {
    let alive = true;
    fetchCalendarTasks()
      .then((list) => alive && setTasks(list))
      .catch((e) => alive && setError(e.message || "Failed to load the tasks."))
      .finally(() => alive && setLoading(false));
    return () => { alive = false; };
  }, []);

  const range = useMemo(() => periodRange(period, todayDate), [period, todayDate]);
  const inRange = useMemo(() => tasks.filter((t) => inPeriod(t, range, today)), [tasks, range, today]);
  const stats = useMemo(() => overviewStats(inRange, today, user?.id), [inRange, today, user?.id]);
  const trend = useMemo(() => trendSeries(tasks, range), [tasks, range]);
  const mine = useMemo(() => tasks.filter((t) => t.assignee?.id === user?.id), [tasks, user?.id]);
  const activity = useMemo(() => recentActivity(tasks), [tasks]);

  const deadlines = useMemo(
    () =>
      upcomingDeadlines(tasks)
        .slice(0, 4)
        .map((t) => {
          const state = taskState(t, today);
          return {
            id: t.id,
            title: t.name,
            sub: t.project?.name ?? "No project",
            date: dueLabel(t, today),
            dot: TONES[STATUS_META[state]?.tone ?? "amber"].dot,
            today: state === "overdue" || t.due_date === today,
          };
        }),
    [tasks, today]
  );

  return (
    <div className="space-y-5 p-6">
      {error && <p className="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">{error}</p>}
      {!error && !loading && tasks.length === 0 && (
        <p className="rounded-xl border border-slate-100 bg-white px-4 py-3 text-sm text-slate-500">
          No tasks yet. Tasks assigned to you — from Create Task or a project's Planning page — are counted here.
        </p>
      )}

      <div className="grid grid-cols-1 gap-5 xl:grid-cols-[2fr_1.1fr]">
        <OverviewHero canCreate={canOpen("/task/tasks/add")} />
        <StatsGrid stats={STAT_CARDS.map((c) => ({ ...c, value: loading ? "–" : stats[c.key] }))} />
      </div>

      <div className="grid grid-cols-1 gap-5 lg:grid-cols-2 xl:grid-cols-[1.8fr_1fr_1.6fr]">
        <TaskOverviewCard period={period} onPeriodChange={setPeriod} stats={stats} trend={loading ? [] : trend} />
        <QuickActionsCard actions={quickActions(canOpen)} />
        <UpcomingDeadlinesCard className="lg:col-span-2 xl:col-span-1" items={deadlines} />
      </div>

      <div className="grid grid-cols-1 gap-5 xl:grid-cols-[1.75fr_1fr]">
        <MyTasksCard tasks={mine} today={today} />
        <LoginTimeCard />
      </div>
    </div>
  );
}