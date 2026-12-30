import { useMemo, useState } from 'react';
import { ArrowRight, Building2, Layers, Lock, Search, ShieldCheck } from 'lucide-react';

import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import PagePermissionPicker, { companyDefaultIds } from '@/components/permissions/PagePermissionPicker';
import { RoleFormShell as FormShell, FieldLabel, IconInputWrap, pillInput, cancelBtn, primaryBtn } from '@/components/role/roleFormShell';
import { companyPages } from '@/pages/Role/useRoleForm';

function SectionTitle({ children }) {
    return <h3 className="text-xs font-semibold uppercase tracking-wider text-muted-foreground">{children}</h3>;
}

function PersonTile({ person, checked, locked, lockReason, onToggle }) {
    const id = `role-user-${person.id}`;
    return (
        <label
            htmlFor={id}
            title={locked ? lockReason : undefined}
            className={`flex items-center gap-3 rounded-xl border px-4 py-3 text-sm shadow-sm transition-colors ${
                locked ? 'cursor-not-allowed opacity-70' : 'cursor-pointer'
            } ${checked ? 'border-blue-300 bg-blue-50' : 'bg-blue-50/40 hover:bg-blue-50'}`}
        >
            <Checkbox id={id} checked={checked} disabled={locked} onCheckedChange={() => onToggle(person.id)} />
            <span className="min-w-0 flex-1">
                <span className="block truncate font-medium">{person.name}</span>
                <span className="block truncate text-xs text-muted-foreground">{locked ? lockReason : person.email}</span>
            </span>
            {locked && <Lock className="h-3.5 w-3.5 shrink-0 text-muted-foreground" />}
        </label>
    );
}

/**
 * Role name, its company (super admin only; anyone else's roles are their own company's), a department
 * tag, the people who hold it, and page-based permissions (PagePermissionPicker, from
 * GET /api/permissions/by-category). `options` comes from GET /api/roles/form-options.
 * `onPermissionsChange(ids)` receives the full new list of ticked permission ids.
 */
