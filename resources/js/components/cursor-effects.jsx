import { useEffect, useRef } from 'react';

// App-wide cursor effects: a dot on the pointer, a ring that trails it (and grows over
// clickable things), a spark trail while moving, and a ripple on every click.
// Mounted once in App.jsx so the login page and every module share it.

const css = `
@keyframes na-spark { from { opacity: .9; transform: translate(-50%,-50%) scale(1); } to { opacity: 0; transform: translate(calc(-50% + var(--dx)), calc(-50% + var(--dy))) scale(0); } }
@keyframes na-ripple { from { opacity: .55; transform: translate(-50%,-50%) scale(0); } to { opacity: 0; transform: translate(-50%,-50%) scale(1); } }
.na-spark { position: absolute; width: 8px; height: 8px; border-radius: 9999px; background: radial-gradient(circle, #a78bfa, #7c3aed); box-shadow: 0 0 10px rgba(124,58,237,.6); animation: na-spark .9s ease-out forwards; }
.na-ripple { position: absolute; width: 220px; height: 220px; border-radius: 9999px; border: 2px solid rgba(124,58,237,.6); background: radial-gradient(circle, rgba(167,139,250,.25), transparent 70%); animation: na-ripple .8s ease-out forwards; }
@media (prefers-reduced-motion: reduce) { .na-spark, .na-ripple { display: none; } }
`;

// The ring swells over anything you can click or type into
const HOT = [
    'a',
    'button',
    'input',
    'select',
    'textarea',
    'summary',
    '[role="button"]',
    '[role="checkbox"]',
    '[role="combobox"]',
    '[role="menuitem"]',
    '[role="option"]',
    '[role="switch"]',
    '[role="tab"]',
].join(', ');

// Above dialogs, dropdowns, the page tour and toasts
const LAYER = 'pointer-events-none fixed z-[2147483647] print:hidden';

export function CursorEffects() {
    const fxRef = useRef(null);
    const dotRef = useRef(null);
    const ringRef = useRef(null);

    useEffect(() => {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return undefined;

        const t = { x: 0, y: 0 };
        const r = { x: 0, y: 0 };
        let last = { x: 0, y: 0 };
        let hot = false;
        let visible = false;
        let raf = 0;

        const show = (on) => {
            visible = on;
            if (dotRef.current) dotRef.current.style.opacity = on ? '1' : '0';
            if (ringRef.current) ringRef.current.style.opacity = on ? '1' : '0';
        };

        const spawn = (cls, x, y, vars = {}) => {
            const host = fxRef.current;
            if (!host) return;
            const el = document.createElement('span');
            el.className = cls;
            el.style.left = `${x}px`;
            el.style.top = `${y}px`;
            Object.entries(vars).forEach(([k, v]) => el.style.setProperty(k, v));
            el.addEventListener('animationend', () => el.remove());
            host.appendChild(el);
        };

        // Runs only while the ring is still catching up, then goes idle
        const tick = () => {
            r.x += (t.x - r.x) * 0.18;
            r.y += (t.y - r.y) * 0.18;
            const settled = Math.abs(t.x - r.x) + Math.abs(t.y - r.y) < 0.2;
            if (settled) {
                r.x = t.x;
                r.y = t.y;
            }

            if (dotRef.current) dotRef.current.style.transform = `translate3d(${t.x}px,${t.y}px,0) translate(-50%,-50%)`;
            if (ringRef.current) {
                ringRef.current.style.transform = `translate3d(${r.x}px,${r.y}px,0) translate(-50%,-50%) scale(${hot ? 1.9 : 1})`;
                ringRef.current.style.background = hot ? 'rgba(139,92,246,0.12)' : 'transparent';
            }

            raf = settled ? 0 : requestAnimationFrame(tick);
        };

        const onMove = (e) => {
            t.x = e.clientX;
            t.y = e.clientY;
            hot = !!e.target.closest?.(HOT);

            // Coming back into the window: start the ring on the pointer, not where it left
            if (!visible) {
                r.x = t.x;
                r.y = t.y;
                last = { x: t.x, y: t.y };
                show(true);
            }

            if (Math.hypot(t.x - last.x, t.y - last.y) > 22) {
                last = { x: t.x, y: t.y };
                spawn('na-spark', t.x, t.y, {
                    '--dx': `${(Math.random() - 0.5) * 60}px`,
                    '--dy': `${Math.random() * 45 + 10}px`,
                });
            }

            if (!raf) raf = requestAnimationFrame(tick);
        };
        const onDown = (e) => spawn('na-ripple', e.clientX, e.clientY);
        const onLeave = () => show(false);

        window.addEventListener('mousemove', onMove, { passive: true });
        window.addEventListener('mousedown', onDown, { passive: true });
        document.addEventListener('mouseleave', onLeave);
        window.addEventListener('blur', onLeave);

        return () => {
            cancelAnimationFrame(raf);
            window.removeEventListener('mousemove', onMove);
            window.removeEventListener('mousedown', onDown);
            document.removeEventListener('mouseleave', onLeave);
            window.removeEventListener('blur', onLeave);
        };
    }, []);

    return (
        <>
            <style>{css}</style>
            <div ref={fxRef} aria-hidden="true" className={`${LAYER} inset-0 overflow-hidden`} />
            <div
                ref={ringRef}
                aria-hidden="true"
                className={`${LAYER} left-0 top-0 hidden h-9 w-9 rounded-full border-2 border-violet-500/60 opacity-0 transition-[opacity,background] duration-300 [@media(pointer:fine)]:block`}
            />
            <div
                ref={dotRef}
                aria-hidden="true"
                className={`${LAYER} left-0 top-0 hidden h-2 w-2 rounded-full bg-violet-600 opacity-0 [@media(pointer:fine)]:block`}
            />
        </>
    );
}
