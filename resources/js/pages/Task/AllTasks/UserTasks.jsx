import { useEffect, useMemo, useState } from "react";
import { Link, useLocation, useParams } from "react-router-dom";
import Redirect from '@/components/Redirect';
import { CircleUserRound, Pencil, RefreshCw, Trash2 } from "lucide-react";
import {
  ALL_TASKS_PATH, AllTasksHeader, CountTiles, EmptyNote, PageError, PageLoading, SearchBox, companyPath,
} from "@/components/task/allTasks/shared";
import { OnlineStatusPill, OnlineTimeSection, useUserOnlineTime } from "@/components/task/allTasks/OnlineTime";
import DeleteTaskDialog from "@/components/task/DeleteTaskDialog";
import AttachmentList from "@/components/task/attachments/AttachmentList";
import { dueInfo } from "@/components/task/mytasks/data";
import { TASK_STATUS, fmtShort, toneClass } from "@/components/task/projectPlanning/planningData";
import { todayISO } from "@/components/task/projects/constants";
import { frequencyLabel } from "@/components/task/recurringTask/data";
import { useAppContext } from "@/context/AppContext";
import { WorkUpdatesSection, useWorkUpdates } from "@/components/task/allTasks/WorkUpdates";
import { fetchAllTaskUser, fetchUserOnlineTime, fetchUserWorkUpdates } from "@/pages/Task/Project/api";
import { fetchMemberOnlineTime, fetchMemberTasks, fetchMemberWorkUpdates } from "@/pages/Team/api";

const isOverdue = (t, today) => t.status !== "completed" && Boolean(t.due_date) && t.due_date < today;

const FILTERS = [
  { key: "all", label: "All", match: () => true },
  { key: "pending", label: "Pending", match: (t) => t.status === "pending" },
  { key: "in_progress", label: "In Progress", match: (t) => t.status === "in_progress" },
  { key: "completed", label: "Completed", match: (t) => t.status === "completed" },
  { key: "overdue", label: "Overdue", match: isOverdue },
];

const DUE_TONE = {
  danger: "text-rose-500",
  info: "text-blue-500",
  muted: "text-slate-600",
  success: "text-emerald-600",
};

const headCls = "px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500";

/**
 * linkProjects: the viewer may open a project's Planning (read-projects; always for a super admin).
 * showActions: the Edit / Delete column, filled on the tasks the viewer may change (`can_edit`).
 */
function TaskRow({ task, today, linkProjects, showActions, onDelete }) {
  const { pathname } = useLocation();
  const due = task.due_date ? dueInfo(task, today) : { text: "—", tone: "muted" };
  const status = TASK_STATUS[task.status];

  return (
    <tr className="border-t border-slate-100 align-top hover:bg-slate-50/60">
      <td className="px-4 py-3">
        <p className="font-medium text-slate-800">{task.name}</p>
        {task.recurring && (
          <span className="mt-1 inline-flex items-center gap-1 rounded-full bg-violet-50 px-2 py-0.5 text-[10px] font-medium text-violet-600">
            <RefreshCw size={10} />
            {frequencyLabel(task.recurring.frequency)}
          </span>
        )}
        <AttachmentList attachments={task.attachments} className="mt-1.5" />
      </td>
      <td className="px-4 py-3">
        {task.project && linkProjects ? (
          <Link to={`/projects/${task.project.id}/planning`} className="font-medium text-indigo-600 hover:underline">
            {task.project.name}
          </Link>
        ) : task.project ? (
          <span className="font-medium text-slate-700">{task.project.name}</span>
        ) : (
          <span className="text-slate-400">Stand-alone</span>
        )}
      </td>
      <td className="px-4 py-3">
        <span className="flex items-center gap-1.5 text-slate-600">
          <span className={`h-2 w-2 shrink-0 rounded-full ${toneClass(task.department?.tone)}`} />
          {task.department?.name ?? "No Department"}
        </span>
      </td>
      <td className="whitespace-nowrap px-4 py-3 text-slate-600">{fmtShort(task.start_date)}</td>
      <td className={`whitespace-nowrap px-4 py-3 font-medium ${DUE_TONE[due.tone]}`}>{due.text}</td>
      <td className="px-4 py-3">
        <span className={`whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-medium ${status?.pill ?? "bg-slate-100 text-slate-600"}`}>
          {status?.label ?? task.status}
        </span>
      </td>
      {showActions && (
        <td className="whitespace-nowrap px-4 py-2 text-right">
          {task.can_edit && (
            <>
              <Link
                to={`/task/tasks/${task.id}/edit`}
                state={{ returnTo: pathname }}
                aria-label={`Edit ${task.name}`}
                title="Edit"
                className="inline-flex rounded-lg p-2 text-slate-500 hover:bg-indigo-50 hover:text-indigo-600"
              >
                <Pencil size={16} />
              </Link>
              <button
                type="button"
                onClick={() => onDelete(task)}
                aria-label={`Delete ${task.name}`}
                title="Delete"
                className="inline-flex rounded-lg p-2 text-slate-500 hover:bg-rose-50 hover:text-rose-600"
              >
                <Trash2 size={16} />
              </button>
            </>
          )}
        </td>
      )}
    </tr>
  );
}

