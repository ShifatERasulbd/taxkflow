import { useEffect, useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import Redirect from '@/components/Redirect';
import { ArrowRight, Building2, Eye, EyeOff, KeyRound, Layers, ListChecks, Lock, Mail, Pencil, Sparkles, Trash2, User, UserPlus, X } from 'lucide-react';
import { toast } from 'sonner';

import Preloader from '@/components/Preloader';
import { FieldLabel, PillSelect, TextField, cancelBtn, primaryBtn } from '@/components/task/FormFields';
import { Checkbox } from '@/components/ui/checkbox';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { useAppContext } from '@/context/AppContext';

import { createMember, deleteMember, fetchTeam, updateMember } from './api';

const EMPTY_FORM = { name: '', email: '', password: '', password_confirmation: '', department_id: '', role_ids: [] };
const MIN_PASSWORD = 8; // Password::defaults() on the server

const initialsOf = (name = '') =>
    name
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((w) => w[0]?.toUpperCase())
        .join('');

const formatDate = (iso) => (iso ? new Date(iso).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }) : '-');

function IconAction({ label, onClick, disabled, children }) {
    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <Button
                    variant="ghost"
                    size="icon"
                    className="h-8 w-8 rounded-lg hover:bg-violet-50 hover:text-violet-700"
                    aria-label={label}
                    onClick={onClick}
                    disabled={disabled}
                >
                    {children}
                </Button>
            </TooltipTrigger>
            <TooltipContent side="bottom">
                <p>{label}</p>
            </TooltipContent>
        </Tooltip>
    );
}

/** The first error of a field or of its items (role_ids.0, ...) */
const fieldError = (errors, field) => errors[field] ?? Object.entries(errors).find(([key]) => key.startsWith(`${field}.`))?.[1];

/** "Department" and "Roles" of the Add / Edit dialog: the company's own (made on Departments and Roles) */
function PlacementFields({ form, member, departments, roles, onDepartmentChange, onRoleToggle, errors }) {
    const { canOpen, can } = useAppContext();
    const sharedRoles = (member?.roles ?? []).filter((r) => !r.company);
    const departmentOptions = departments
        .filter((d) => d.status === 'Active' || String(d.id) === form.department_id)
        .map((d) => ({
            value: String(d.id),
            label: [d.name, d.status !== 'Active' && '(inactive)'].filter(Boolean).join(' '),
        }));

    return (
        <div className="grid gap-4 border-t pt-4">
            <div>
                <PillSelect
                    id="member-department"
                    label="Department"
                    icon={Layers}
                    value={form.department_id}
                    onChange={onDepartmentChange}
                    options={departmentOptions}
                    clearLabel="No department"
                    error={fieldError(errors, 'department_id')}
                />
                {departments.length === 0 && (
                    <p className="mt-1.5 text-xs text-muted-foreground">
                        Your company has no departments yet.{' '}
                        {canOpen('/departments') && can('create', 'departments') ? (
                            <Link to="/departments/add" className="font-medium text-violet-700 hover:underline">
                                Add one
                            </Link>
                        ) : (
                            'Ask your company owner to add them.'
                        )}
                    </p>
                )}
            </div>

            <div className="space-y-2">
                <FieldLabel htmlFor="member-roles">Roles</FieldLabel>
                {roles.length === 0 ? (
                    <p id="member-roles" className="text-xs text-muted-foreground">
                        Your company has no roles yet.{' '}
                        {canOpen('/roles') && can('create', 'roles') ? (
                            <Link to="/roles/add" className="font-medium text-violet-700 hover:underline">
                                Create one
                            </Link>
                        ) : (
                            'Ask your company owner to create them.'
                        )}
                    </p>
                ) : (
                    <div id="member-roles" className="grid max-h-48 gap-2 overflow-y-auto pr-1 sm:grid-cols-2">
                        {roles.map((role) => {
                            const checked = form.role_ids.includes(role.id);
                            // A role with access the editor doesn't have can't be given (or taken) here
                            const locked = !role.assignable;
                            return (
                                <label
                                    key={role.id}
                                    htmlFor={`member-role-${role.id}`}
                                    title={locked ? "It has access you don't have, so only the owner can give it." : undefined}
                                    className={`flex items-center gap-2.5 rounded-xl border px-3 py-2 text-sm transition-colors ${
                                        locked ? 'cursor-not-allowed opacity-60' : 'cursor-pointer'
                                    } ${checked ? 'border-violet-300 bg-violet-50' : 'hover:bg-violet-50/50'}`}
                                >
                                    <Checkbox
                                        id={`member-role-${role.id}`}
                                        checked={checked}
                                        disabled={locked}
                                        onCheckedChange={() => onRoleToggle(role.id)}
                                    />
                                    <span className="min-w-0">
                                        <span className="block truncate font-medium">{role.name}</span>
                                        {role.department && <span className="block truncate text-xs text-muted-foreground">{role.department}</span>}
                                    </span>
                                    {locked && <Lock className="ml-auto h-3.5 w-3.5 shrink-0 text-muted-foreground" />}
                                </label>
                            );
                        })}
                    </div>
                )}
                {sharedRoles.length > 0 && (
                    <p className="text-xs text-muted-foreground">
                        Also has {sharedRoles.map((r) => r.name).join(', ')}, given by the super admin.
                    </p>
                )}
                {fieldError(errors, 'role_ids') && <p className="text-xs text-destructive">{[].concat(fieldError(errors, 'role_ids'))[0]}</p>}
            </div>
        </div>
    );
}

