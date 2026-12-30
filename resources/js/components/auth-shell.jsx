import { useEffect, useRef } from 'react';
import { Box, Package, ShieldCheck, TrendingUp, Zap } from 'lucide-react';
import { BrandMark, BrandName } from '@/components/brand';

const css = `
:root { --mx: 0; --my: 0; }
@keyframes na-fade-up { from { opacity: 0; transform: translateY(24px); } to { opacity: 1; transform: none; } }
@keyframes na-fade-in { from { opacity: 0; } to { opacity: 1; } }
@keyframes na-float { 0%,100% { transform: translateY(0) rotate(0deg); } 50% { transform: translateY(-14px) rotate(2deg); } }
@keyframes na-float-slow { 0%,100% { transform: translateY(0); } 50% { transform: translateY(-8px); } }
@keyframes na-bar-in { from { transform: scaleY(0); } to { transform: scaleY(1); } }
@keyframes na-blob { 0%,100% { transform: translate(0,0) scale(1); } 50% { transform: translate(30px,-24px) scale(1.08); } }
@keyframes na-shake { 0%,100% { transform: translateX(0); } 20% { transform: translateX(-10px); } 40% { transform: translateX(9px); } 60% { transform: translateX(-6px); } 80% { transform: translateX(4px); } }
@keyframes na-shimmer { from { transform: translateX(-120%) skewX(-20deg); } to { transform: translateX(260%) skewX(-20deg); } }
@keyframes na-ring { 0% { box-shadow: 0 0 0 0 rgba(124,58,237,.45); } 100% { box-shadow: 0 0 0 18px rgba(124,58,237,0); } }
@keyframes na-leave { to { opacity: 0; transform: scale(.92) translateY(-16px); } }
@keyframes na-draw { from { stroke-dashoffset: 40; } to { stroke-dashoffset: 0; } }

.na-up { opacity: 0; animation: na-fade-up .8s cubic-bezier(.2,.8,.2,1) forwards; }
.na-in { opacity: 0; animation: na-fade-in 1s ease forwards; }
.na-float { animation: na-float 6s ease-in-out infinite; }
.na-float-slow { animation: na-float-slow 5s ease-in-out infinite; }
.na-blob { animation: na-blob 14s ease-in-out infinite; }
.na-bar { transform-origin: bottom; animation: na-bar-in .9s cubic-bezier(.2,.8,.2,1) both; transition: height .6s cubic-bezier(.2,.8,.2,1); }
.na-shake { animation: na-shake .5s ease; }
.na-ring { animation: na-ring 1.8s ease-out infinite; }
.na-leave { animation: na-leave .55s ease forwards; }
.na-btn::after { content: ''; position: absolute; inset: 0; width: 40%; background: linear-gradient(90deg, transparent, rgba(255,255,255,.35), transparent); transform: translateX(-120%) skewX(-20deg); }
.na-btn:hover::after { animation: na-shimmer .9s ease; }

@media (prefers-reduced-motion: reduce) {
  .na-up, .na-in, .na-float, .na-float-slow, .na-blob, .na-bar, .na-shake, .na-ring, .na-leave { animation: none !important; opacity: 1 !important; transform: none; }
}
`;

/** Layer that drifts with the cursor; deeper layers move more */
const par = (d) => ({
    transform: `translate3d(calc(var(--mx) * ${d}px), calc(var(--my) * ${d}px), 0)`,
});

export const delay = (ms) => ({ animationDelay: `${ms}ms` });