export default function AddForm({
    form = {},
    onChange,
    onPermissionsChange,
    onUserToggle,
    onSubmit,
    onCancel,
    permissionsByCategory = [],
    options = null,
    optionsError = '',
    // Super Admin: every permission, shown ticked and locked (the API keeps them all regardless)
    allAccess = false,
    isSubmitting = false,
    errors = {},
    title = 'Role Details',
    description = 'Create a role for your company: tag it with a department, choose who holds it, and which pages it can open.',
    submitLabel = 'Create Role',
    submittingLabel = 'Creating...',
}) {
    const [search, setSearch] = useState('');
    const canPickCompany = Boolean(options?.can_pick_organization);
    const isCompanyRole = canPickCompany ? Boolean(form.organization_id) : Boolean(options?.organization);
    const companyName = canPickCompany
        ? options?.organizations?.find((o) => String(o.id) === String(form.organization_id))?.name
        : options?.organization?.name;
    const locked = useMemo(() => new Set(options?.locked_user_ids ?? []), [options]);
    const ownerId = options?.organization?.owner_id;
    const pages = useMemo(() => companyPages(permissionsByCategory, isCompanyRole), [permissionsByCategory, isCompanyRole]);

    const people = useMemo(() => {
        const q = search.trim().toLowerCase();
        const list = options?.users ?? [];
        return q ? list.filter((u) => `${u.name} ${u.email}`.toLowerCase().includes(q)) : list;
    }, [options, search]);

    const selectedCount = (form.user_ids ?? []).length;

    return (
        <FormShell title={title} description={description}>
            <form onSubmit={onSubmit} className="space-y-8">
                <div className="grid grid-cols-1 gap-5 md:grid-cols-2">
                    {/* Role Name */}
                    <div className="space-y-2">
                        <FieldLabel htmlFor="role-name">Role Name</FieldLabel>
                        <IconInputWrap icon={ShieldCheck}>
                            <Input
                                id="role-name"
                                name="name"
                                value={form.name || ''}
                                onChange={onChange}
                                placeholder="e.g. Sales Executive"
                                className={pillInput}
                            />
                        </IconInputWrap>
                        {errors.name && <p className="text-xs text-destructive">{errors.name[0]}</p>}
                    </div>

                    {/* Company: a super admin picks it; anyone else's role is their own company's */}
                    {!allAccess && (
                        <div className="space-y-2">
                            <FieldLabel htmlFor="role-organization">Company</FieldLabel>
                            {canPickCompany ? (
                                <IconInputWrap icon={Building2}>
                                    <select
                                        id="role-organization"
                                        name="organization_id"
                                        value={form.organization_id ?? ''}
                                        onChange={onChange}
                                        className={`${pillInput} w-full bg-transparent`}
                                    >
                                        <option value="">Shared (no company)</option>
                                        {(options?.organizations ?? []).map((org) => (
                                            <option key={org.id} value={org.id}>
                                                {org.name}
                                            </option>
                                        ))}
                                    </select>
                                </IconInputWrap>
                            ) : (
                                <div className="flex h-11 items-center gap-2 rounded-full border bg-muted/40 px-4 text-sm">
                                    <Building2 className="h-4 w-4 text-blue-600" />
                                    <span className="font-medium">{options?.organization?.name ?? (options ? 'No company' : 'Loading...')}</span>
                                </div>
                            )}
                            {errors.organization_id && <p className="text-xs text-destructive">{errors.organization_id[0]}</p>}
                        </div>
                    )}

                    {/* Department tag */}
                    {!allAccess && (
                        <div className="space-y-2">
                            <FieldLabel htmlFor="role-department">Department</FieldLabel>
                            <IconInputWrap icon={Layers}>
                                <select
                                    id="role-department"
                                    name="department_id"
                                    value={form.department_id ?? ''}
                                    onChange={onChange}
                                    disabled={!options}
                                    className={`${pillInput} w-full bg-transparent`}
                                >
                                    <option value="">No department</option>
                                    {(options?.departments ?? []).map((d) => (
                                        <option key={d.id} value={d.id}>
                                            {d.status === 'Active' ? d.name : `${d.name} (inactive)`}
                                        </option>
                                    ))}
                                </select>
                            </IconInputWrap>
                            {options && options.departments.length === 0 && (
                                <p className="text-xs text-muted-foreground">
                                    {isCompanyRole ? `${companyName ?? 'This company'} has no departments yet. Add them on Departments.` : 'No shared departments.'}
                                </p>
                            )}
                            {errors.department_id && <p className="text-xs text-destructive">{errors.department_id[0]}</p>}
                        </div>
                    )}
                </div>

                {optionsError && <p className="text-sm text-destructive">{optionsError}</p>}

                {/* People who hold the role */}
                {!allAccess && (
                    <div className="space-y-3 border-t pt-6">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <SectionTitle>Employees With This Role</SectionTitle>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {isCompanyRole
                                        ? `Tick the people of ${companyName ?? 'the company'} who hold this role. They get its pages right away.`
                                        : 'Tick the people who hold this role. They get its pages right away.'}{' '}
                                    <span className="font-medium text-foreground">{selectedCount} selected.</span>
                                </p>
                            </div>
                            <div className="relative w-full sm:w-64">
                                <Search className="absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-blue-600" />
                                <Input
                                    type="search"
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Search people..."
                                    className="h-10 rounded-full bg-blue-50/40 pl-11"
                                />
                            </div>
                        </div>

                        {!options ? (
                            <p className="text-sm text-muted-foreground">Loading people...</p>
                        ) : options.users.length === 0 ? (
                            <p className="text-sm text-muted-foreground">No people to choose from yet. Add them on My Team.</p>
                        ) : people.length === 0 ? (
                            <p className="text-sm text-muted-foreground">Nobody matches your search.</p>
                        ) : (
                            <div className="grid max-h-80 grid-cols-1 gap-3 overflow-y-auto pr-1 md:grid-cols-2">
                                {people.map((person) => (
                                    <PersonTile
                                        key={person.id}
                                        person={person}
                                        checked={(form.user_ids ?? []).includes(person.id)}
                                        locked={locked.has(person.id)}
                                        lockReason={
                                            person.id === ownerId
                                                ? "The company owner: only they or a super admin can change their roles."
                                                : "Has access you don't have: only the owner or a super admin can change their roles."
                                        }
                                        onToggle={onUserToggle}
                                    />
                                ))}
                            </div>
                        )}
                        {errors.user_ids && <p className="text-xs text-destructive">{errors.user_ids[0]}</p>}
                    </div>
                )}

                {/* Page-based permissions */}
                <div className="space-y-3 border-t pt-6">
                    <SectionTitle>Assign Page Access Permissions</SectionTitle>
                    <p className="text-sm text-muted-foreground">
                        {allAccess
                            ? "Super Admin has all access automatically, including pages added later. These can't be changed."
                            : 'Tick the pages this role can open and what it can do on each. A page shows in the sidebar only when its View / Read (Create, for Create Task) is ticked.'}
                        {!allAccess && isCompanyRole && ' Boxes marked Everyone are open to everyone in the company; tick more to add to them.'}
                        {!allAccess && !canPickCompany && ' You can only give access you have yourself.'}
                    </p>

                    <PagePermissionPicker
                        pages={pages}
                        selected={form.permissions ?? []}
                        onChange={onPermissionsChange}
                        locked={isCompanyRole ? companyDefaultIds(pages) : []}
                        lockedNote="Everyone"
                        allAccess={allAccess}
                        idPrefix="role-permission"
                    />

                    {errors.permissions && <p className="text-xs text-destructive">{errors.permissions[0]}</p>}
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
