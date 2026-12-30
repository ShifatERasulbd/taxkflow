import { ArrowRight, Building2, Users } from 'lucide-react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { UserFormShell as FormShell, FieldLabel, IconInputWrap, pillInput, cancelBtn, primaryBtn } from '@/components/user/userFormShell';

export default function OrganizationForm({
    form = {},
    onChange,
    onSubmit,
    onCancel,
    isSubmitting = false,
    errors = {},
    submitLabel = 'Create Organization',
    submittingLabel = 'Saving...',
}) {
    return (
        <FormShell
            title="Organization Details"
            description="Enter your organization's name and size."
            illustration={<Building2 className="mb-6 h-24 w-24 text-blue-600" />}
        >
            <form onSubmit={onSubmit} className="space-y-8">
                <div className="grid grid-cols-1 gap-5 md:grid-cols-2">
                    <div className="space-y-2">
                        <FieldLabel htmlFor="org-name">Organization Name</FieldLabel>
                        <IconInputWrap icon={Building2}>
                            <Input
                                id="org-name"
                                name="name"
                                value={form.name || ''}
                                onChange={onChange}
                                placeholder="e.g. Acme Ltd."
                                className={pillInput}
                            />
                        </IconInputWrap>
                        {errors.name && <p className="text-xs text-destructive">{errors.name[0]}</p>}
                    </div>

                    <div className="space-y-2">
                        <FieldLabel htmlFor="org-size">Size</FieldLabel>
                        <IconInputWrap icon={Users}>
                            <Input
                                id="org-size"
                                name="size"
                                value={form.size || ''}
                                onChange={onChange}
                                placeholder="e.g. 11-50"
                                className={pillInput}
                            />
                        </IconInputWrap>
                        {errors.size && <p className="text-xs text-destructive">{errors.size[0]}</p>}
                    </div>
                </div>

                <div className="flex justify-end gap-3 pt-2">
                    <Button type="button" variant="outline" className={cancelBtn} onClick={onCancel} disabled={isSubmitting}>
                        Cancel
                    </Button>
                    <Button type="submit" className={primaryBtn} disabled={isSubmitting}>
                        {isSubmitting ? submittingLabel : submitLabel}
                        {!isSubmitting && <ArrowRight className="ml-1 h-4 w-4" />}
                    </Button>
                </div>
            </form>
        </FormShell>
    );
}