/** Shared class names for the guest forms */
export const authCls = {
    icon: 'pointer-events-none absolute left-4 top-1/2 h-5 w-5 -translate-y-1/2 text-slate-500 transition-all duration-300 group-focus-within:scale-110 group-focus-within:text-violet-600',
    input: 'h-12 rounded-full border-slate-200 bg-white text-base shadow-sm transition-all duration-300 hover:border-violet-300 focus-visible:-translate-y-0.5 focus-visible:border-violet-400 focus-visible:shadow-lg focus-visible:shadow-violet-500/15 focus-visible:ring-violet-300/50',
    primaryBtn: 'na-btn group relative h-12 w-full overflow-hidden rounded-full bg-gradient-to-r from-violet-600 via-violet-700 to-indigo-800 text-base font-medium text-white shadow-lg shadow-violet-600/30 transition-all duration-300 hover:shadow-xl hover:shadow-violet-600/40 active:scale-[0.98] hover:from-violet-700 hover:to-indigo-900',
    secondaryBtn: 'h-11 flex-1 rounded-full border-violet-200 bg-white text-sm font-medium text-violet-700 shadow-sm transition-all duration-300 hover:-translate-y-0.5 hover:border-violet-400 hover:bg-violet-50 hover:text-violet-800 active:scale-[0.98]',
};

/** The TaxkFlow mark (components/brand.jsx); pulse: a ring goes out from it, e.g. while signing in */
export function LogoMark({ className = 'h-12 w-12', pulse = false }) {
    return (
        <div
            className={`flex shrink-0 rounded-[28%] shadow-lg shadow-violet-500/30 transition-transform duration-300 hover:rotate-6 hover:scale-110 ${pulse ? 'na-ring' : ''} ${className}`}
        >
            <BrandMark className="size-full" />
        </div>
    );
}

/** Green tick that draws itself in, pinned to the right edge of an input */
export function CheckMark() {
    return (
        <svg className="absolute right-4 top-1/2 h-5 w-5 -translate-y-1/2 text-emerald-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="3" strokeLinecap="round" strokeLinejoin="round">
            <path d="M5 12l5 5L20 7" strokeDasharray="40" style={{ animation: 'na-draw .4s ease forwards' }} />
        </svg>
    );
}

/** Message under a field; the page re-keys it on each failed submit so the shake replays */
export function FieldError({ id, message }) {
    if (!message) return null;

    return (
        <p id={id} className="na-shake px-4 pt-1.5 text-xs text-destructive" role="alert">
            {message}
        </p>
    );
}

/** Wraps a button so it leans toward the cursor */
export function Magnetic({ className = '', style, children }) {
    const ref = useRef(null);

    const magnet = (e) => {
        const el = ref.current;
        if (!el) return;
        const r = e.currentTarget.getBoundingClientRect();
        const x = e.clientX - (r.left + r.width / 2);
        const y = e.clientY - (r.top + r.height / 2);
        el.style.transform = `translate(${x * 0.12}px, ${y * 0.35}px)`;
    };
    const unmagnet = () => {
        if (ref.current) ref.current.style.transform = '';
    };

    return (
        <div className={className} style={style} onMouseMove={magnet} onMouseLeave={unmagnet}>
            <div ref={ref} className="transition-transform duration-200 ease-out">
                {children}
            </div>
        </div>
    );
}

function CartonBox({ className = '' }) {
    return <Package className={`text-amber-700 drop-shadow-xl ${className}`} fill="#fcd9a0" strokeWidth={1.1} />;
}

const features = [
    { icon: ShieldCheck, label: 'Secure Access' },
    { icon: Zap, label: 'Fast & Reliable' },
    { icon: TrendingUp, label: 'Better Inventory Control' },
];

const CARTONS = [
    { cls: 'bottom-24 left-24 h-28 w-28', depth: 20, t: 0 },
    { cls: 'bottom-14 left-4 h-28 w-28', depth: 16, t: 1.2 },
    { cls: 'bottom-10 left-36 h-28 w-28', depth: 24, t: 2.4 },
    { cls: 'bottom-16 left-56 h-24 w-24', depth: 18, t: 3.6 },
];

const BARS = [28, 44, 60, 82, 108];

