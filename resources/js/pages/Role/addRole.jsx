import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { toast } from 'sonner';

import AddForm from '@/components/role/addForm';
import { useAppContext } from '@/context/AppContext';

import { createRole, fetchPermissionsByCategory, roleFormErrors } from './api';
import { useRoleFormOptions, useRoleFormState } from './useRoleForm';

const initialForm = {
    name: '',
    permissions: [],
    organization_id: '',
    department_id: '',
    user_ids: [],
};

export default function AddRole() {
    const navigate = useNavigate();
    const { setPageTitle } = useAppContext();

    const [isSubmitting, setIsSubmitting] = useState(false);
    const [isLoading, setIsLoading] = useState(true);
    const [loadError, setLoadError] = useState('');
    const [permissionsByCategory, setPermissionsByCategory] = useState([]);

    const { form, errors, setErrors, handleChange, handlePermissionsChange, handleUserToggle, payload } =
        useRoleFormState(initialForm, permissionsByCategory);
    const { options, error: optionsError } = useRoleFormOptions(form.organization_id);

    useEffect(() => {
        setPageTitle('Add Role');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        fetchPermissionsByCategory()
            .then((data) => !ignore && setPermissionsByCategory(Array.isArray(data) ? data : []))
            .catch((error) => !ignore && setLoadError(error.message || 'Failed to load permissions.'))
            .finally(() => !ignore && setIsLoading(false));

        return () => {
            ignore = true;
        };
    }, []);

    const handleSubmit = async (event) => {
        event.preventDefault();

        setIsSubmitting(true);
        setErrors({});
        setLoadError('');

        try {
            await createRole(payload(options));

            toast.success('Role created successfully.', {
                style: { color: '#16a34a' },
            });
            navigate('/roles');
        } catch (error) {
            const fieldErrors = roleFormErrors(error.payload?.errors || {});

            if (Object.keys(fieldErrors).length > 0) {
                setErrors(fieldErrors);
            } else {
                const message = error.message || 'Failed to create role.';
                setLoadError(message);
                toast.error(message, {
                    style: { color: '#dc2626' },
                });
            }
        } finally {
            setIsSubmitting(false);
        }
    };

    if (isLoading) {
        return <p className="text-sm text-muted-foreground">Loading permissions...</p>;
    }

    return (
        <div className="space-y-5">
            {loadError && <p className="text-sm text-destructive">{loadError}</p>}

            <AddForm
                form={form}
                onChange={handleChange}
                onPermissionsChange={handlePermissionsChange}
                onUserToggle={handleUserToggle}
                onSubmit={handleSubmit}
                onCancel={() => navigate('/roles')}
                permissionsByCategory={permissionsByCategory}
                options={options}
                optionsError={optionsError}
                isSubmitting={isSubmitting}
                errors={errors}
            />
        </div>
    );
}
