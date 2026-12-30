import { ArrowRight, Building2, Lock, Mail, User } from 'lucide-react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Checkbox } from '@/components/ui/checkbox';
import PagePermissionPicker, { companyDefaultIds } from '@/components/permissions/PagePermissionPicker';
import { UserFormShell as FormShell, FieldLabel, IconInputWrap, pillInput, cancelBtn, primaryBtn } from '@/components/user/userFormShell';

function SectionTitle({ children }) {
    return <h3 className="text-xs font-semibold uppercase tracking-wider text-muted-foreground">{children}</h3>;
}

function CheckTile({ id, checked, onChange, label }) {
    return (
        <label
            htmlFor={id}
            className={`flex cursor-pointer items-center gap-3 rounded-xl border px-4 py-3 text-sm shadow-sm transition-colors ${
                checked ? 'border-blue-300 bg-blue-50' : 'bg-blue-50/40 hover:bg-blue-50'
            }`}
        >
            <Checkbox id={id} checked={checked} onCheckedChange={onChange} />
            <span className="font-medium">{label}</span>
        </label>
    );
}

/** The roles a user of this company can hold: the shared ones and the company's own (UserController::roleCompanyRule) */
export const rolesForCompany = (roles = [], organizationId = '') =>
    roles.filter((role) => !role.organization_id || String(role.organization_id) === String(organizationId ?? ''));

/** Page permission ids the ticked roles already give (Super Admin: everything). */
export function roleGrantedPermissions(roles = [], roleIds = []) {
    const picked = roles.filter((role) => roleIds.includes(role.id));
    return {
        allAccess: picked.some((role) => role.slug === 'super-admin'),
        ids: [...new Set(picked.flatMap((role) => role.permission_ids ?? []))],
    };
}

/**
 * User details, company, roles, and extra page access (`form.permission_ids`: pages on top of the
 * ones the ticked roles give; those show ticked and locked). `roles` come from
 * /api/users/role-options, `organizations` from /api/users/organization-options, `pages` from
 * /api/permissions/by-category.
 */