/**
 * Frame shared by the guest pages (login, register): the animated illustration panel on the
 * left and the tilting form card on the right. The page renders its <form> as children and
 * passes the state that drives the illustration.
 *
 * @param {string} title      first word(s) of the big heading
 * @param {string} highlight  gradient word that follows the title
 * @param {node}   tagline    line under the heading
 * @param {number} progress   0..1 form completeness; grows the chart bars and underline
 * @param {string} focused    id of the focused field; "email" speeds the cartons, "password*" spins the cube
 * @param {bool}   busy       a request is in flight
 * @param {bool}   leaving    plays the exit animation
 */
export function AuthShell({ title, highlight, tagline, progress = 0, focused = '', busy = false, leaving = false, children }) {
    const rootRef = useRef(null);
    const tiltRef = useRef(null);
    const cartonRefs = useRef([]);

    // Page-only cursor reactions: parallax vars, spotlight, carton repulsion.
    // The dot, ring, trail and click ripple come from the app-wide <CursorEffects />.
    useEffect(() => {
        const root = rootRef.current;
        if (!root || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return undefined;

        const t = { x: window.innerWidth / 2, y: window.innerHeight / 2 };
        const c = { ...t };
        const offs = CARTONS.map(() => ({ x: 0, y: 0 }));
        let raf;

        const onMove = (e) => {
            t.x = e.clientX;
            t.y = e.clientY;
        };

        const tick = () => {
            c.x += (t.x - c.x) * 0.08;
            c.y += (t.y - c.y) * 0.08;

            root.style.setProperty('--mx', ((c.x / window.innerWidth - 0.5) * 2).toFixed(3));
            root.style.setProperty('--my', ((c.y / window.innerHeight - 0.5) * 2).toFixed(3));
            root.style.setProperty('--px', `${c.x}px`);
            root.style.setProperty('--py', `${c.y}px`);

            // Cartons shy away from the cursor
            cartonRefs.current.forEach((el, i) => {
                if (!el || !el.firstChild) return;
                const rc = el.getBoundingClientRect();
                const dx = rc.left + rc.width / 2 - t.x;
                const dy = rc.top + rc.height / 2 - t.y;
                const d = Math.hypot(dx, dy) || 1;
                const f = Math.max(0, 1 - d / 240);
                const o = offs[i];
                o.x += ((dx / d) * f * 46 - o.x) * 0.12;
                o.y += ((dy / d) * f * 46 - o.y) * 0.12;
                el.firstChild.style.transform = `translate3d(${o.x}px,${o.y}px,0) rotate(${o.x * 0.5}deg)`;
            });

            raf = requestAnimationFrame(tick);
        };

        window.addEventListener('mousemove', onMove, { passive: true });
        raf = requestAnimationFrame(tick);

        return () => {
            cancelAnimationFrame(raf);
            window.removeEventListener('mousemove', onMove);
        };
    }, []);

    const tilt = (e) => {
        const el = tiltRef.current;
        if (!el) return;
        const r = el.getBoundingClientRect();
        const x = (e.clientX - r.left) / r.width - 0.5;
        const y = (e.clientY - r.top) / r.height - 0.5;
        el.style.transform = `perspective(900px) rotateY(${x * 7}deg) rotateX(${-y * 7}deg)`;
    };
    const untilt = () => {
        if (tiltRef.current) tiltRef.current.style.transform = 'perspective(900px) rotateX(0) rotateY(0)';
    };

    const fill = Math.min(progress, 1);

    return (
        <div
            ref={rootRef}
            className={`grid min-h-screen w-full overflow-hidden bg-white lg:grid-cols-2 ${leaving ? 'na-leave' : ''}`}
        >
            <style>{css}</style>

            {/* ================= LEFT PANEL ================= */}
            <div className="relative hidden overflow-hidden bg-gradient-to-br from-violet-50 via-violet-100 to-violet-200 lg:flex lg:flex-col lg:justify-between lg:px-14 lg:py-12">
                {/* Cursor spotlight */}
                <div
                    className="pointer-events-none absolute inset-0"
                    style={{ background: 'radial-gradient(460px circle at var(--px, 30%) var(--py, 40%), rgba(139,92,246,0.18), transparent 70%)' }}
                />

                {/* Warehouse shelves */}
                <div className="na-in pointer-events-none absolute inset-0" style={delay(300)}>
                    <div
                        className="absolute -right-24 top-[18%] h-[70%] w-[75%] opacity-60 blur-[2px]"
                        style={{
                            ...par(-10),
                            clipPath: 'ellipse(100% 100% at 100% 60%)',
                            backgroundImage:
                                'repeating-linear-gradient(0deg, rgba(139,92,246,0.35) 0px, rgba(139,92,246,0.35) 6px, transparent 6px, transparent 70px), repeating-linear-gradient(90deg, rgba(167,139,250,0.35) 0px, rgba(167,139,250,0.35) 40px, rgba(221,214,254,0.5) 40px, rgba(221,214,254,0.5) 56px)',
                        }}
                    />
                </div>
                <div className="na-blob pointer-events-none absolute -right-40 -top-40 h-[34rem] w-[34rem] rounded-full bg-violet-300/30" />
                <div className="na-blob pointer-events-none absolute -bottom-48 -left-24 h-[30rem] w-[44rem] rounded-[50%] bg-white/40" style={{ animationDelay: '-6s' }} />

                {/* Logo */}
                <div className="na-up relative z-10 flex items-center gap-3">
                    <LogoMark className="h-12 w-12" />
                    <BrandName className="text-2xl" />
                </div>

                {/* Heading */}
                <div className="relative z-10 mt-10">
                    <h1 className="na-up text-6xl font-extrabold tracking-tight text-[#0f0a2e] xl:text-7xl" style={delay(150)}>
                        {title}{' '}
                        <span className="bg-gradient-to-r from-violet-600 via-fuchsia-500 to-violet-600 bg-[length:200%_auto] bg-clip-text text-transparent transition-[background-position] duration-1000 hover:bg-right">
                            {highlight}
                        </span>
                    </h1>
                    <div className="na-up mt-4 h-1 rounded-full bg-violet-600 transition-all duration-700" style={{ ...delay(350), width: `${4 + progress * 8}rem` }} />
                    <p className="na-up mt-6 max-w-md text-xl leading-snug text-slate-600" style={delay(450)}>
                        {tagline}
                    </p>
                </div>

                {/* Illustration */}
                <div className="relative z-10 my-6 flex flex-1 items-center">
                    <div className="relative mx-auto h-72 w-full max-w-xl">
                        {/* Chart card */}
                        <div className="absolute right-4 top-0" style={par(16)}>
                            <div className="na-float-slow h-52 w-80 rounded-2xl border border-white/80 bg-white/60 p-5 shadow-xl shadow-violet-500/10 backdrop-blur-md">
                                <div className="space-y-2">
                                    <div className="h-2 w-20 rounded-full bg-violet-200" />
                                    <div className="h-2 w-28 rounded-full bg-violet-200" />
                                    <div className="h-2 w-16 rounded-full bg-violet-200" />
                                </div>
                                <div className="absolute bottom-5 left-24 flex items-end gap-4">
                                    {BARS.map((h, i) => (
                                        <div
                                            key={i}
                                            className="na-bar w-3.5 rounded-full bg-gradient-to-t from-violet-300 to-violet-600"
                                            style={{ height: h * (0.4 + 0.6 * fill), animationDelay: `${700 + i * 120}ms` }}
                                        />
                                    ))}
                                </div>
                            </div>
                        </div>

                        {/* Cube badge: looks at the cursor, spins on password focus */}
                        <div className="absolute right-0 top-14" style={par(30)}>
                            <div style={{ transform: 'perspective(400px) rotateY(calc(var(--mx) * 28deg)) rotateX(calc(var(--my) * -28deg))' }}>
                                <div className="na-float">
                                    <div
                                        className={`flex h-16 w-16 items-center justify-center rounded-2xl bg-gradient-to-br from-violet-500 to-violet-700 shadow-xl shadow-violet-600/40 transition-transform duration-500 ${focused.startsWith('password') ? 'rotate-[18deg] scale-125' : ''} ${busy ? 'animate-spin' : ''}`}
                                    >
                                        <Box className="h-8 w-8 text-white" strokeWidth={1.75} />
                                    </div>
                                </div>
                            </div>
                        </div>

                        {/* Platform */}
                        <div className="absolute bottom-0 left-0" style={par(6)}>
                            <div className="h-24 w-80 rounded-[2rem] bg-gradient-to-b from-white to-violet-200 shadow-2xl shadow-violet-500/30 [transform:perspective(500px)_rotateX(55deg)]" />
                        </div>

                        {/* Cartons: parallax > repel from cursor > float */}
                        {CARTONS.map((cb, i) => (
                            <div key={i} ref={(el) => { cartonRefs.current[i] = el; }} className={`absolute ${cb.cls}`} style={par(cb.depth)}>
                                <div className="h-full w-full">
                                    <div
                                        className="na-float h-full w-full"
                                        style={{ animationDelay: `${-cb.t}s`, animationDuration: focused === 'email' ? '1.6s' : '6s' }}
                                    >
                                        <CartonBox className="h-full w-full" />
                                    </div>
                                </div>
                            </div>
                        ))}
                    </div>
                </div>

                {/* Features */}
                <div className="relative z-10 flex items-center gap-6 text-sm text-slate-700">
                    {features.map(({ icon: Icon, label }, index) => (
                        <div key={label} className="na-up flex items-center gap-6" style={delay(900 + index * 150)}>
                            {index > 0 && <div className="h-8 w-px bg-violet-300" />}
                            <div className="group flex cursor-default items-center gap-2.5 transition-transform duration-300 hover:-translate-y-1">
                                <Icon className="h-5 w-5 text-violet-600 transition-transform duration-300 group-hover:scale-125 group-hover:rotate-12" />
                                <span>{label}</span>
                            </div>
                        </div>
                    ))}
                </div>
            </div>

            {/* ================= RIGHT PANEL ================= */}
            <div className="relative flex items-center justify-center overflow-hidden bg-gradient-to-br from-white via-slate-50 to-violet-50 px-6 py-12">
                {/* Decorative shapes */}
                <div className="pointer-events-none absolute -right-24 -top-32" style={par(14)}>
                    <div className="na-blob h-96 w-96 rounded-full bg-violet-100/70" />
                </div>
                <div className="pointer-events-none absolute -bottom-40 -right-20" style={par(-12)}>
                    <div className="na-blob h-96 w-96 rounded-full bg-violet-200/50" style={{ animationDelay: '-4s' }} />
                </div>
                <div className="pointer-events-none absolute -bottom-24 right-40" style={par(18)}>
                    <div className="na-blob h-72 w-72 rounded-full bg-violet-100/60" style={{ animationDelay: '-9s' }} />
                </div>
                <div
                    className="pointer-events-none absolute right-10 top-10 h-28 w-28 opacity-70"
                    style={{
                        ...par(-20),
                        backgroundImage: 'radial-gradient(circle, #c4b5fd 2px, transparent 2.5px)',
                        backgroundSize: '14px 14px',
                    }}
                />

                {/* Form card */}
                <div className="na-up relative z-10 w-full max-w-md" style={delay(200)}>
                    <div
                        ref={tiltRef}
                        onMouseMove={tilt}
                        onMouseLeave={untilt}
                        className="rounded-3xl bg-white px-8 py-10 shadow-2xl shadow-violet-500/10 transition-transform duration-200 ease-out sm:px-10"
                    >
                        {children}
                    </div>
                </div>
            </div>
        </div>
    );
}
