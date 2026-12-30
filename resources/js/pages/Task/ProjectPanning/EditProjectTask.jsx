import { useEffect } from 'react';
import { useNavigate, useParams } from 'react-router-dom';

import TaskForm from '@/components/task/projectPlanning/TaskForm';
import { useAppContext } from '@/context/AppContext';

export default function EditProjectTask() {
    const { id, taskId } = useParams();
    const navigate = useNavigate();
    const { setPageTitle } = useAppContext();

    useEffect(() => {
        setPageTitle('Edit Task');
    }, [setPageTitle]);

    // key: switching straight from one task's Edit page to another's starts a fresh form
    return (
        <TaskForm
            key={`${id}-${taskId}`}
            projectId={Number(id)}
            taskId={Number(taskId)}
            onDone={() => navigate(`/projects/${id}/planning`)}
        />
    );
}
