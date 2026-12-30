import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { ArrowRight, Building2, Eye, EyeOff, KeyRound, Loader2, Lock, Mail, User } from 'lucide-react';
import { toast } from 'sonner';

import { AuthShell, CheckMark, FieldError, LogoMark, Magnetic, authCls, delay } from '@/components/auth-shell';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useAppContext } from '@/context/AppContext';

const LOGIN_PATH = '/login';
const MIN_PASSWORD = 8; // matches Password::defaults() on the server

const EMPTY_FORM = { name: '', email: '', company_name: '', password: '', password_confirmation: '' };

const STRENGTH_LABELS = ['', 'Weak', 'Fair', 'Good', 'Strong'];

/** 0 = empty or too short, then 1..4 as the password mixes in more character kinds */
function passwordStrength(password) {
    if (password.length < MIN_PASSWORD) return 0;

    return 1 + [/[a-z]/.test(password) && /[A-Z]/.test(password), /\d/.test(password), /[^A-Za-z0-9]/.test(password)].filter(Boolean).length;
}

export function RegisterForm() {
    const navigate = useNavigate();
    const { setUser } = useAppContext();
    const [form, setForm] = useState(EMPTY_FORM);
    const [fieldErrors, setFieldErrors] = useState({});
    const [errorMessage, setErrorMessage] = useState('');
    const [errorKey, setErrorKey] = useState(0);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [showPassword, setShowPassword] = useState(false);
    const [focused, setFocused] = useState('');
    const [leaving, setLeaving] = useState(false);

    const nameOk = form.name.trim().length > 0;
    const emailOk = /^\S+@\S+\.\S+$/.test(form.email);
    const companyOk = form.company_name.trim().length > 0;
    const confirmOk = form.password.length >= MIN_PASSWORD && form.password === form.password_confirmation;
    const strength = passwordStrength(form.password);

    // Form completeness (0 to 1) drives the illustration on the left
    const progress =
        (nameOk ? 0.2 : 0) +
        (emailOk ? 0.2 : Math.min(form.email.length, 6) / 30) +
        (companyOk ? 0.2 : 0) +
        Math.min(form.password.length, MIN_PASSWORD) / (MIN_PASSWORD * 5) +
        (confirmOk ? 0.2 : 0);

    const shake = () => setErrorKey((k) => k + 1);

    const handleChange = (event) => {
        const { id, value } = event.target;

        setForm((previous) => ({ ...previous, [id]: value }));
        setFieldErrors((previous) => (previous[id] ? { ...previous, [id]: undefined } : previous));
    };

    const handleSubmit = async (event) => {
        event.preventDefault();
        setErrorMessage('');

        if (form.password !== form.password_confirmation) {
            setFieldErrors({ password_confirmation: 'Passwords do not match.' });
            shake();
            return;
        }

        setFieldErrors({});
        setIsSubmitting(true);

        try {
            await fetch('/sanctum/csrf-cookie', {
                credentials: 'include',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            let response = await fetch('/api/register', {
                method: 'POST',
                credentials: 'include',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify(form),
            });

            if (response.status === 419) {
                await fetch('/sanctum/csrf-cookie', {
                    credentials: 'include',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
                response = await fetch('/api/register', {
                    method: 'POST',
                    credentials: 'include',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify(form),
                });
            }

            const payload = await response.json().catch(() => null);

            if (!response.ok) {
                // 422: show each message under its field; anything else (429, 500) goes in the banner
                const errors = response.status === 422 ? payload?.errors : null;

                if (errors) {
                    setFieldErrors(Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages?.[0]])));
                } else {
                    setErrorMessage(payload?.message || 'Unable to create your account. Please try again.');
                }

                shake();
                return;
            }

            setLeaving(true);
            await new Promise((resolve) => setTimeout(resolve, 550));

            if (payload?.user) {
                setUser(payload.user);
            }

            // One more step: the app holds new accounts on /complete-profile until it's saved
            toast.success(
                payload?.login_details_emailed
                    ? `Account created. We've emailed your login details to ${form.email}. Just a few more details.`
                    : 'Account created. Just a few more details.',
            );
            navigate('/complete-profile', { replace: true });
        } catch {
            setErrorMessage('Unable to reach the server. Please try again.');
            shake();
        } finally {
            setIsSubmitting(false);
        }
    };

    const fieldProps = (id) => ({
        id,
        value: form[id],
        onChange: handleChange,
        'aria-invalid': fieldErrors[id] ? true : undefined,
        'aria-describedby': fieldErrors[id] ? `${id}-error` : undefined,
    });

    return (
        <AuthShell
            title="Get"
            highlight="Started!"
            tagline={
                <>
                    Create an account to start managing
                    <br />
                    your inventory and business.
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
                        <LogoMark className="h-14 w-14" pulse={isSubmitting} />
                    </div>
                    <h2 className="na-up mt-3 text-3xl font-extrabold leading-tight tracking-tight text-[#0f0a2e]" style={delay(450)}>
                        Create Account
                    </h2>
                    <p className="na-up mt-2 text-base text-slate-700" style={delay(550)}>Step 1 of 2 · Your account</p>
                </div>

                <div className="na-up mt-1" style={delay(600)}>
                    <div className="group relative">
                        <User className={authCls.icon} />
                        <Input
                            {...fieldProps('name')}
                            type="text"
                            placeholder="Full name"
                            autoComplete="name"
                            maxLength={100}
                            className={`${authCls.input} pl-12`}
                            required
                        />
                        {nameOk && !fieldErrors.name && <CheckMark />}
                    </div>
                    <FieldError key={errorKey} id="name-error" message={fieldErrors.name} />
                </div>

                <div className="na-up" style={delay(675)}>
                    <div className="group relative">
                        <Mail className={authCls.icon} />
                        <Input
                            {...fieldProps('email')}
                            type="email"
                            placeholder="Email"
                            autoComplete="email"
                            maxLength={255}
                            className={`${authCls.input} pl-12`}
                            required
                        />
                        {emailOk && !fieldErrors.email && <CheckMark />}
                    </div>
                    <FieldError key={errorKey} id="email-error" message={fieldErrors.email} />
                </div>

                {/* A new company makes them its admin; one that is already registered is refused (its admin adds people on My Team) */}
                <div className="na-up" style={delay(750)}>
                    <div className="group relative">
                        <Building2 className={authCls.icon} />
                        <Input
                            {...fieldProps('company_name')}
                            type="text"
                            placeholder="Company name"
                            aria-label="Company name"
                            autoComplete="organization"
                            maxLength={150}
                            className={`${authCls.input} pl-12`}
                            required
                        />
                        {companyOk && !fieldErrors.company_name && <CheckMark />}
                    </div>
                    <FieldError key={errorKey} id="company_name-error" message={fieldErrors.company_name} />
                </div>

                <div className="na-up" style={delay(825)}>
                    <div className="group relative">
                        <Lock className={authCls.icon} />
                        <Input
                            {...fieldProps('password')}
                            type={showPassword ? 'text' : 'password'}
                            placeholder={`Password (min. ${MIN_PASSWORD} characters)`}
                            autoComplete="new-password"
                            minLength={MIN_PASSWORD}
                            className={`${authCls.input} pl-12 pr-12`}
                            required
                        />
                        <button
                            type="button"
                            onClick={() => setShowPassword((v) => !v)}
                            className="absolute right-4 top-1/2 -translate-y-1/2 text-slate-600 transition-all duration-300 hover:scale-125 hover:text-violet-700"
                            aria-label={showPassword ? 'Hide passwords' : 'Show passwords'}
                        >
                            {showPassword ? <EyeOff className="h-5 w-5" /> : <Eye className="h-5 w-5" />}
                        </button>
                    </div>
                    <FieldError key={errorKey} id="password-error" message={fieldErrors.password} />
                </div>

                {/* Strength meter */}
                {form.password ? (
                    <div className="-mt-1 flex items-center gap-3 px-1">
                        <div className="h-1 flex-1 overflow-hidden rounded-full bg-slate-100">
                            <div
                                className="h-full rounded-full bg-gradient-to-r from-violet-400 to-indigo-600 transition-all duration-500"
                                style={{ width: `${(strength / 4) * 100}%` }}
                            />
                        </div>
                        <span className="w-28 text-right text-xs text-slate-500" aria-live="polite">
                            {strength ? STRENGTH_LABELS[strength] : `${MIN_PASSWORD - form.password.length} more character${MIN_PASSWORD - form.password.length === 1 ? '' : 's'}`}
                        </span>
                    </div>
                ) : null}

                <div className="na-up" style={delay(900)}>
                    <div className="group relative">
                        <KeyRound className={authCls.icon} />
                        <Input
                            {...fieldProps('password_confirmation')}
                            type={showPassword ? 'text' : 'password'}
                            placeholder="Confirm password"
                            autoComplete="new-password"
                            className={`${authCls.input} pl-12`}
                            required
                        />
                        {confirmOk && <CheckMark />}
                    </div>
                    <FieldError key={errorKey} id="password_confirmation-error" message={fieldErrors.password_confirmation} />
                </div>

                {errorMessage ? (
                    <p key={errorKey} className="na-shake text-center text-sm text-destructive" role="alert">
                        {errorMessage}
                    </p>
                ) : null}

                <Magnetic className="na-up mt-1" style={delay(975)}>
                    <Button type="submit" disabled={isSubmitting} className={authCls.primaryBtn}>
                        {isSubmitting ? (
                            <>
                                <Loader2 className="mr-2 h-5 w-5 animate-spin" /> Creating account...
                            </>
                        ) : (
                            <>
                                Create Account
                                <ArrowRight className="ml-2 h-5 w-5 transition-transform duration-300 group-hover:translate-x-1.5" />
                            </>
                        )}
                    </Button>
                </Magnetic>

                <p className="na-up text-center text-sm text-slate-600" style={delay(1050)}>
                    Already have an account?{' '}
                    <button
                        type="button"
                        onClick={() => navigate(LOGIN_PATH)}
                        disabled={isSubmitting}
                        className="font-semibold text-violet-700 underline-offset-4 transition-colors hover:text-violet-900 hover:underline disabled:opacity-50"
                    >
                        Sign in
                    </button>
                </p>

                <p className="na-up -mt-2 text-center text-sm" style={delay(1100)}>
                    <a href="/" className="font-medium text-slate-500 underline-offset-4 transition-colors hover:text-violet-700 hover:underline">
                        ← Back to home
                    </a>
                </p>
            </form>
        </AuthShell>
    );
}