/** Add (member = null) or edit one user of the company */
function MemberDialog({ open, member, departments = [], roles = [], onOpenChange, onSaved }) {
    const isEdit = Boolean(member);
    const [form, setForm] = useState(EMPTY_FORM);
    const [errors, setErrors] = useState({});
    const [errorMessage, setErrorMessage] = useState('');
    const [showPassword, setShowPassword] = useState(false);
    const [isSaving, setIsSaving] = useState(false);

    // Fresh form each time it opens
    useEffect(() => {
        if (!open) return;
        setForm(
            member
                ? {
                      ...EMPTY_FORM,
                      name: member.name,
                      email: member.email,
                      department_id: member.department ? String(member.department.id) : '',
                      role_ids: (member.roles ?? []).filter((r) => r.company).map((r) => r.id),
                  }
                : EMPTY_FORM,
        );
        setErrors({});
        setErrorMessage('');
        setShowPassword(false);
    }, [open, member]);

    const handleChange = (event) => {
        const { name, value } = event.target;
        setForm((previous) => ({ ...previous, [name]: value }));
        setErrors((previous) => (previous[name] ? { ...previous, [name]: undefined } : previous));
    };

    const clearPlacementErrors = (field) =>
        setErrors((previous) => Object.fromEntries(Object.entries(previous).filter(([key]) => key !== field && !key.startsWith(`${field}.`))));

    const handleDepartmentChange = (value) => {
        setForm((previous) => ({ ...previous, department_id: value }));
        clearPlacementErrors('department_id');
    };

    const handleRoleToggle = (id) => {
        setForm((previous) => ({
            ...previous,
            role_ids: previous.role_ids.includes(id) ? previous.role_ids.filter((r) => r !== id) : [...previous.role_ids, id],
        }));
        clearPlacementErrors('role_ids');
    };

    const handleSubmit = async (event) => {
        event.preventDefault();
        setErrorMessage('');

        if (form.password !== form.password_confirmation) {
            setErrors({ password_confirmation: 'Passwords do not match.' });
            return;
        }

        setIsSaving(true);

        try {
            const body = { ...form, department_id: form.department_id === '' ? null : Number(form.department_id) };
            const saved = isEdit ? await updateMember(member.id, body) : await createMember(body);
            onSaved(saved, isEdit);
        } catch (error) {
            if (error.status === 422 && error.payload?.errors) {
                setErrors(error.payload.errors);
            } else {
                setErrorMessage(error.message || 'Unable to save. Please try again.');
            }
        } finally {
            setIsSaving(false);
        }
    };

    const passwordType = showPassword ? 'text' : 'password';

    return (
        <Dialog open={open} onOpenChange={(next) => !isSaving && onOpenChange(next)}>
            <DialogContent className="max-h-[92vh] overflow-y-auto rounded-2xl sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{isEdit ? `Edit ${member.name}` : 'Add a user'}</DialogTitle>
                    <DialogDescription>
                        {isEdit
                            ? "Update their details. Leave the password blank to keep the current one. We'll email them what changed."
                            : "They'll sign in with this email and password. We'll email both to them once you add them."}
                    </DialogDescription>
                </DialogHeader>

                <form id="member-form" onSubmit={handleSubmit} className="grid gap-4">
                    <TextField
                        id="member-name"
                        name="name"
                        label="Full name"
                        required
                        icon={User}
                        value={form.name}
                        onChange={handleChange}
                        placeholder="e.g. Jamie Rahman"
                        autoComplete="off"
                        maxLength={100}
                        error={errors.name}
                    />
                    <TextField
                        id="member-email"
                        name="email"
                        type="email"
                        label="Email"
                        required
                        icon={Mail}
                        value={form.email}
                        onChange={handleChange}
                        placeholder="e.g. jamie@yourcompany.com"
                        autoComplete="off"
                        maxLength={255}
                        error={errors.email}
                    />
                    <div className="grid gap-4 sm:grid-cols-2">
                        <TextField
                            id="member-password"
                            name="password"
                            type={passwordType}
                            label={isEdit ? 'New password' : 'Password'}
                            required={!isEdit}
                            icon={Lock}
                            value={form.password}
                            onChange={handleChange}
                            placeholder={isEdit ? 'Unchanged' : `At least ${MIN_PASSWORD} characters`}
                            autoComplete="new-password"
                            minLength={form.password ? MIN_PASSWORD : undefined}
                            error={errors.password}
                        />
                        <TextField
                            id="member-password-confirmation"
                            name="password_confirmation"
                            type={passwordType}
                            label="Confirm password"
                            required={!isEdit || form.password.length > 0}
                            icon={KeyRound}
                            value={form.password_confirmation}
                            onChange={handleChange}
                            placeholder={isEdit ? 'Unchanged' : 'Type it again'}
                            autoComplete="new-password"
                            error={errors.password_confirmation}
                        />
                    </div>
                    <button
                        type="button"
                        onClick={() => setShowPassword((v) => !v)}
                        className="-mt-1 flex w-fit items-center gap-1.5 text-xs font-medium text-violet-700 hover:text-violet-900"
                    >
                        {showPassword ? <EyeOff className="h-3.5 w-3.5" /> : <Eye className="h-3.5 w-3.5" />}
                        {showPassword ? 'Hide passwords' : 'Show passwords'}
                    </button>

                    <PlacementFields
                        form={form}
                        member={member}
                        departments={departments}
                        roles={roles}
                        onDepartmentChange={handleDepartmentChange}
                        onRoleToggle={handleRoleToggle}
                        errors={errors}
                    />

                    {errorMessage && (
                        <p className="text-sm text-destructive" role="alert">
                            {errorMessage}
                        </p>
                    )}
                </form>

                <DialogFooter>
                    <Button type="button" variant="outline" className={cancelBtn} onClick={() => onOpenChange(false)} disabled={isSaving}>
                        Cancel
                    </Button>
                    <Button type="submit" form="member-form" className={primaryBtn} disabled={isSaving}>
                        {isSaving ? 'Saving...' : isEdit ? 'Save changes' : 'Add user'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/**
 * My Team: the users of the signed-in user's own company, managed by its owner or by a member whose
 * roles hold the team permissions (canTeam). Signing up lands the owner here once
 * (location.state.welcome) with an invitation to add colleagues; it is optional.
 */
export default function Team() {
    const navigate = useNavigate();
    const location = useLocation();
    const { user, setPageTitle, canTeam } = useAppContext();
    const canView = canTeam('read');
    const canAdd = canTeam('create');
    const canEdit = canTeam('update');
    const canRemove = canTeam('delete');
    const [team, setTeam] = useState(null);
    const [loadError, setLoadError] = useState('');
    const [dialog, setDialog] = useState({ open: false, member: null });
    const [memberToRemove, setMemberToRemove] = useState(null);
    const [isRemoving, setIsRemoving] = useState(false);
    const [showWelcome, setShowWelcome] = useState(Boolean(location.state?.welcome));

    useEffect(() => {
        setPageTitle('My Team');
    }, [setPageTitle]);

    useEffect(() => {
        if (!canView) return undefined;

        let ignore = false;

        fetchTeam()
            .then((data) => !ignore && setTeam(data))
            .catch((error) => !ignore && setLoadError(error.message || 'Failed to load your team.'));

        return () => {
            ignore = true;
        };
    }, [canView]);

    // AppLayout renders before it has loaded the user
    if (!user) return <Preloader message="Loading..." fullScreen={false} />;
    if (!canView) return <Redirect to="/dashboard" />;

    const handleSaved = (saved, isEdit) => {
        setTeam((previous) => ({
            ...previous,
            members: isEdit ? previous.members.map((m) => (m.id === saved.id ? saved : m)) : [...previous.members, saved],
        }));
        setDialog({ open: false, member: null });

        if (isEdit && saved.password_emailed === false) {
            toast.warning(`${saved.name} updated, but the email with their new password couldn't be sent. Please share it yourself.`, { duration: 10000 });
        } else if (isEdit) {
            toast.success(saved.password_emailed ? `${saved.name} updated. Their new password was emailed to ${saved.email}.` : `${saved.name} updated.`);
        } else if (saved.login_details_emailed) {
            toast.success(`${saved.name} can now sign in. Their login details were emailed to ${saved.email}.`);
        } else {
            toast.warning(`${saved.name} can now sign in, but the email with their login details couldn't be sent. Please share them yourself.`, { duration: 10000 });
        }
    };

    const confirmRemove = async () => {
        if (!memberToRemove) return;
        setIsRemoving(true);

        try {
            await deleteMember(memberToRemove.id);
            setTeam((previous) => ({ ...previous, members: previous.members.filter((m) => m.id !== memberToRemove.id) }));
            toast.success(`${memberToRemove.name} removed.`);
            setMemberToRemove(null);
        } catch (error) {
            toast.error(error.message || 'Failed to remove user.');
        } finally {
            setIsRemoving(false);
        }
    };

    const openAdd = () => setDialog({ open: true, member: null });

    if (loadError) {
        return <p className="text-sm text-destructive">{loadError}</p>;
    }

    if (!team) {
        return (
            <div className="relative min-h-[calc(100vh-220px)] overflow-hidden rounded-2xl bg-background">
                <Preloader message="Loading your team..." fullScreen={false} />
            </div>
        );
    }

    const { organization, members } = team;
    const headCls = 'h-12 text-sm font-medium text-foreground';

    return (
        <TooltipProvider>
            <div className="space-y-5">
                {showWelcome && (
                    <section className="relative overflow-hidden rounded-2xl border border-violet-200 bg-gradient-to-r from-violet-600 to-indigo-700 p-5 text-white shadow-lg shadow-violet-500/20 sm:p-6">
                        <button
                            type="button"
                            onClick={() => setShowWelcome(false)}
                            className="absolute right-3 top-3 rounded-full p-1.5 text-white/70 hover:bg-white/10 hover:text-white"
                            aria-label="Dismiss"
                        >
                            <X className="h-4 w-4" />
                        </button>
                        <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                            <div className="flex items-start gap-3">
                                <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white/15">
                                    <Sparkles className="h-5 w-5" />
                                </span>
                                <div>
                                    <h2 className="text-lg font-semibold">{organization.name} is ready</h2>
                                    <p className="mt-1 max-w-xl text-sm text-white/80">
                                        Add the people you work with so they can sign in. This is optional; you can come back to it any time from
                                        My Team in the sidebar.
                                    </p>
                                </div>
                            </div>
                            <div className="flex shrink-0 gap-2 sm:mr-6">
                                {canAdd && (
                                    <Button className="gap-2 rounded-xl bg-white text-violet-700 hover:bg-violet-50" onClick={openAdd}>
                                        <UserPlus className="h-4 w-4" /> Add a user
                                    </Button>
                                )}
                                <Button
                                    variant="ghost"
                                    className="gap-1.5 rounded-xl text-white hover:bg-white/10 hover:text-white"
                                    onClick={() => navigate('/dashboard')}
                                >
                                    Skip for now <ArrowRight className="h-4 w-4" />
                                </Button>
                            </div>
                        </div>
                    </section>
                )}

                <div className="space-y-4 rounded-2xl border bg-card p-5 shadow-sm">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex items-center gap-3">
                            <span className="flex h-11 w-11 items-center justify-center rounded-xl bg-violet-100 text-violet-700">
                                <Building2 className="h-5 w-5" />
                            </span>
                            <div>
                                <h2 className="font-semibold leading-tight">{organization.name}</h2>
                                <p className="text-sm text-muted-foreground">
                                    {organization.size} employees · {members.length} {members.length === 1 ? 'user' : 'users'}
                                </p>
                            </div>
                        </div>
                        {canAdd && (
                            <Button className="h-11 gap-2 rounded-xl bg-indigo-600 px-5 text-white hover:bg-indigo-700" onClick={openAdd}>
                                <UserPlus className="h-4 w-4" />
                                Add User
                            </Button>
                        )}
                    </div>

                    <div className="overflow-hidden rounded-xl border">
                        <Table>
                            <TableHeader className="bg-violet-50 dark:bg-violet-950/30">
                                <TableRow className="hover:bg-transparent">
                                    <TableHead className={headCls}>Name</TableHead>
                                    <TableHead className={headCls}>Email</TableHead>
                                    <TableHead className={headCls}>Department</TableHead>
                                    <TableHead className={headCls}>Roles</TableHead>
                                    <TableHead className={`${headCls} hidden sm:table-cell`}>Added</TableHead>
                                    <TableHead className={`${headCls} w-[110px]`}>Action</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {members.map((member) => {
                                    const isYou = member.id === user.id;
                                    // can_manage: not the owner, a super admin, or someone with more access (TeamController)
                                    const showEdit = canEdit && member.can_manage;
                                    const showRemove = canRemove && member.can_manage && !isYou;

                                    return (
                                        <TableRow key={member.id}>
                                            <TableCell>
                                                <div className="flex items-center gap-3">
                                                    <Link
                                                        to={`/team/${member.id}`}
                                                        className="group flex items-center gap-3"
                                                        title={`See ${member.name}'s tasks and online time`}
                                                    >
                                                        <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-violet-500 to-violet-800 text-xs font-semibold text-white">
                                                            {initialsOf(member.name)}
                                                        </span>
                                                        <span className="font-semibold group-hover:text-violet-700 group-hover:underline">{member.name}</span>
                                                    </Link>
                                                    {member.is_owner ? (
                                                        <span className="rounded-full bg-violet-100 px-2.5 py-0.5 text-xs font-medium text-violet-700">
                                                            Owner{isYou ? ' (you)' : ''}
                                                        </span>
                                                    ) : (
                                                        isYou && <span className="text-xs text-muted-foreground">(you)</span>
                                                    )}
                                                </div>
                                            </TableCell>
                                            <TableCell>{member.email}</TableCell>
                                            <TableCell>
                                                {member.department ? (
                                                    <span className="rounded-full bg-violet-50 px-2.5 py-1 text-xs font-medium text-violet-700">
                                                        {member.department.name}
                                                    </span>
                                                ) : (
                                                    <span className="text-xs text-muted-foreground">-</span>
                                                )}
                                            </TableCell>
                                            <TableCell className="whitespace-normal">
                                                {member.roles?.length ? (
                                                    <div className="flex flex-wrap gap-1">
                                                        {member.roles.map((role) => (
                                                            <span
                                                                key={role.id}
                                                                className="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-700"
                                                            >
                                                                {role.name}
                                                            </span>
                                                        ))}
                                                    </div>
                                                ) : (
                                                    <span className="text-xs text-muted-foreground">No role</span>
                                                )}
                                            </TableCell>
                                            <TableCell className="hidden text-muted-foreground sm:table-cell">{formatDate(member.joined_at)}</TableCell>
                                            <TableCell>
                                                <div className="flex items-center gap-1">
                                                    <IconAction
                                                        label={`View ${member.name}'s tasks and online time`}
                                                        onClick={() => navigate(`/team/${member.id}`)}
                                                    >
                                                        <ListChecks />
                                                    </IconAction>
                                                    {showEdit && (
                                                        <IconAction label={`Edit ${member.name}`} onClick={() => setDialog({ open: true, member })}>
                                                            <Pencil />
                                                        </IconAction>
                                                    )}
                                                    {showRemove && (
                                                        <IconAction label={`Remove ${member.name}`} onClick={() => setMemberToRemove(member)}>
                                                            <Trash2 className="text-destructive" />
                                                        </IconAction>
                                                    )}
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    );
                                })}
                            </TableBody>
                        </Table>
                    </div>

                    {members.length === 1 && canAdd && (
                        <p className="text-center text-sm text-muted-foreground">
                            It's just you so far. Use <span className="font-medium text-foreground">Add User</span> to bring in your colleagues.
                        </p>
                    )}
                </div>

                <MemberDialog
                    open={dialog.open}
                    member={dialog.member}
                    departments={team.departments ?? []}
                    roles={team.roles ?? []}
                    onOpenChange={(open) => setDialog((previous) => ({ ...previous, open }))}
                    onSaved={handleSaved}
                />

                <AlertDialog open={Boolean(memberToRemove)} onOpenChange={(open) => !open && !isRemoving && setMemberToRemove(null)}>
                    <AlertDialogContent>
                        <AlertDialogHeader>
                            <AlertDialogTitle>Remove {memberToRemove?.name}?</AlertDialogTitle>
                            <AlertDialogDescription>They will no longer be able to sign in.</AlertDialogDescription>
                        </AlertDialogHeader>
                        <AlertDialogFooter>
                            <AlertDialogCancel disabled={isRemoving}>Cancel</AlertDialogCancel>
                            <AlertDialogAction
                                variant="destructive"
                                disabled={isRemoving}
                                onClick={(event) => {
                                    event.preventDefault();
                                    confirmRemove();
                                }}
                            >
                                {isRemoving ? 'Removing...' : 'Remove'}
                            </AlertDialogAction>
                        </AlertDialogFooter>
                    </AlertDialogContent>
                </AlertDialog>
            </div>
        </TooltipProvider>
    );
}