/**
 * All Tasks, step 3 (super admin only): every task assigned to one person, on any project or stand-alone,
 * and their online time per day. Also opened from an organization's worker list
 * (/organizations/:id/users/:userId), then the breadcrumbs lead back there.
 *
 * source="team": My Team → a member (/team/:userId), for whoever may open My Team; only their own
 * company's users (TeamController::tasks / onlineTime).
 */
export default function AllTaskUser({ source }) {
  const { userId, id: organizationId } = useParams();
  const { user: viewer, setPageTitle, canTeam, hasPermission } = useAppContext();
  const [data, setData] = useState(null);
  const [error, setError] = useState("");
  const [filter, setFilter] = useState("all");
  const [search, setSearch] = useState("");
  const [toDelete, setToDelete] = useState(null);
  const [onlineDays, setOnlineDays] = useState(7);
  const fromTeam = source === "team";
  const online = useUserOnlineTime(userId, onlineDays, fromTeam ? fetchMemberOnlineTime : fetchUserOnlineTime);
  const [updateDays, setUpdateDays] = useState(7);
  const workUpdates = useWorkUpdates(userId, updateDays, fromTeam ? fetchMemberWorkUpdates : fetchUserWorkUpdates);
  const today = todayISO();
  const fromOrganization = Boolean(organizationId);
  const backTo = fromTeam ? "/team" : fromOrganization ? `/organizations/${organizationId}` : ALL_TASKS_PATH;
  const backLabel = fromTeam ? "Back to My Team" : fromOrganization ? "Back to the Organization" : "Back to All Tasks";

  useEffect(() => {
    setPageTitle(fromTeam ? "My Team" : fromOrganization ? "Organization Details" : "All Tasks");
  }, [setPageTitle, fromTeam, fromOrganization]);

  useEffect(() => {
    let alive = true;
    setData(null);
    setError("");
    (fromTeam ? fetchMemberTasks : fetchAllTaskUser)(userId)
      .then((d) => alive && setData(d))
      .catch((e) => alive && setError(e.status === 404 ? "This person no longer exists." : e.message || "Failed to load the tasks."));
    return () => { alive = false; };
  }, [userId, fromTeam]);

  const tasks = data?.tasks ?? [];

  const counts = useMemo(() => {
    const completed = tasks.filter((t) => t.status === "completed").length;
    return {
      total: tasks.length,
      completed,
      open: tasks.length - completed,
      overdue: tasks.filter((t) => isOverdue(t, today)).length,
    };
  }, [tasks, today]);

  const shown = useMemo(() => {
    const match = FILTERS.find((f) => f.key === filter)?.match ?? (() => true);
    const q = search.trim().toLowerCase();
    return tasks.filter(
      (t) => match(t, today) && (!q || `${t.name} ${t.project?.name ?? ""} ${t.department?.name ?? ""}`.toLowerCase().includes(q)),
    );
  }, [tasks, filter, search, today]);

  // As on My Team itself; AppLayout renders before it has loaded the viewer
  if (fromTeam && viewer && !canTeam("read")) return <Redirect to="/dashboard" />;
  if (error) return <PageError message={error} backTo={backTo} backLabel={backLabel} />;
  if (!data) return <PageLoading message="Loading Tasks..." />;

  const { user } = data;
  const showActions = tasks.some((t) => t.can_edit);
  // Its sub-tasks went with it
  const handleDeleted = (gone) =>
    setData((d) => ({ ...d, tasks: d.tasks.filter((t) => t.id !== gone.id && t.parent_id !== gone.id) }));
  const company = user.organization ?? { id: "none", name: "Without a Company" };
  const crumbs = fromTeam
    ? [
        { label: "My Team", to: backTo },
        { label: user.name },
      ]
    : fromOrganization
    ? [
        { label: "Organizations", to: "/organizations" },
        { label: user.organization?.name ?? "Organization", to: backTo },
        { label: user.name },
      ]
    : [
        { label: "All Tasks", to: ALL_TASKS_PATH },
        { label: company.name, to: companyPath(company.id) },
        { label: user.name },
      ];

  return (
    <div className="space-y-6 p-6">
      <AllTasksHeader
        icon={CircleUserRound}
        title={user.name}
        subtitle={[user.email, user.department?.name].filter(Boolean).join(" · ")}
        crumbs={crumbs}
      >
        <OnlineStatusPill data={online.data} />
      </AllTasksHeader>

      <CountTiles counts={counts} />

      <section className="space-y-4 rounded-2xl border border-slate-100 bg-white p-5 shadow-sm">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div className="flex flex-wrap gap-1 rounded-full border border-slate-200 bg-white p-1 shadow-sm">
            {FILTERS.map((f) => (
              <button
                key={f.key}
                type="button"
                onClick={() => setFilter(f.key)}
                className={`rounded-full px-4 py-1.5 text-sm font-medium transition ${
                  filter === f.key ? "bg-indigo-600 text-white shadow" : "text-slate-600 hover:bg-slate-50"
                }`}
              >
                {f.label}
              </button>
            ))}
          </div>
          <SearchBox value={search} onChange={setSearch} placeholder="Search tasks..." className="w-full sm:w-64" />
        </div>

        {tasks.length === 0 ? (
          <EmptyNote>No tasks are assigned to {user.name} yet.</EmptyNote>
        ) : shown.length === 0 ? (
          <EmptyNote>No task matches this filter.</EmptyNote>
        ) : (
          <div className="overflow-x-auto rounded-xl border border-slate-100">
            <table className="w-full min-w-[760px] text-sm">
              <thead className="bg-indigo-50/60">
                <tr>
                  <th className={headCls}>Task</th>
                  <th className={headCls}>Project</th>
                  <th className={headCls}>Department</th>
                  <th className={headCls}>Start</th>
                  <th className={headCls}>Due</th>
                  <th className={headCls}>Status</th>
                  {showActions && <th className={`${headCls} text-right`}>Actions</th>}
                </tr>
              </thead>
              <tbody>
                {shown.map((task) => (
                  <TaskRow
                    key={task.id}
                    task={task}
                    today={today}
                    linkProjects={hasPermission("read-projects")}
                    showActions={showActions}
                    onDelete={setToDelete}
                  />
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>

      <DeleteTaskDialog task={toDelete} onClose={() => setToDelete(null)} onDeleted={handleDeleted} />

      <WorkUpdatesSection
        data={workUpdates.data}
        error={workUpdates.error}
        days={updateDays}
        onDaysChange={setUpdateDays}
        userName={user.name}
      />

      <OnlineTimeSection
        data={online.data}
        error={online.error}
        days={onlineDays}
        onDaysChange={setOnlineDays}
        userName={user.name}
      />
    </div>
  );
}
