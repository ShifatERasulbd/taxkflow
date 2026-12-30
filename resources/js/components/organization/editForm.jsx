import { Building2, Check, Pencil, Users } from 'lucide-react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { UserFormShell as FormShell, FieldLabel, IconInputWrap, pillInput, cancelBtn, primaryBtn } from '@/components/user/userFormShell';

export default function EditForm({
    form = {},
    onChange,
    onSubmit,
    onCancel,
    isSubmitting = false,
    isDirty = true,
    errors = {},
    submitLabel = 'Save Changes',
    submittingLabel = 'Saving...',
}) {
    return (
        <FormShell
            title="Edit Organization"
            description="Update your organization's name or size. Changes apply as soon as you save."
            illustration={
                <div className="relative mb-6 h-24 w-24">
                    <Building2 className="h-24 w-24 text-indigo-600" />
                    <span className="absolute -bottom-1 -right-1 flex h-9 w-9 items-center justify-center rounded-full bg-amber-500 text-white shadow">
                        <Pencil className="h-4 w-4" />
                    </span>
                </div>
            }
        >
            <form onSubmit={onSubmit} className="space-y-8">
                <div className="space-y-5">
                    <div className="space-y-2">
                        <FieldLabel htmlFor="edit-org-name">Organization Name</FieldLabel>
                        <IconInputWrap icon={Building2}>
                            <Input
                                id="edit-org-name"
                                name="name"
                                value={form.name || ''}
                                onChange={onChange}
                                placeholder="Organization name"
                                className={pillInput}
                            />
                        </IconInputWrap>
                        {errors.name && <p className="text-xs text-destructive">{errors.name[0]}</p>}
                    </div>

                    <div className="space-y-2">
                        <FieldLabel htmlFor="edit-org-size">Size</FieldLabel>
                        <IconInputWrap icon={Users}>
                            <Input
                                id="edit-org-size"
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

                <div className="flex items-center justify-between gap-3 border-t pt-6">
                    <p className="text-xs text-muted-foreground">{isDirty ? 'You have unsaved changes.' : 'No changes yet.'}</p>

                    <div className="flex gap-3">
                        <Button type="button" variant="outline" className={cancelBtn} onClick={onCancel} disabled={isSubmitting}>
                            Cancel
                        </Button>
                        <Button type="submit" className={primaryBtn} disabled={isSubmitting || !isDirty}>
                            {isSubmitting ? submittingLabel : submitLabel}
                            {!isSubmitting && <Check className="ml-1 h-4 w-4" />}
                        </Button>
                    </div>
                </div>
            </form>
        </FormShell>
    );
}