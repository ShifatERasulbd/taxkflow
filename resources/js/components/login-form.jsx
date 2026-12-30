import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { ArrowRight, Eye, EyeOff, Loader2, Lock, Mail, Sparkles, UserPlus } from 'lucide-react';

import { AuthShell, CheckMark, LogoMark, Magnetic, authCls, delay } from '@/components/auth-shell';
import { BrandName } from '@/components/brand';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useAppContext } from '@/context/AppContext';

// From .env (VITE_DEMO_*), so no password is kept in the code. The built page still shows them to everyone.
const DEMO_CREDENTIALS = {
    email: import.meta.env.VITE_DEMO_EMAIL ?? '',
    password: import.meta.env.VITE_DEMO_PASSWORD ?? '',
};
const REGISTER_PATH = '/register';

export function LoginForm() {
    const navigate = useNavigate();
    const { setUser } = useAppContext();
    const [form, setForm] = useState({ email: '', password: '' });
    const [errorMessage, setErrorMessage] = useState('');
    const [errorKey, setErrorKey] = useState(0);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [showPassword, setShowPassword] = useState(false);
    const [focused, setFocused] = useState('');
    const [leaving, setLeaving] = useState(false);

    // Form completeness (0 to 1) drives the chart bars on the left
    const emailOk = /^\S+@\S+\.\S+$/.test(form.email);
    const progress = (emailOk ? 0.5 : Math.min(form.email.length, 6) / 12) + Math.min(form.password.length, 8) / 16;

    const fail = (message) => {
        setErrorMessage(message);
        setErrorKey((k) => k + 1);
    };

    const handleChange = (event) => {
        const { id, value } = event.target;

        setForm((previous) => ({
            ...previous,
            [id]: value,
        }));
    };

    // Demo: fills the fields only, the user still presses Login
    const fillDemo = () => {
        setForm({ ...DEMO_CREDENTIALS });
        setErrorMessage('');
    };

    const handleSubmit = async (event) => {
        event.preventDefault();
        setErrorMessage('');
        setIsSubmitting(true);

        try {
            await fetch('/sanctum/csrf-cookie', {
                cache: 'no-store',
                credentials: 'include',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            let response = await fetch('/api/login', {
                method: 'POST',
                cache: 'no-store',
                credentials: 'include',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify(form),
            });

            // A stale/live proxy session can return 419 once. Refresh the CSRF cookie and retry once.
            if (response.status === 419) {
                await fetch('/sanctum/csrf-cookie', {
                    cache: 'no-store',
                    credentials: 'include',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
                response = await fetch('/api/login', {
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

            if (!response.ok) {
                const payload = await response.json().catch(() => null);
                fail(payload?.message || 'Unable to login. Please check your credentials.');
                return;
            }

            const userResponse = await fetch('/api/user', {
                credentials: 'include',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (userResponse.ok) {
                const userPayload = await userResponse.json();
                setUser(userPayload);
            }

            setLeaving(true);
            await new Promise((resolve) => setTimeout(resolve, 550));
            navigate('/dashboard');
        } catch {
            fail('Unable to reach the server. Please try again.');
        } finally {
            setIsSubmitting(false);
        }
    };

    return (
        <AuthShell
            title="Welcome"
            highlight="Back!"
            tagline={
                <>
                    Sign in to continue managing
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
                className="grid gap-5"
                onSubmit={handleSubmit}
                onFocus={(e) => setFocused(e.target.id)}
                onBlur={() => setFocused('')}
            >
                <div className="flex flex-col items-center text-center">
                    <div className="na-up" style={delay(350)}>
                        <LogoMark className="h-16 w-16" pulse={isSubmitting} />
                    </div>
                    <h2 className="na-up mt-3 text-3xl leading-tight" style={delay(450)}>
                        <BrandName className="text-3xl font-extrabold" />
                    </h2>
                    <p className="na-up mt-3 text-base text-slate-700" style={delay(550)}>Sign in to your account</p>
                </div>

                <div className="na-up group relative mt-2" style={delay(650)}>
                    <Mail className={authCls.icon} />
                    <Input
                        id="email"
                        type="email"
                        placeholder="Email"
                        autoComplete="email"
                        value={form.email}
                        onChange={handleChange}
                        className={`${authCls.input} pl-12`}
                        required
                    />
                    {emailOk && <CheckMark />}
                </div>

                <div className="na-up group relative" style={delay(750)}>
                    <Lock className={authCls.icon} />
                    <Input
                        id="password"
                        type={showPassword ? 'text' : 'password'}
                        placeholder="Password"
                        autoComplete="current-password"
                        value={form.password}
                        onChange={handleChange}
                        className={`${authCls.input} pl-12 pr-12`}
                        required
                    />
                    <button
                        type="button"
                        onClick={() => setShowPassword((v) => !v)}
                        className="absolute right-4 top-1/2 -translate-y-1/2 text-slate-600 transition-all duration-300 hover:scale-125 hover:text-violet-700"
                        aria-label={showPassword ? 'Hide password' : 'Show password'}
                    >
                        {showPassword ? <EyeOff className="h-5 w-5" /> : <Eye className="h-5 w-5" />}
                    </button>
                </div>

                {/* Strength meter */}
                <div className="-mt-2 h-1 overflow-hidden rounded-full bg-slate-100">
                    <div
                        className="h-full rounded-full bg-gradient-to-r from-violet-400 to-indigo-600 transition-all duration-500"
                        style={{ width: `${Math.min(progress, 1) * 100}%` }}
                    />
                </div>

                {errorMessage ? (
                    <p key={errorKey} className="na-shake text-center text-sm text-destructive" role="alert">
                        {errorMessage}
                    </p>
                ) : null}

                <Magnetic className="na-up" style={delay(850)}>
                    <Button type="submit" disabled={isSubmitting} className={authCls.primaryBtn}>
                        {isSubmitting ? (
                            <>
                                <Loader2 className="mr-2 h-5 w-5 animate-spin" /> Logging in...
                            </>
                        ) : (
                            <>
                                Login
                                <ArrowRight className="ml-2 h-5 w-5 transition-transform duration-300 group-hover:translate-x-1.5" />
                            </>
                        )}
                    </Button>
                </Magnetic>

                {/* Register (the Demo button stays off: its admin@gmail.com account no longer exists) */}
                <div className="na-up flex items-center gap-3" style={delay(950)}>
                    {/* <Button type="button" variant="outline" className={authCls.secondaryBtn} onClick={fillDemo} disabled={isSubmitting}>
                        <Sparkles className="mr-2 h-4 w-4" />
                        Demo
                    </Button> */}
                    <Button
                        type="button"
                        variant="outline"
                        className={authCls.secondaryBtn}
                        onClick={() => navigate(REGISTER_PATH)}
                        disabled={isSubmitting}
                    >
                        <UserPlus className="mr-2 h-4 w-4" />
                        Register
                    </Button>
                </div>

                <p className="na-up text-center text-sm" style={delay(1025)}>
                    <a href="/" className="font-medium text-slate-500 underline-offset-4 transition-colors hover:text-violet-700 hover:underline">
                        ← Back to home
                    </a>
                </p>
            </form>
        </AuthShell>
    );
}
