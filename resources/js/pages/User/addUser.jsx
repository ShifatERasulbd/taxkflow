import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { toast } from 'sonner';

import AddForm, { roleGrantedPermissions, rolesForCompany } from '@/components/user/addForm';
import { useAppContext } from '@/context/AppContext';
import { fetchPermissionsByCategory } from '@/pages/Role/api';
import { createUser, fetchOrganizationOptions, fetchRoleOptions, userFormErrors } from './api';

const initialForm = {
    role_ids: [],
    permission_ids: [],
    organization_id: '',
    name: '',
    email: '',
    password: '',
    c_password: '',
};

function validateForm(form) {
    const errors = {};

    if (!form.name.trim()) {
        errors.name = ['The user name field is required.'];
    }

    if (!form.email.trim()) {
        errors.email = ['The email field is required.'];
    }

    if (!form.password) {
        errors.password = ['The password field is required.'];
    }

    if (!form.c_password) {
        errors.c_password = ['The confirm password field is required.'];
    } else if (form.password !== form.c_password) {
        errors.c_password = ['The confirm password must match password.'];
    }

    return errors;
}

export default function AddUser() {
    const navigate = useNavigate();
    const { setPageTitle } = useAppContext();

    const [form, setForm] = useState(initialForm);
    const [errors, setErrors] = useState({});
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [requestError, setRequestError] = useState('');
    const [roles, setRoles] = useState([]);
    const [pages, setPages] = useState([]);
    const [organizations, setOrganizations] = useState([]);

    useEffect(() => {
        setPageTitle('Add User');
    }, [setPageTitle]);

    useEffect(() => {
        fetchRoleOptions()
            .then(setRoles)
            .catch(() => setRoles([]));
        fetchPermissionsByCategory()
            .then(setPages)
            .catch(() => setPages([]));
        fetchOrganizationOptions()
            .then(setOrganizations)
            .catch(() => setOrganizations([]));
    }, []);

    const handlePermissionsChange = (permission_ids) => {
        setForm((previous) => ({ ...previous, permission_ids }));
    };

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

    const handleRoleToggle = (id) => {
        setForm((previous) => {
            const role_ids = previous.role_ids.includes(id)
                ? previous.role_ids.filter((r) => r !== id)
                : [...previous.role_ids, id];
            return { ...previous, role_ids };
        });
    };

    const handleSubmit = async (event) => {
        event.preventDefault();

        const validationErrors = validateForm(form);
        if (Object.keys(validationErrors).length > 0) {
            setErrors(validationErrors);
            setRequestError('');
            return;
        }

        setIsSubmitting(true);
        setErrors({});
        setRequestError('');

        try {
            // Only the extra pages: the ones the roles already give are left to the roles
            const fromRoles = roleGrantedPermissions(roles, form.role_ids);
            const created = await createUser({
                role_ids: form.role_ids,
                permission_ids: fromRoles.allAccess ? [] : form.permission_ids.filter((id) => !fromRoles.ids.includes(id)),
                organization_id: form.organization_id === '' ? null : Number(form.organization_id),
                name: form.name.trim(),
                email: form.email.trim(),
                password: form.password,
                c_password: form.c_password,
            });

            if (created?.login_details_emailed) {
                toast.success(`User created. Their login details were emailed to ${created.email}.`, {
                    style: { color: '#16a34a' },
                });
            } else {
                toast.warning("User created, but the email with their login details couldn't be sent. Please share them yourself.", {
                    duration: 10000,
                });
            }
            navigate('/users');
        } catch (error) {
            setErrors(userFormErrors(error.payload?.errors || {}));
            if (!error.payload?.errors) {
                const message = error.message || 'Failed to create user.';
                setRequestError(message);
                toast.error(message, { style: { color: '#dc2626' } });
            }
        } finally {
            setIsSubmitting(false);
        }
    };

    return (
        <div className="space-y-5">
            {requestError && <p className="text-sm text-destructive">{requestError}</p>}
            <div className="grid grid-cols-1 gap-4 lg:grid-cols-1">
                <AddForm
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
                    errors={errors}
                />
            </div>
        </div>
    );
}