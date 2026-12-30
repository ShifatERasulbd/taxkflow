import { useEffect, useMemo, useState } from "react";
import { Link } from "react-router-dom";
import { Building2, ChevronRight, ClipboardList, Crown, FolderKanban, UserRoundX, Users } from "lucide-react";
import {
  AllTasksHeader, CountTiles, EmptyNote, PageError, PageLoading, SearchBox, TaskProgress, companyPath, sumCounts,
} from "@/components/task/allTasks/shared";
import { initials } from "@/components/task/projects/constants";
import { useAppContext } from "@/context/AppContext";
import { fetchAllTaskCompanies } from "@/pages/Task/Project/api";

function Fact({ icon: Icon, value, label }) {
  return (
    <span className="flex items-center gap-1.5 text-xs text-slate-500">
      <Icon size={14} className="text-slate-400" />
      <span className="font-semibold text-slate-700">{value}</span> {label}
    </span>
  );
}

function CompanyCard({ company, muted = false }) {
  return (
    <Link
      to={companyPath(company.id)}
      className={`group flex flex-col gap-4 rounded-2xl border p-5 shadow-sm transition hover:-translate-y-0.5 hover:border-indigo-200 hover:shadow-md ${
        muted ? "border-dashed border-slate-300 bg-slate-50/60" : "border-slate-100 bg-white"
      }`}
    >
      <div className="flex items-start justify-between gap-3">
        <div className="flex min-w-0 items-center gap-3">
          <span
            className={`flex h-11 w-11 shrink-0 items-center justify-center rounded-xl text-sm font-bold ${
              muted ? "bg-slate-200 text-slate-500" : "bg-indigo-100 text-indigo-700"
            }`}
          >
            {muted ? <UserRoundX size={18} /> : initials(company.name)}
          </span>
          <div className="min-w-0">
            <p className="truncate font-semibold text-slate-900">{company.name}</p>
            <p className="flex items-center gap-1 truncate text-xs text-slate-500">
              {muted ? (
                "Staff and projects of no company"
              ) : (
                <>
                  <Crown size={12} className="shrink-0 text-amber-500" />
                  {company.owner?.name ?? "No owner"}
                  {company.size && <span className="text-slate-400"> · {company.size} people</span>}
                </>
              )}
            </p>
          </div>
        </div>
        <ChevronRight size={18} className="mt-1 shrink-0 text-slate-300 transition group-hover:translate-x-0.5 group-hover:text-indigo-500" />
      </div>

      <div className="flex flex-wrap gap-x-4 gap-y-1">
        <Fact icon={FolderKanban} value={company.projects_count} label={company.projects_count === 1 ? "project" : "projects"} />
        <Fact icon={Users} value={company.members_count} label={company.members_count === 1 ? "person" : "people"} />
        <Fact icon={ClipboardList} value={company.tasks.open} label="open" />
      </div>

      <TaskProgress counts={company.tasks} />
    </Link>
  );
}

/** All Tasks, step 1 (super admin only): every company. Pick one to see its projects and people. */
export default function AllTaskCompanies() {
  const { setPageTitle } = useAppContext();
  const [data, setData] = useState(null);
  const [error, setError] = useState("");
  const [search, setSearch] = useState("");

  useEffect(() => {
    setPageTitle("All Tasks");
  }, [setPageTitle]);

  useEffect(() => {
    let alive = true;
    fetchAllTaskCompanies()
      .then((d) => alive && setData(d))
      .catch((e) => alive && setError(e.message || "Failed to load the companies."));
    return () => { alive = false; };
  }, []);

  const shown = useMemo(() => {
    const q = search.trim().toLowerCase();
    const list = data?.companies ?? [];
    return q ? list.filter((c) => `${c.name} ${c.owner?.name ?? ""}`.toLowerCase().includes(q)) : list;
  }, [data, search]);

  if (error) return <PageError message={error} />;
  if (!data) return <PageLoading message="Loading Companies..." />;

  const none = data.without_company;
  const showNone = none && !search.trim() && (none.members_count > 0 || none.projects_count > 0 || none.tasks.total > 0);
  const totals = sumCounts([...data.companies.map((c) => c.tasks), none?.tasks]);

  return (
    <div className="space-y-6 p-6">
      <AllTasksHeader icon={ClipboardList} title="All Tasks" subtitle="Every company's tasks. Pick a company to see its projects and people.">
        <SearchBox value={search} onChange={setSearch} placeholder="Search companies..." className="w-full sm:w-72" />
      </AllTasksHeader>

      <CountTiles counts={totals} />

      <section className="space-y-3">
        <h2 className="flex items-center gap-2 text-sm font-semibold text-slate-700">
          <Building2 size={16} className="text-indigo-600" />
          Companies ({data.companies.length})
        </h2>

        {shown.length === 0 && !showNone ? (
          <EmptyNote>{search.trim() ? "No company matches your search." : "No companies yet."}</EmptyNote>
        ) : (
          <div className="grid grid-cols-1 gap-4 md:grid-cols-2 2xl:grid-cols-3">
            {shown.map((company) => (
              <CompanyCard key={company.id} company={company} />
            ))}
            {showNone && <CompanyCard company={none} muted />}
          </div>
        )}
      </section>
    </div>
  );
}
