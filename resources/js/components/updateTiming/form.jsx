import { useEffect, useState } from 'react';
import { ArrowRight, Building2, Check, Clock, Pencil, Timer } from 'lucide-react';

import { PillSelect } from '@/components/task/FormFields';
import { fetchOrganizationOptions } from '@/pages/User/api';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { UserFormShell as FormShell, FieldLabel, IconInputWrap, pillInput, cancelBtn, primaryBtn } from '@/components/user/userFormShell';

/** "2 minutes", "30 min", "1 hour" (UpdateTiming::INTERVAL_PATTERN) */
const INTERVAL_RE = /^\s*(\d+(?:\.\d+)?)\s*(m|min|mins|minute|minutes|h|hr|hrs|hour|hours)\s*$/i;
const UNITS = { minutes: { label: 'minutes', max: 1440 }, hours: { label: 'hours', max: 24 } };

function splitInterval(value) {
    const match = INTERVAL_RE.exec(value || '');
    return match ? { amount: match[1], unit: match[2].toLowerCase().startsWith('h') ? 'hours' : 'minutes' } : { amount: '', unit: null };
}

/** A number and minutes / hours, kept as one string ("2 minutes") in updateInterval */
function IntervalField({ value, onChange }) {
    const parsed = splitInterval(value);
    const [unit, setUnit] = useState(parsed.unit ?? 'minutes');

    // A loaded timing (Edit) brings its own unit
    useEffect(() => {
        if (parsed.unit) setUnit(parsed.unit);
    }, [parsed.unit]);

    const emit = (amount, nextUnit) => {
        const word = Number(amount) === 1 ? nextUnit.slice(0, -1) : nextUnit;
        onChange({ target: { name: 'updateInterval', value: amount ? `${amount} ${word}` : '' } });
    };

    return (
        <div className="flex gap-2">
            <div className="flex-1">
                <IconInputWrap icon={Timer}>
                    <Input
                        id="update-interval"
                        type="number"
                        inputMode="numeric"
                        min={1}
                        max={UNITS[unit].max}
                        step={1}
                        value={parsed.amount}
                        onChange={(e) => emit(e.target.value, unit)}
                        placeholder="e.g. 30"
                        className={pillInput}
                    />
                </IconInputWrap>
            </div>
            <select
                aria-label="Unit"
                value={unit}
                onChange={(e) => {
                    setUnit(e.target.value);
                    emit(parsed.amount, e.target.value);
                }}
                className="h-9 rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus-visible:ring-2 focus-visible:ring-ring"
            >
                {Object.entries(UNITS).map(([key, u]) => (
                    <option key={key} value={key}>
                        {u.label}
                    </option>
                ))}
            </select>
        </div>
    );
}

/** A super admin's Organization picker options ([{ id, name }]); null when not `enabled` or not loaded yet */
export function useOrganizationOptions(enabled) {
    const [organizations, setOrganizations] = useState(null);

    useEffect(() => {
        if (!enabled) return undefined;
        let ignore = false;
        fetchOrganizationOptions()
            .then((list) => !ignore && setOrganizations(list))
            .catch(() => !ignore && setOrganizations([]));
        return () => {
            ignore = true;
        };
    }, [enabled]);

    return enabled ? organizations : null;
}

/** The request body: a super admin also sends the company (null = the default) */
export const updateTimingBody = (form, isSuperAdmin) => ({
    updateInterval: form.updateInterval.trim(),
    ...(isSuperAdmin ? { organization_id: form.organization_id ? Number(form.organization_id) : null } : {}),
});

/**
 * Add and Edit Update Timing share this form; `isEdit` switches the copy, the illustration and the unsaved-changes footer.
 * organizations: [{ id, name }] for a super admin's Organization picker (form.organization_id, '' = the default for
 * every company without its own); null for a company's people, whose timings are always their own company's
 * (companyName).
 */
export default function UpdateTimingForm({
    form = {},
    onChange,
    onOrganizationChange,
    organizations = null,
    companyName,
    onSubmit,
    onCancel,
    isSubmitting = false,
    isEdit = false,
    isDirty = true,
    errors = {},
}) {
    const illustration = isEdit ? (
        <div className="relative mb-6 h-24 w-24">
            <Clock className="h-24 w-24 text-indigo-600" />
            <span className="absolute -bottom-1 -right-1 flex h-9 w-9 items-center justify-center rounded-full bg-amber-500 text-white shadow">
                <Pencil className="h-4 w-4" />
            </span>
        </div>
    ) : (
        <Clock className="mb-6 h-24 w-24 text-blue-600" />
    );

    const actions = (
        <div className="flex gap-3">
            <Button type="button" variant="outline" className={cancelBtn} onClick={onCancel} disabled={isSubmitting}>
                Cancel
            </Button>
            <Button type="submit" className={primaryBtn} disabled={isSubmitting || (isEdit && !isDirty)}>
                {isSubmitting ? 'Saving...' : isEdit ? 'Save Changes' : 'Create Update Timing'}
                {!isSubmitting && (isEdit ? <Check className="ml-1 h-4 w-4" /> : <ArrowRight className="ml-1 h-4 w-4" />)}
            </Button>
        </div>
    );

    return (
        <FormShell
            title={isEdit ? 'Edit Update Timing' : 'Update Timing Details'}
            description={isEdit ? 'Change the update interval. Changes apply as soon as you save.' : 'Enter how often updates should happen.'}
            illustration={illustration}
        >
            <form onSubmit={onSubmit} className="space-y-8">
                {organizations ? (
                    <div className="space-y-1.5">
                        <PillSelect
                            id="update-timing-organization"
                            label="Organization"
                            icon={Building2}
                            value={form.organization_id ?? ''}
                            onChange={onOrganizationChange}
                            options={organizations.map((o) => ({ value: String(o.id), label: o.name }))}
                            clearLabel="All organizations (default)"
                            error={errors.organization_id}
                        />
                        <p className="text-xs text-muted-foreground">
                            Each organization can have its own timing. The default applies to organizations without their own.
                        </p>
                    </div>
                ) : (
                    companyName && (
                        <p className="flex items-center gap-2 text-sm text-muted-foreground">
                            <Building2 className="h-4 w-4" /> For {companyName} only.
                        </p>
                    )
                )}

                <div className="space-y-2">
                    <FieldLabel htmlFor="update-interval">Update Interval</FieldLabel>
                    <IntervalField value={form.updateInterval || ''} onChange={onChange} />
                    <p className="text-xs text-muted-foreground">
                        While online, everyone in the company is asked for a work update this often, and each one is saved.
                    </p>
                    {errors.updateInterval && <p className="text-xs text-destructive">{errors.updateInterval[0]}</p>}
                </div>

                {isEdit ? (
                    <div className="flex items-center justify-between gap-3 border-t pt-6">
                        <p className="text-xs text-muted-foreground">{isDirty ? 'You have unsaved changes.' : 'No changes yet.'}</p>
                        {actions}
                    </div>
                ) : (
                    <div className="flex justify-end pt-2">{actions}</div>
                )}
            </form>
        </FormShell>
    );
}
