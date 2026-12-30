import { useEffect } from 'react';
import { useLocation, useNavigate } from 'react-router-dom';

import TaskForm from '@/components/task/projectPlanning/TaskForm';
import { useAppContext } from '@/context/AppContext';

/**
 * Task module → Create Task: a task for a department and a user, optionally on a project, and
 * optionally repeating. Router state may carry `prefill` (form fields, e.g. { repeat: true } from the
 * Recurring Tasks page) and `returnTo` (where Save / Cancel go back to).
 */
export default function AddTask() {
    const navigate = useNavigate();
    const { state } = useLocation();
    const { setPageTitle } = useAppContext();

    useEffect(() => {
        setPageTitle('Create Task');
    }, [setPageTitle]);

    // A new recurring task lands on Recurring Tasks (where it is listed), any other on My Tasks
    const done = (saved) =>
        navigate(state?.returnTo ?? (saved?.recurring ? '/task/recurring-tasks' : '/task/my-tasks'));

    return <TaskForm prefill={state?.prefill ?? null} onDone={done} />;
}
