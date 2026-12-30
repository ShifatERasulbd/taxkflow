import { useEffect, useState } from 'react';
import { Navigate, useNavigate } from 'react-router-dom';
import { ArrowRight, Building2, Check, ChevronsUpDown, Globe, Landmark, Loader2, MapPin } from 'lucide-react';
import { toast } from 'sonner';

import { AuthShell, CheckMark, FieldError, LogoMark, Magnetic, authCls, delay } from '@/components/auth-shell';
import Preloader from '@/components/Preloader';
import { Button } from '@/components/ui/button';
import { Command, CommandEmpty, CommandInput, CommandItem, CommandList } from '@/components/ui/command';
import { Input } from '@/components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { useAppContext } from '@/context/AppContext';
// Same file the server validates against (App\Support\ProfileOptions)
import options from '../../../data/profile-options.json';

const COUNTRIES = [...options.countries].sort((a, b) => a.name.localeCompare(b.name));
const COMPANY_SIZES = options.company_sizes;
const FIELDS = ['country_code', 'state', 'city', 'company_name', 'company_size'];

const JSON_HEADERS = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };

/** "Côte d'Ivoire" also matches "cote" */
const fold = (text) => text.normalize('NFD').replace(/[̀-ͯ]/g, '');

async function ensureCsrfCookie() {
    await fetch('/sanctum/csrf-cookie', { credentials: 'include', headers: JSON_HEADERS });
}

function CountryPicker({ value, onChange, invalid }) {
    const [open, setOpen] = useState(false);
    const selected = COUNTRIES.find((country) => country.code === value);

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <div className="group relative">
                <Globe className={authCls.icon} />
                <PopoverTrigger asChild>
                    <button
                        type="button"
                        id="country_code"
                        role="combobox"
                        aria-expanded={open}
                        aria-label={selected ? `Country: ${selected.name}` : 'Country'}
                        aria-invalid={invalid || undefined}
                        aria-describedby={invalid ? 'country_code-error' : undefined}
                        className={`${authCls.input} flex w-full items-center border pl-12 pr-11 text-left outline-none focus-visible:ring-2 ${selected ? 'text-slate-900' : 'text-muted-foreground'}`}
                    >
                        <span className="truncate">{selected ? selected.name : 'Country'}</span>
                    </button>
                </PopoverTrigger>
                <ChevronsUpDown className="pointer-events-none absolute right-4 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
            </div>

            <PopoverContent align="start" className="w-(--radix-popover-trigger-width) overflow-hidden rounded-2xl p-0">
                <Command>
                    <CommandInput placeholder="Search countries..." />
                    <CommandList className="max-h-64">
                        <CommandEmpty>No country found.</CommandEmpty>
                        {COUNTRIES.map((country) => (
                            <CommandItem
                                key={country.code}
                                value={country.name}
                                keywords={[country.code, fold(country.name)]}
                                onSelect={() => {
                                    onChange(country.code);
                                    setOpen(false);
                                }}
                            >
                                <span className="flex-1 truncate">{country.name}</span>
                                {country.code === value ? (
                                    <Check className="text-violet-600" />
                                ) : (
                                    <span className="text-xs text-muted-foreground">{country.code}</span>
                                )}
                            </CommandItem>
                        ))}
                    </CommandList>
                </Command>
            </PopoverContent>
        </Popover>
    );
}

