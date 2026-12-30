import { useEffect, useMemo, useState } from "react";
import { Link, useParams } from "react-router-dom";
import { Building2, ChevronRight, Crown, FolderKanban, Users } from "lucide-react";
import {
  ALL_TASKS_PATH, AllTasksHeader, CountTiles, EmptyNote, PageError, PageLoading, SearchBox, TaskProgress, userPath,
} from "@/components/task/allTasks/shared";
import { STATUS_STYLES, fmtRange, initials, statusLabel } from "@/components/task/projects/constants";
import { avatarClass } from "@/components/task/projectPlanning/planningData";
import { useAppContext } from "@/context/AppContext";
import { fetchAllTaskCompany } from "@/pages/Task/Project/api";

function Section({ icon: Icon, title, count, action, children }) {
  return (
    <section className="space-y-4 rounded-2xl border border-slate-100 bg-white p-5 shadow-sm">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 className="flex items-center gap-2 text-sm font-semibold text-slate-700">
          <Icon size={16} className="text-indigo-600" />
          {title} ({count})
        </h2>
        {action}
      </div>
      {children}
    </section>
  );
}

/** A project of the company; opens its Planning page, where its tasks live */
function ProjectRow({ project }) {
  return (
    <Link
      to={`/projects/${project.id}/planning`}
      title={`Open ${project.name} planning`}
      className="group flex flex-col gap-3 rounded-xl border border-slate-100 p-4 transition hover:border-indigo-200 hover:bg-indigo-50/30"
    >
      <div className="flex items-start justify-between gap-3">
        <div className="min-w-0">
          <p className="truncate font-semibold text-slate-800">{project.name}</p>
          <p className="text-xs text-slate-500">{fmtRange(project.start_date, project.end_date)}</p>
        </div>
        <span className={`shrink-0 rounded-full px-2.5 py-1 text-xs font-medium ${STATUS_STYLES[project.status] ?? "bg-slate-100 text-slate-600"}`}>
          {statusLabel(project.status)}
        </span>
      </div>
      <TaskProgress counts={project.tasks} />
    </Link>
  );
}

/** A person of the company; opens all their tasks */
function MemberRow({ member }) {
  return (
    <Link
      to={userPath(member.id)}
      className="group flex items-center gap-3 rounded-xl border border-slate-100 p-4 transition hover:border-indigo-200 hover:bg-indigo-50/30"
    >
      <span className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-xs font-semibold ${avatarClass(member.name)}`}>
        {initials(member.name)}
      </span>
      <div className="min-w-0 flex-1">
        <p className="flex items-center gap-2 truncate font-semibold text-slate-800">
          <span className="truncate">{member.name}</span>
          {member.is_owner && (
            <span className="flex shrink-0 items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-medium text-amber-700">
              <Crown size={10} /> Owner
            </span>
          )}
        </p>
        <p className="truncate text-xs text-slate-500">
          {[member.email, member.department?.name, member.roles?.join(", ")].filter(Boolean).join(" · ")}
        </p>
        <TaskProgress counts={member.tasks} className="mt-2" />
      </div>
      <ChevronRight size={18} className="shrink-0 text-slate-300 transition group-hover:translate-x-0.5 group-hover:text-indigo-500" />
    </Link>
  );
}

/** All Tasks, step 2 (super admin only): a company's projects and people. A person opens all their tasks. */
export default function AllTaskCompany() {
  const { companyId } = useParams();
  const { setPageTitle } = useAppContext();
  const [data, setData] = useState(null);
  const [error, setError] = useState("");
  const [search, setSearch] = useState("");

  useEffect(() => {
    setPageTitle("All Tasks");
  }, [setPageTitle]);

  useEffect(() => {
    let alive = true;
    setData(null);
    setError("");
    fetchAllTaskCompany(companyId)
      .then((d) => alive && setData(d))
      .catch((e) => alive && setError(e.status === 404 ? "This company no longer exists." : e.message || "Failed to load the company."));
    return () => { alive = false; };
  }, [companyId]);

  const members = useMemo(() => {
    const q = search.trim().toLowerCase();
    const list = data?.members ?? [];
    return q ? list.filter((m) => `${m.name} ${m.email ?? ""}`.toLowerCase().includes(q)) : list;
  }, [data, search]);

  if (error) return <PageError message={error} backTo={ALL_TASKS_PATH} backLabel="Back to All Tasks" />;
  if (!data) return <PageLoading message="Loading Company..." />;

  const { company, projects } = data;
  const subtitle = company.id === "none"
    ? "Staff of no company, and projects made for no company."
    : [company.owner && `Owner: ${company.owner.name}`, company.size && `${company.size} people`].filter(Boolean).join(" · ");

  return (
    <div className="space-y-6 p-6">
      <AllTasksHeader
        icon={Building2}
        title={company.name}
        subtitle={subtitle}
        crumbs={[{ label: "All Tasks", to: ALL_TASKS_PATH }, { label: company.name }]}
      />

      <CountTiles counts={data.tasks} />

      <div className="grid grid-cols-1 gap-4 xl:grid-cols-2">
        <Section icon={FolderKanban} title="Projects" count={projects.length}>
          {projects.length === 0 ? (
            <EmptyNote>No projects for this company yet.</EmptyNote>
          ) : (
            <div className="space-y-3">
              {projects.map((project) => (
                <ProjectRow key={project.id} project={project} />
              ))}
            </div>
          )}
        </Section>

        <Section
          icon={Users}
          title="People"
          count={data.members.length}
          action={data.members.length > 5 && (
            <SearchBox value={search} onChange={setSearch} placeholder="Search people..." className="w-full sm:w-56" />
          )}
        >
          {members.length === 0 ? (
            <EmptyNote>{search.trim() ? "No one matches your search." : "No people in this company yet."}</EmptyNote>
          ) : (
            <div className="space-y-3">
              {members.map((member) => (
                <MemberRow key={member.id} member={member} />
              ))}
            </div>
          )}
        </Section>
      </div>
    </div>
  );
}
