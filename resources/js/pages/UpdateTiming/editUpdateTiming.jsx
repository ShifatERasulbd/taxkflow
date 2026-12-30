import { useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { toast } from 'sonner';

import UpdateTimingForm, { updateTimingBody, useOrganizationOptions } from '@/components/updateTiming/form';
import { Button } from '@/components/ui/button';
import { useAppContext } from '@/context/AppContext';
import { fetchUpdateTiming, updateUpdateTiming } from './api';

const EMPTY = { updateInterval: '', organization_id: '' };

export default function EditUpdateTiming() {
    const { id } = useParams();
    const navigate = useNavigate();
    const { setPageTitle, isSuperAdmin, user } = useAppContext();
    const organizations = useOrganizationOptions(isSuperAdmin);

    const [original, setOriginal] = useState(EMPTY);
    const [form, setForm] = useState(EMPTY);
    const [errors, setErrors] = useState({});
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [isLoading, setIsLoading] = useState(true);
    const [loadError, setLoadError] = useState('');
    const [submitError, setSubmitError] = useState('');

    useEffect(() => {
        setPageTitle('Edit Update Timing');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function loadData() {
            setIsLoading(true);
            setLoadError('');

            try {
                const row = await fetchUpdateTiming(id);
                if (!ignore) {
                    const values = {
                        updateInterval: row?.updateInterval || '',
                        organization_id: row?.organization_id ? String(row.organization_id) : '',
                    };
                    setForm(values);
                    setOriginal(values);
                }
            } catch (error) {
                if (!ignore) setLoadError(error.message || 'Failed to load update timing.');
            } finally {
                if (!ignore) setIsLoading(false);
            }
        }

        loadData();

        return () => {
            ignore = true;
        };
    }, [id]);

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
            return;
        }

        setIsSubmitting(true);
        setErrors({});
        setSubmitError('');

        try {
            await updateUpdateTiming(id, updateTimingBody(form, isSuperAdmin));
            toast.success('Update timing updated successfully.', { style: { color: '#16a34a' } });
            navigate('/update-timings');
        } catch (error) {
            setErrors(error.payload?.errors || {});
            if (!error.payload?.errors) {
                const message = error.message || 'Failed to update update timing.';
                setSubmitError(message);
                toast.error(message, { style: { color: '#dc2626' } });
            }
        } finally {
            setIsSubmitting(false);
        }
    };

    if (isLoading) {
        return <p className="text-sm text-muted-foreground">Loading update timing...</p>;
    }

    if (loadError) {
        return (
            <div className="space-y-4">
                <p className="text-sm text-destructive">{loadError}</p>
                <Button type="button" variant="outline" onClick={() => navigate('/update-timings')}>
                    Back to Update Timing
                </Button>
            </div>
        );
    }

    return (
        <div className="space-y-4">
            {submitError && <p className="text-sm text-destructive">{submitError}</p>}

            <UpdateTimingForm
                form={form}
                onChange={handleChange}
                organizations={organizations}
                onOrganizationChange={(value) => setForm((previous) => ({ ...previous, organization_id: value }))}
                companyName={user?.organization?.name}
                onSubmit={handleSubmit}
                onCancel={() => navigate('/update-timings')}
                isSubmitting={isSubmitting}
                isEdit
                isDirty={form.updateInterval.trim() !== original.updateInterval || form.organization_id !== original.organization_id}
                errors={errors}
            />
        </div>
    );
}