export default function AddForm({
    form = {},
    onChange,
    onRoleToggle,
    onPermissionsChange,
    onSubmit,
    onCancel,
    roles = [],
    pages = [],
    organizations = [],
    isSubmitting = false,
    errors = {},
    submitLabel = 'Create User',
    submittingLabel = 'Saving...',
    showRoles = true,
    showOrganization = true,
}) {
    const fromRoles = roleGrantedPermissions(roles, form.role_ids || []);
    const defaultIds = form.organization_id ? companyDefaultIds(pages) : [];
    const companyRoleList = rolesForCompany(roles, form.organization_id);

    return (
        <FormShell title="User Details" description="Fill in the user details, assign a company and roles, and choose any extra pages they can open.">
            <form onSubmit={onSubmit} className="space-y-8">
                {/* Name & Email & Password */}
                <div className="grid grid-cols-1 gap-5 md:grid-cols-2">
                    <div className="space-y-2">
                        <FieldLabel htmlFor="user-name">User Name</FieldLabel>
                        <IconInputWrap icon={User}>
                            <Input
                                id="user-name"
                                name="name"
                                value={form.name || ''}
                                onChange={onChange}
                                placeholder="e.g. John Doe"
                                className={pillInput}
                            />
                        </IconInputWrap>
                        {errors.name && <p className="text-xs text-destructive">{errors.name[0]}</p>}
                    </div>

                    <div className="space-y-2">
                        <FieldLabel htmlFor="user-email">Email</FieldLabel>
                        <IconInputWrap icon={Mail}>
                            <Input
                                id="user-email"
                                name="email"
                                type="email"
                                value={form.email || ''}
                                onChange={onChange}
                                placeholder="e.g. john@example.com"
                                className={pillInput}
                            />
                        </IconInputWrap>
                        {errors.email && <p className="text-xs text-destructive">{errors.email[0]}</p>}
                    </div>

                    <div className="space-y-2">
                        <FieldLabel htmlFor="user-password">Password</FieldLabel>
                        <IconInputWrap icon={Lock}>
                            <Input
                                id="user-password"
                                name="password"
                                type="password"
                                value={form.password || ''}
                                onChange={onChange}
                                placeholder="••••••••"
                                className={pillInput}
                            />
                        </IconInputWrap>
                        {errors.password && <p className="text-xs text-destructive">{errors.password[0]}</p>}
                    </div>

                    <div className="space-y-2">
                        <FieldLabel htmlFor="confirm-password">Confirm Password</FieldLabel>
                        <IconInputWrap icon={Lock}>
                            <Input
                                id="confirm-password"
                                name="c_password"
                                type="password"
                                value={form.c_password || ''}
                                onChange={onChange}
                                placeholder="••••••••"
                                className={pillInput}
                            />
                        </IconInputWrap>
                        {errors.c_password && <p className="text-xs text-destructive">{errors.c_password[0]}</p>}
                    </div>

                    {/* Company */}
                    {showOrganization && (
                        <div className="space-y-2 md:col-span-2">
                            <FieldLabel htmlFor="user-organization">Company</FieldLabel>
                            <IconInputWrap icon={Building2}>
                                <select
                                    id="user-organization"
                                    name="organization_id"
                                    value={form.organization_id ?? ''}
                                    onChange={onChange}
                                    className={`${pillInput} w-full bg-transparent`}
                                >
                                    <option value="">No company</option>
                                    {organizations.map((org) => (
                                        <option key={org.id} value={org.id}>
                                            {org.name}
                                        </option>
                                    ))}
                                </select>
                            </IconInputWrap>
                            {errors.organization_id && <p className="text-xs text-destructive">{errors.organization_id[0]}</p>}
                        </div>
                    )}
                </div>

                {/* Roles */}
                {showRoles && (
                    <div className="space-y-3 border-t pt-6">
                        <SectionTitle>Assign Roles</SectionTitle>
                        {companyRoleList.length === 0 ? (
                            <p className="text-sm text-muted-foreground">No roles available.</p>
                        ) : (
                            <div className="grid grid-cols-1 gap-3 md:grid-cols-2">
                                {companyRoleList.map((role) => (
                                    <CheckTile
                                        key={role.id}
                                        id={`role-${role.id}`}
                                        label={role.organization ? `${role.name} · ${role.organization}` : role.name}
                                        checked={(form.role_ids || []).includes(role.id)}
                                        onChange={() => onRoleToggle(role.id)}
                                    />
                                ))}
                            </div>
                        )}
                        {errors.role_ids && <p className="text-xs text-destructive">{errors.role_ids[0]}</p>}
                    </div>
                )}

                {/* Extra page access, on top of the roles */}
                {showRoles && onPermissionsChange && (
                    <div className="space-y-3 border-t pt-6">
                        <SectionTitle>Extra Page Access</SectionTitle>
                        <p className="text-sm text-muted-foreground">
                            {fromRoles.allAccess
                                ? 'The Super Admin role gives this user every page already.'
                                : 'Boxes marked Role come from the roles ticked above; those marked Everyone are open to everyone in the company. Tick more to give this user extra pages or actions on top of their roles.'}
                        </p>

                        <PagePermissionPicker
                            pages={pages}
                            selected={form.permission_ids || []}
                            onChange={onPermissionsChange}
                            locked={[...new Set([...fromRoles.ids, ...defaultIds])]}
                            lockedNote={(id) => (defaultIds.includes(id) ? 'Everyone' : 'Role')}
                            allAccess={fromRoles.allAccess}
                            idPrefix="user-permission"
                        />

                        {errors.permission_ids && <p className="text-xs text-destructive">{errors.permission_ids[0]}</p>}
                    </div>
                )}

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