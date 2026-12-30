import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { toast } from 'sonner';

import UpdateTimingForm, { updateTimingBody, useOrganizationOptions } from '@/components/updateTiming/form';
import { useAppContext } from '@/context/AppContext';
import { createUpdateTiming } from './api';

export default function AddUpdateTiming() {
    const navigate = useNavigate();
    const { setPageTitle, isSuperAdmin, user } = useAppContext();
    const organizations = useOrganizationOptions(isSuperAdmin);

    const [form, setForm] = useState({ updateInterval: '', organization_id: '' });
    const [errors, setErrors] = useState({});
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [requestError, setRequestError] = useState('');

    useEffect(() => {
        setPageTitle('Add Update Timing');
    }, [setPageTitle]);

    const handleChange = (event) => {
        const { name, value } = event.target;
        setForm((previous) => ({ ...previous, [name]: value }));
        setErrors((previous) => {
            if (!previous[name]) return previous;
            const next = { ...previous };
            delete next[name];
            return next;
        });
    };

    const handleSubmit = async (event) => {
        event.preventDefault();

        if (!form.updateInterval.trim()) {
            setErrors({ updateInterval: ['The update interval field is required.'] });
            setRequestError('');
            return;
        }

        setIsSubmitting(true);
        setErrors({});
        setRequestError('');

        try {
            await createUpdateTiming(updateTimingBody(form, isSuperAdmin));
            toast.success('Update timing created successfully.', { style: { color: '#16a34a' } });
            navigate('/update-timings');
        } catch (error) {
            setErrors(error.payload?.errors || {});
            if (!error.payload?.errors) {
                const message = error.message || 'Failed to create update timing.';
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
            <UpdateTimingForm
                form={form}
                onChange={handleChange}
                organizations={organizations}
                onOrganizationChange={(value) => setForm((previous) => ({ ...previous, organization_id: value }))}
                companyName={user?.organization?.name}
                onSubmit={handleSubmit}
                onCancel={() => navigate('/update-timings')}
                isSubmitting={isSubmitting}
                errors={errors}
            />
        </div>
    );
}
