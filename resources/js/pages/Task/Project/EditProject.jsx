import { useEffect } from 'react';
import { useNavigate, useParams } from 'react-router-dom';

import { ProjectForm } from '@/components/task/projects';
import { useAppContext } from '@/context/AppContext';

export default function EditProject() {
    const { id } = useParams();
    const navigate = useNavigate();
    const { setPageTitle } = useAppContext();

    useEffect(() => {
        setPageTitle('Edit Project');
    }, [setPageTitle]);

    // key: switching straight from one project's Edit page to another's starts a fresh form
    return <ProjectForm key={id} projectId={Number(id)} onDone={() => navigate('/task/projects/all')} />;
}
