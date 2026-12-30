import { useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { toast } from 'sonner';

import EditForm from '@/components/organization/editForm';
import { Button } from '@/components/ui/button';
import { useAppContext } from '@/context/AppContext';
import { fetchOrganization, updateOrganization } from './api';

const initialForm = { name: '', size: '' };

export default function EditOrganization() {
    const { id } = useParams();
    const navigate = useNavigate();
    const { setPageTitle } = useAppContext();

    const [original, setOriginal] = useState(initialForm);
    const [form, setForm] = useState(initialForm);
    const [errors, setErrors] = useState({});
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [isLoading, setIsLoading] = useState(true);
    const [loadError, setLoadError] = useState('');
    const [submitError, setSubmitError] = useState('');

    useEffect(() => {
        setPageTitle('Edit Organization');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function loadData() {
            setIsLoading(true);
            setLoadError('');

            try {
                const org = await fetchOrganization(id);
                if (!ignore) {
                    const loaded = { name: org?.name || '', size: org?.size || '' };
                    setForm(loaded);
                    setOriginal(loaded);
                }
            } catch (error) {
                if (!ignore) setLoadError(error.message || 'Failed to load organization.');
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

        const nextErrors = {};
        if (!form.name.trim()) nextErrors.name = ['The organization name field is required.'];
        if (!form.size.trim()) nextErrors.size = ['The size field is required.'];
        if (Object.keys(nextErrors).length > 0) {
            setErrors(nextErrors);
            return;
        }

        setIsSubmitting(true);
        setErrors({});
        setSubmitError('');

        try {
            await updateOrganization(id, { name: form.name.trim(), size: form.size.trim() });
            toast.success('Organization updated successfully.', { style: { color: '#16a34a' } });
            navigate('/organizations');
        } catch (error) {
            setErrors(error.payload?.errors || {});
            if (!error.payload?.errors) {
                const message = error.message || 'Failed to update organization.';
                setSubmitError(message);
                toast.error(message, { style: { color: '#dc2626' } });
            }
        } finally {
            setIsSubmitting(false);
        }
    };

    if (isLoading) {
        return <p className="text-sm text-muted-foreground">Loading organization...</p>;
    }

    if (loadError) {
        return (
            <div className="space-y-4">
                <p className="text-sm text-destructive">{loadError}</p>
                <Button type="button" variant="outline" onClick={() => navigate('/organizations')}>
                    Back to Organizations
                </Button>
            </div>
        );
    }

    const isDirty = form.name.trim() !== original.name || form.size.trim() !== original.size;

    return (
        <div className="space-y-4">
            {submitError && <p className="text-sm text-destructive">{submitError}</p>}

            <EditForm
                form={form}
                onChange={handleChange}
                onSubmit={handleSubmit}
                onCancel={() => navigate('/organizations')}
                isSubmitting={isSubmitting}
                isDirty={isDirty}
                errors={errors}
            />
        </div>
    );
}