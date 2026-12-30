// resources/js/pages/Task/Project/ProjectsOverview.jsx
import { useEffect, useState } from "react";
import {
  ProjectsHeader,
  ProjectStatsGrid,
  ProjectOverviewCard,
  RecentProjectsCard,
  UpcomingMilestonesCard,
  StayOnTrackBanner,
} from "@/components/task/projects";
import Preloader from "@/components/Preloader";
import { useAppContext } from "@/context/AppContext";
import { fetchProjectsOverview } from "./api";

export default function ProjectsOverview() {
  const { setPageTitle, can } = useAppContext();
  const [data, setData] = useState(null);
  const [error, setError] = useState("");

  useEffect(() => {
    setPageTitle("Projects");
  }, [setPageTitle]);

  useEffect(() => {
    let ignore = false;
    fetchProjectsOverview()
      .then((d) => !ignore && setData(d))
      .catch((e) => !ignore && setError(e.message || "Failed to load Projects."));
    return () => {
      ignore = true;
    };
  }, []);

  if (error) return <p className="p-6 text-sm text-destructive">{error}</p>;

  if (!data) {
    return (
      <div className="relative min-h-[calc(100vh-220px)] overflow-hidden rounded-2xl bg-background">
        <Preloader message="Loading Projects..." fullScreen={false} />
      </div>
    );
  }

  return (
    <div className="space-y-6 p-6">
      <ProjectsHeader canCreate={can("create", "projects")} />
      <ProjectStatsGrid counts={data.counts} recent={data.new_last_30_days} />

      <div className="grid grid-cols-1 gap-4 xl:grid-cols-12">
        <ProjectOverviewCard className="xl:col-span-7" counts={data.counts} percent={data.percent} />
        <RecentProjectsCard className="xl:col-span-5" items={data.recent} canEdit={can("update", "projects")} />
      </div>

      <div className="grid grid-cols-1 gap-4 xl:grid-cols-12">
        <UpcomingMilestonesCard className="xl:col-span-7" items={data.milestones} />
        <StayOnTrackBanner className="xl:col-span-5" count={data.deadlines_week} />
      </div>
    </div>
  );
}
