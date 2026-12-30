import { useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { toast } from 'sonner';

import EditForm from '@/components/user/editForm';
import { roleGrantedPermissions, rolesForCompany } from '@/components/user/addForm';
import { useAppContext } from '@/context/AppContext';
import { fetchPermissionsByCategory } from '@/pages/Role/api';
import { fetchOrganizationOptions, fetchRoleOptions, fetchUser, updateUser, userFormErrors } from './api';

const initialForm = {
    role_ids: [],
    permission_ids: [],
    organization_id: '',
    name: '',
    email: '',
    password: '',
    c_password: '',
};

export default function EditUser() {
    const { id } = useParams();
    const navigate = useNavigate();
    const { setPageTitle, user: authUser, can } = useAppContext();

    const [form, setForm] = useState(initialForm);
    const [errors, setErrors] = useState({});
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [isLoading, setIsLoading] = useState(true);
    const [loadError, setLoadError] = useState('');
    const [roles, setRoles] = useState([]);
    const [pages, setPages] = useState([]);
    const [organizations, setOrganizations] = useState([]);

    const isSelfEdit = Number(id) === Number(authUser?.id);
    // Whoever may edit users may give them roles, a company and extra pages (never their own; the API checks the same)
    const canManageRoles = can('update', 'users');

    useEffect(() => {
        setPageTitle('Edit User');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function loadData() {
            setIsLoading(true);
            setLoadError('');

            try {
                const user = await fetchUser(id);

                let rolesPayload = [];
                let pagesPayload = [];
                let orgsPayload = [];
                if (canManageRoles) {
                    try {
                        [rolesPayload, pagesPayload, orgsPayload] = await Promise.all([
                            fetchRoleOptions(),
                            fetchPermissionsByCategory(),
                            fetchOrganizationOptions(),
                        ]);
                    } catch (error) {
                        if (error?.status !== 403) {
                            throw error;
                        }
                    }
                }

                if (!ignore) {
                    setForm({
                        role_ids: Array.isArray(user?.roles) ? user.roles.map((r) => r.id) : [],
                        permission_ids: Array.isArray(user?.direct_permissions) ? user.direct_permissions.map((p) => p.id) : [],
                        organization_id: user?.organization_id ?? '',
                        name: user?.name || '',
                        email: user?.email || '',
                        password: '',
                        c_password: '',
                    });
                    setRoles(Array.isArray(rolesPayload) ? rolesPayload : []);
                    setPages(Array.isArray(pagesPayload) ? pagesPayload : []);
                    setOrganizations(Array.isArray(orgsPayload) ? orgsPayload : []);
                }
            } catch (error) {
                if (!ignore) {
                    setLoadError(error.message || 'Failed to load user.');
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
    }, [id, canManageRoles]);

    const handleChange = (event) => {
        const { name, value } = event.target;
        setForm((previous) => {
            const next = { ...previous, [name]: value };
            // Another company: untick the roles of the old one (a company's roles are only for its people)
            if (name === 'organization_id') {
                const allowed = rolesForCompany(roles, value).map((role) => role.id);
                next.role_ids = previous.role_ids.filter((id) => allowed.includes(id));
            }
            return next;
        });
        setErrors((previous) => {
            if (!previous[name]) return previous;
            const next = { ...previous };
            delete next[name];
            return next;
        });
    };

    const handleRoleToggle = (roleId) => {
        setForm((previous) => {
            const role_ids = previous.role_ids.includes(roleId)
                ? previous.role_ids.filter((r) => r !== roleId)
                : [...previous.role_ids, roleId];
            return { ...previous, role_ids };
        });
    };

    const handlePermissionsChange = (permission_ids) => {
        setForm((previous) => ({ ...previous, permission_ids }));
    };

    const handleSubmit = async (event) => {
        event.preventDefault();

        if (form.password && form.password !== form.c_password) {
            setErrors({ c_password: ['The confirm password must match password.'] });
            return;
        }

        setIsSubmitting(true);
        setErrors({});
        setLoadError('');

        try {
            const payload = {
                name: form.name.trim(),
                email: form.email.trim(),
                password: form.password,
                c_password: form.c_password,
            };

            if (canManageRoles && !isSelfEdit) {
                payload.role_ids = form.role_ids;
                payload.organization_id = form.organization_id === '' ? null : Number(form.organization_id);
                // Only the extra pages: the ones the roles already give are left to the roles
                const fromRoles = roleGrantedPermissions(roles, form.role_ids);
                payload.permission_ids = fromRoles.allAccess
                    ? []
                    : form.permission_ids.filter((permissionId) => !fromRoles.ids.includes(permissionId));
            }

            const updated = await updateUser(id, payload);

            if (updated?.password_emailed === false) {
                toast.warning("User updated, but the email with their new password couldn't be sent. Please share it yourself.", { duration: 10000 });
            } else {
                toast.success(updated?.password_emailed ? `User updated. Their new password was emailed to ${updated.email}.` : 'User updated successfully.', {
                    style: { color: '#16a34a' },
                });
            }
            navigate('/users');
        } catch (error) {
            setErrors(userFormErrors(error.payload?.errors || {}));
            if (!error.payload?.errors) {
                const message = error.message || 'Failed to update user.';
                setLoadError(message);
                toast.error(message, { style: { color: '#dc2626' } });
            }
        } finally {
            setIsSubmitting(false);
        }
    };

    if (isLoading) {
        return <p className="text-sm text-muted-foreground">Loading user...</p>;
    }

    return (
        <div className="space-y-4">
            {loadError && <p className="text-sm text-destructive">{loadError}</p>}

            <EditForm
                form={form}
                onChange={handleChange}
                onRoleToggle={handleRoleToggle}
                onPermissionsChange={handlePermissionsChange}
                onSubmit={handleSubmit}
                onCancel={() => navigate('/users')}
                isSubmitting={isSubmitting}
                roles={roles}
                pages={pages}
                organizations={organizations}
                showRoles={canManageRoles && !isSelfEdit}
                showOrganization={canManageRoles && !isSelfEdit}
                errors={errors}
                submitLabel="Update User"
                submittingLabel="Updating..."
            />
        </div>
    );
}