function ProfileForm({ user, onCompleted }) {
    const navigate = useNavigate();
    const { setUser } = useAppContext();
    const [form, setForm] = useState(() => ({
        country_code: user.country_code ?? '',
        state: user.state ?? '',
        city: user.city ?? '',
        company_name: user.organization?.name ?? '',
        company_size: user.organization?.size ?? '',
    }));
    const [fieldErrors, setFieldErrors] = useState({});
    const [errorMessage, setErrorMessage] = useState('');
    const [errorKey, setErrorKey] = useState(0);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [isSigningOut, setIsSigningOut] = useState(false);
    const [focused, setFocused] = useState('');
    const [leaving, setLeaving] = useState(false);

    const filled = (field) => String(form[field]).trim().length > 0;
    const progress = FIELDS.filter(filled).length / FIELDS.length;
    const firstName = user.name?.split(' ')[0];

    const shake = () => setErrorKey((k) => k + 1);

    const setField = (field, value) => {
        setForm((previous) => ({ ...previous, [field]: value }));
        setFieldErrors((previous) => (previous[field] ? { ...previous, [field]: undefined } : previous));
    };

    const signOut = async () => {
        setIsSigningOut(true);

        try {
            await ensureCsrfCookie();
            await fetch('/api/logout', { method: 'POST', credentials: 'include', headers: JSON_HEADERS });
        } finally {
            setUser(null);
            navigate('/login', { replace: true });
        }
    };

    const handleSubmit = async (event) => {
        event.preventDefault();
        setErrorMessage('');

        // The text inputs use the browser's `required`; these two are custom controls
        const missing = {};
        if (!form.country_code) missing.country_code = 'Please choose your country.';
        if (!form.company_size) missing.company_size = 'Please choose your company size.';

        if (Object.keys(missing).length > 0) {
            setFieldErrors(missing);
            shake();
            return;
        }

        setFieldErrors({});
        setIsSubmitting(true);

        try {
            await ensureCsrfCookie();

            const response = await fetch('/api/profile', {
                method: 'PUT',
                credentials: 'include',
                headers: { ...JSON_HEADERS, 'Content-Type': 'application/json' },
                body: JSON.stringify(form),
            });

            const payload = await response.json().catch(() => null);

            if (response.status === 401) {
                setUser(null);
                navigate('/login', { replace: true });
                return;
            }

            if (!response.ok) {
                const errors = response.status === 422 ? payload?.errors : null;

                if (errors) {
                    setFieldErrors(Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages?.[0]])));
                } else {
                    setErrorMessage(payload?.message || 'Unable to save your details. Please try again.');
                }

                shake();
                return;
            }

            setLeaving(true);
            await new Promise((resolve) => setTimeout(resolve, 550));

            // The parent's guard redirects once the user is complete; this tells it where to go
            toast.success('Your company is set up.');
            onCompleted();
            setUser(payload.user);
        } catch {
            setErrorMessage('Unable to reach the server. Please try again.');
            shake();
        } finally {
            setIsSubmitting(false);
        }
    };

    const textField = (field, { icon: Icon, placeholder, autoComplete, maxLength }) => (
        <div>
            <div className="group relative">
                <Icon className={authCls.icon} />
                <Input
                    id={field}
                    value={form[field]}
                    onChange={(e) => setField(field, e.target.value)}
                    aria-invalid={fieldErrors[field] ? true : undefined}
                    aria-describedby={fieldErrors[field] ? `${field}-error` : undefined}
                    type="text"
                    placeholder={placeholder}
                    aria-label={placeholder}
                    autoComplete={autoComplete}
                    maxLength={maxLength}
                    className={`${authCls.input} pl-12 pr-11`}
                    required
                />
                {filled(field) && !fieldErrors[field] && <CheckMark />}
            </div>
            <FieldError key={errorKey} id={`${field}-error`} message={fieldErrors[field]} />
        </div>
    );

    return (
        <AuthShell
            title="Almost"
            highlight="There!"
            tagline={
                <>
                    Tell us where you're based and
                    <br />
                    a little about your company.
                </>
            }
            progress={progress}
            focused={focused}
            busy={isSubmitting}
            leaving={leaving}
        >
            <form
                className="grid gap-4"
                onSubmit={handleSubmit}
                onFocus={(e) => setFocused(e.target.id)}
                onBlur={() => setFocused('')}
            >
                <div className="flex flex-col items-center text-center">
                    <div className="na-up" style={delay(350)}>
                        <LogoMark className="h-14 w-14 text-2xl" pulse={isSubmitting} />
                    </div>
                    <h2 className="na-up mt-3 text-3xl font-extrabold leading-tight tracking-tight text-[#0f0a2e]" style={delay(450)}>
                        Complete your profile
                    </h2>
                    <p className="na-up mt-2 text-base text-slate-700" style={delay(550)}>
                        Step 2 of 2{firstName ? ` · Welcome, ${firstName}` : ''}
                    </p>
                </div>

                <div className="na-up mt-1" style={delay(600)}>
                    <CountryPicker
                        value={form.country_code}
                        onChange={(code) => setField('country_code', code)}
                        invalid={Boolean(fieldErrors.country_code)}
                    />
                    <FieldError key={errorKey} id="country_code-error" message={fieldErrors.country_code} />
                </div>

                <div className="na-up grid gap-4 sm:grid-cols-2" style={delay(675)}>
                    {textField('state', { icon: Landmark, placeholder: 'State / Province', autoComplete: 'address-level1', maxLength: 100 })}
                    {textField('city', { icon: MapPin, placeholder: 'City', autoComplete: 'address-level2', maxLength: 100 })}
                </div>

                <div className="na-up" style={delay(750)}>
                    {textField('company_name', { icon: Building2, placeholder: 'Company name', autoComplete: 'organization', maxLength: 150 })}
                </div>

                <fieldset
                    className="na-up"
                    style={delay(825)}
                    aria-describedby={fieldErrors.company_size ? 'company_size-error' : undefined}
                >
                    <legend className="mb-2 px-1 text-sm font-medium text-slate-700">
                        Company size <span className="font-normal text-slate-500">(employees)</span>
                    </legend>
                    <div className="grid grid-cols-3 gap-2">
                        {COMPANY_SIZES.map((size) => (
                            <label key={size} className="cursor-pointer">
                                <input
                                    type="radio"
                                    name="company_size"
                                    id={`company_size-${size}`}
                                    value={size}
                                    checked={form.company_size === size}
                                    onChange={() => setField('company_size', size)}
                                    className="peer sr-only"
                                />
                                <span className="flex h-10 items-center justify-center rounded-full border border-slate-200 bg-white text-sm font-medium text-slate-700 shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:border-violet-300 peer-checked:border-violet-600 peer-checked:bg-violet-600 peer-checked:text-white peer-checked:shadow-md peer-checked:shadow-violet-500/30 peer-focus-visible:ring-2 peer-focus-visible:ring-violet-300">
                                    {size}
                                </span>
                            </label>
                        ))}
                    </div>
                    <FieldError key={errorKey} id="company_size-error" message={fieldErrors.company_size} />
                </fieldset>

                {errorMessage ? (
                    <p key={errorKey} className="na-shake text-center text-sm text-destructive" role="alert">
                        {errorMessage}
                    </p>
                ) : null}

                <Magnetic className="na-up mt-1" style={delay(900)}>
                    <Button type="submit" disabled={isSubmitting || isSigningOut} className={authCls.primaryBtn}>
                        {isSubmitting ? (
                            <>
                                <Loader2 className="mr-2 h-5 w-5 animate-spin" /> Saving...
                            </>
                        ) : (
                            <>
                                Finish
                                <ArrowRight className="ml-2 h-5 w-5 transition-transform duration-300 group-hover:translate-x-1.5" />
                            </>
                        )}
                    </Button>
                </Magnetic>

                <p className="na-up text-center text-sm text-slate-600" style={delay(975)}>
                    Not {firstName || 'you'}?{' '}
                    <button
                        type="button"
                        onClick={signOut}
                        disabled={isSubmitting || isSigningOut}
                        className="font-semibold text-violet-700 underline-offset-4 transition-colors hover:text-violet-900 hover:underline disabled:opacity-50"
                    >
                        {isSigningOut ? 'Signing out...' : 'Sign out'}
                    </button>
                </p>
            </form>
        </AuthShell>
    );
}

