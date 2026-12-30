import { useCallback, useEffect, useMemo, useState } from "react";
import { useNavigate } from "react-router-dom";
import { Card } from "@/components/task/overview";
import {
  CalendarHeader, CalendarStats, CalendarToolbar, MonthGrid, DayTaskList,
  TodaysAgendaCard, UpcomingDeadlinesCard, CalendarQuickActions,
} from "@/components/task/calendar";
import { calendarStats, quickActions, taskState, toEvent, upcomingDeadlines } from "@/components/task/calendar/data";
import {
  buildMonthGrid, buildWeek, fromKey, isSameDay, monthRange, rangeLabel, shiftDate, sortEvents, toKey,
} from "@/components/task/calendar/utils";
import { useAppContext } from "@/context/AppContext";
import { fetchCalendarTasks, fetchScheduledTasks } from "@/pages/Task/Project/api";

/**
 * The Task module's tasks on a calendar, each as a bar from its start date to its due date; a
 * recurring task has one on every repeat, the ones whose copy isn't added yet as "Scheduled". Everyone sees the tasks
 * assigned to them; roles with read-projects also see their organization's project tasks (the API
 * decides which).
 */
export default function TaskCalendar() {
  const navigate = useNavigate();
  const { user, setPageTitle, can, canOpen } = useAppContext();
  const todayDate = useMemo(() => new Date(), []);
  const today = toKey(todayDate);
  const [view, setView] = useState("Month");
  const [selected, setSelected] = useState(todayDate);
  const [tasks, setTasks] = useState([]);
  // Upcoming repeats for the days on screen, fetched again when they change
  const [scheduled, setScheduled] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [filters, setFilters] = useState({ states: [], mineOnly: false });

  const days = view === "Week" ? buildWeek(selected) : buildMonthGrid(selected.getFullYear(), selected.getMonth());
  const selectedKey = toKey(selected);
  const [rangeFrom, rangeTo] = view === "Day" ? [selectedKey, selectedKey] : [toKey(days[0]), toKey(days[days.length - 1])];

  useEffect(() => {
    setPageTitle("Calendar");
  }, [setPageTitle]);

  useEffect(() => {
    let alive = true;
    fetchCalendarTasks()
      .then((list) => alive && setTasks(list))
      .catch((e) => alive && setError(e.message || "Failed to load the calendar tasks."))
      .finally(() => alive && setLoading(false));
    return () => { alive = false; };
  }, []);

  useEffect(() => {
    let alive = true;
    // Without them the calendar still shows every task, so a failure only leaves the repeats out
    fetchScheduledTasks(rangeFrom, rangeTo)
      .then((list) => alive && setScheduled(list))
      .catch(() => alive && setScheduled([]));
    return () => { alive = false; };
  }, [rangeFrom, rangeTo]);

  const userId = user?.id;
  const canReadProjects = can("read", "projects");
  const hasOthersTasks = [...tasks, ...scheduled].some((t) => t.assignee?.id !== userId);

  const passesFilters = useCallback(
    (t) =>
      (!filters.mineOnly || t.assignee?.id === userId) &&
      (filters.states.length === 0 || filters.states.includes(taskState(t, today))),
    [filters, userId, today]
  );
  const shown = useMemo(() => tasks.filter(passesFilters), [tasks, passesFilters]);
  const shownScheduled = useMemo(() => scheduled.filter(passesFilters), [scheduled, passesFilters]);

  const events = useMemo(
    () => [...shown, ...shownScheduled].filter((t) => t.due_date || t.start_date).map((t) => toEvent(t, today)),
    [shown, shownScheduled, today]
  );

  // Stats and Upcoming Deadlines count the tasks that exist, not the repeats still to come
  const [monthStart, monthEnd] = monthRange(selected);
  const stats = useMemo(() => calendarStats(shown, today, [monthStart, monthEnd]), [shown, today, monthStart, monthEnd]);
  const upcoming = useMemo(() => upcomingDeadlines(shown), [shown]);

  // Due that day, or (a recurring task) repeating that day
  const onSelected = events.filter((e) => e.date === selectedKey).sort(sortEvents);
  // Running through the day (started on or before it, due on or after it) but shown on another day
  const runningOnSelected = events
    .filter((e) => e.date !== selectedKey && e.task.start_date && e.task.start_date <= selectedKey && (e.task.due_date || e.date) >= selectedKey)
    .sort(sortEvents);

  // Project tasks open on their project's Planning page (for roles that can see it); your own tasks on My Tasks;
  // a repeat still to come on Recurring Tasks
  const linkFor = (task) => {
    if (task.scheduled) return canOpen("/task/recurring-tasks") ? "/task/recurring-tasks" : null;
    if (task.project && canReadProjects) return `/projects/${task.project.id}/planning`;
    if (task.assignee?.id === userId && canOpen("/task/my-tasks")) return "/task/my-tasks";
    return null;
  };

  return (
    <div className="space-y-6 p-6">
      <CalendarHeader
        view={view}
        onViewChange={setView}
        onCreate={() => navigate("/task/tasks/add")}
        filters={filters}
        onFiltersChange={setFilters}
        canFilterMine={hasOthersTasks}
      />

      {error && (
        <p className="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">{error}</p>
      )}
      {!error && !loading && tasks.length === 0 && (
        <p className="rounded-xl border border-slate-100 bg-white px-4 py-3 text-sm text-slate-500">
          No tasks yet. Tasks assigned to you — from Create Task or a project's Planning page — show up here from their start date
          to their due date, and recurring tasks on every repeat.
        </p>
      )}

      <CalendarStats
        stats={stats}
        monthName={selected.toLocaleDateString("en-US", { month: "short", year: "numeric" })}
      />

      <div className="grid grid-cols-1 gap-4 xl:grid-cols-[1fr_340px]">
        <Card>
          <CalendarToolbar
            label={rangeLabel(selected, view)}
            onPrev={() => setSelected((d) => shiftDate(d, view, -1))}
            onNext={() => setSelected((d) => shiftDate(d, view, 1))}
            onToday={() => setSelected(new Date())}
          />
          {loading ? (
            <p className="px-5 pb-5 text-sm text-slate-500">Loading tasks…</p>
          ) : view === "Day" ? (
            <DayTaskList onDay={onSelected} running={runningOnSelected} linkFor={linkFor} />
          ) : (
            <MonthGrid
              days={days}
              month={view === "Month" ? selected.getMonth() : null}
              tall={view === "Week"}
              events={events}
              selected={selected}
              today={todayDate}
              onSelect={setSelected}
              linkFor={linkFor}
            />
          )}
        </Card>

        <div className="space-y-4">
          {/* Due or repeating that day, then the tasks running through it (its bars on the grid) */}
          <TodaysAgendaCard date={selected} isToday={isSameDay(selected, todayDate)} items={[...onSelected, ...runningOnSelected]} />
          <UpcomingDeadlinesCard tasks={upcoming} today={today} onPick={(t) => setSelected(fromKey(t.due_date))} />
          <CalendarQuickActions actions={quickActions(canOpen)} />
        </div>
      </div>
    </div>
  );
}
