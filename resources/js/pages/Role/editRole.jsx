import { useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { toast } from 'sonner';

import EditForm from '@/components/role/editForm';
import { useAppContext } from '@/context/AppContext';

import { fetchPermissionsByCategory, fetchRole, roleFormErrors, updateRole } from './api';
import { useRoleFormOptions, useRoleFormState } from './useRoleForm';

const initialForm = {
    name: '',
    permissions: [],
    organization_id: '',
    department_id: '',
    user_ids: [],
};

export default function EditRole() {
    const { id } = useParams();
    const navigate = useNavigate();
    const { setPageTitle } = useAppContext();

    const [isSubmitting, setIsSubmitting] = useState(false);
    const [isLoading, setIsLoading] = useState(true);
    const [loadError, setLoadError] = useState('');
    const [permissionsByCategory, setPermissionsByCategory] = useState([]);
    // Super Admin has every permission automatically; its permissions can't be changed
    const [allAccess, setAllAccess] = useState(false);

    const { form, setForm, errors, setErrors, handleChange, handlePermissionsChange, handleUserToggle, payload } =
        useRoleFormState(initialForm, permissionsByCategory);
    // Wait for the role, so the pickers load for its own company
    const { options, error: optionsError } = useRoleFormOptions(form.organization_id, !isLoading && !allAccess);

    useEffect(() => {
        setPageTitle('Edit Role');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function loadData() {
            setIsLoading(true);
            setLoadError('');

            try {
                const [role, permissionsPayload] = await Promise.all([fetchRole(id), fetchPermissionsByCategory()]);

                if (!ignore) {
                    setForm({
                        name: role?.name || '',
                        permissions: (role.permissions || []).map((p) => p.id),
                        organization_id: role?.organization_id ?? '',
                        department_id: role?.department_id ?? '',
                        user_ids: role?.user_ids ?? [],
                    });
                    setPermissionsByCategory(Array.isArray(permissionsPayload) ? permissionsPayload : []);
                    setAllAccess(role?.slug === 'super-admin');
                }
            } catch (error) {
                if (!ignore) {
                    setLoadError(error.status === 404 ? 'This role no longer exists.' : error.message || 'Failed to load role.');
                }
            } finally {
                if (!ignore) {
                    setIsLoading(false);
                }
            }
        }

        loadData();

        return () => {
            ignore = true;
        };
    }, [id, setForm]);

    const handleSubmit = async (event) => {
        event.preventDefault();

        setIsSubmitting(true);
        setErrors({});
        setLoadError('');

        try {
            await updateRole(id, payload(options, allAccess));

            toast.success('Role updated successfully.', {
                style: { color: '#16a34a' },
            });
            navigate('/roles');
        } catch (error) {
            const fieldErrors = roleFormErrors(error.payload?.errors || {});

            if (Object.keys(fieldErrors).length > 0) {
                setErrors(fieldErrors);
            } else {
                const message = error.message || 'Failed to update role.';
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
        return <p className="text-sm text-muted-foreground">Loading role...</p>;
    }

    return (
        <div className="space-y-5">
            {loadError && <p className="text-sm text-destructive">{loadError}</p>}

            <EditForm
                form={form}
                onChange={handleChange}
                onPermissionsChange={handlePermissionsChange}
                onUserToggle={handleUserToggle}
                onSubmit={handleSubmit}
                onCancel={() => navigate('/roles')}
                permissionsByCategory={permissionsByCategory}
                options={options}
                optionsError={optionsError}
                allAccess={allAccess}
                isSubmitting={isSubmitting}
                errors={errors}
            />
        </div>
    );
}
