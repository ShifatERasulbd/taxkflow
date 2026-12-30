import { useEffect } from 'react';
import { useNavigate } from 'react-router-dom';

import { ProjectForm } from '@/components/task/projects';
import { useAppContext } from '@/context/AppContext';

export default function AddProject() {
    const navigate = useNavigate();
    const { setPageTitle } = useAppContext();

    useEffect(() => {
        setPageTitle('Add Project');
    }, [setPageTitle]);

    return <ProjectForm onDone={() => navigate('/task/projects/all')} />;
}
