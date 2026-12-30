import { useEffect } from 'react';
import { useLocation, useNavigate, useParams } from 'react-router-dom';

import TaskForm from '@/components/task/projectPlanning/TaskForm';
import { useAppContext } from '@/context/AppContext';

/**
 * Task module → Edit Task: the task's creator, its company's admins and a super admin may change or delete it; the server answers
 * 403 to anyone else and the form shows that. Router state may carry `returnTo` (where Save / Cancel
 * go back to); My Tasks otherwise.
 */
export default function EditTask() {
    const { id } = useParams();
    const navigate = useNavigate();
    const { state } = useLocation();
    const { setPageTitle } = useAppContext();

    useEffect(() => {
        setPageTitle('Edit Task');
    }, [setPageTitle]);

    return <TaskForm taskId={Number(id)} onDone={() => navigate(state?.returnTo ?? '/task/my-tasks')} />;
}