/**
 * Second step of sign-up. AppLayout sends any signed-in user whose profile isn't complete here.
 * Saving it makes them the owner of their company, so it hands them to My Team to add their
 * colleagues (optional); a later visit by a completed user goes to the dashboard.
 */
export default function CompleteProfile() {
    const { user, setUser, isOrganizationOwner } = useAppContext();
    const [isGuest, setIsGuest] = useState(false);
    const [justCompleted, setJustCompleted] = useState(false);

    // On a hard refresh the context is empty, so load the session first
    useEffect(() => {
        if (user) return undefined;

        let ignore = false;

        fetch('/api/session', { credentials: 'include', headers: JSON_HEADERS })
            .then((response) => (response.ok ? response.json() : null))
            .then((payload) => {
                if (ignore) return;
                if (payload?.user) setUser(payload.user);
                else setIsGuest(true);
            })
            .catch(() => !ignore && setIsGuest(true));

        return () => {
            ignore = true;
        };
    }, [user, setUser]);

    if (isGuest) return <Navigate to="/login" replace />;
    if (!user) return <Preloader message="Loading..." />;
    if (user.profile_completed_at) {
        return justCompleted && isOrganizationOwner ? (
            <Navigate to="/team" replace state={{ welcome: true }} />
        ) : (
            <Navigate to="/dashboard" replace />
        );
    }

    return (
        <main className="flex min-h-screen items-center justify-center bg-background text-foreground">
            <ProfileForm user={user} onCompleted={() => setJustCompleted(true)} />
        </main>
    );
}
