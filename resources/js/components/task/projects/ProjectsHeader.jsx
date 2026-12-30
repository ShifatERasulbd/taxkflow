// components/task/projects/ProjectsHeader.jsx
import { Link } from "react-router-dom";
import { FolderOpen, Plus } from "lucide-react";

export default function ProjectsHeader({ canCreate = false }) {
  return (
    <div className="flex flex-wrap items-start justify-between gap-4">
      <div className="flex items-center gap-4">
        <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-indigo-600 text-white shadow">
          <FolderOpen size={24} />
        </div>
        <div>
          <h1 className="text-2xl font-bold text-slate-900">Projects</h1>
          <p className="text-sm text-slate-500">Track and manage your projects efficiently.</p>
        </div>
      </div>

      {canCreate && (
        <Link
          to="/task/projects/add"
          className="flex items-center gap-2 rounded-xl bg-indigo-600 px-5 py-3 text-sm font-semibold text-white shadow-md shadow-indigo-200 hover:bg-indigo-700"
        >
          <Plus size={16} /> New Project
        </Link>
      )}
    </div>
  );
}
