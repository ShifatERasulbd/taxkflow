import { useEffect } from 'react';
import { useNavigate, useParams, useSearchParams } from 'react-router-dom';

import TaskForm from '@/components/task/projectPlanning/TaskForm';
import { useAppContext } from '@/context/AppContext';

export default function AddProjectTask() {
    const { id } = useParams();
    const [params] = useSearchParams();
    const navigate = useNavigate();
    const { setPageTitle } = useAppContext();

    useEffect(() => {
        setPageTitle('Add Task');
    }, [setPageTitle]);

    // ?department=3 comes from the "+" on a department row of the Gantt
    return (
        <TaskForm
            key={id}
            projectId={Number(id)}
            defaultDepartmentId={Number(params.get('department')) || null}
            onDone={() => navigate(`/projects/${id}/planning`)}
        />
    );
}
