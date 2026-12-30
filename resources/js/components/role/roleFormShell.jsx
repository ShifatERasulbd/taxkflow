// Re-export the shared helpers so the role module keeps the exact same field styling.
export { FieldLabel, IconInputWrap, pillInput, cancelBtn, primaryBtn } from '@/components/task/FormFields';

function RoleIllustration({ className = '' }) {
    return (
        <svg viewBox="0 0 120 120" className={className} fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
            {/* lock pin */}
            <circle cx="60" cy="16" r="11" fill="#2563EB" />
            <rect x="55.5" y="15" width="9" height="7" rx="1.5" fill="#fff" />
            <path d="M57.5 15v-2.5a2.5 2.5 0 0 1 5 0V15" stroke="#fff" strokeWidth="1.8" strokeLinecap="round" />

            {/* main card */}
            <rect x="22" y="34" width="76" height="68" rx="8" fill="#DBEAFE" />
            <path d="M22 42a8 8 0 0 1 8-8h60a8 8 0 0 1 8 8v2H22v-2z" fill="#3B82F6" />

            {/* shield + permission lines */}
            <path d="M42 52l12 4.5v9c0 8-5.200 13.500-12 16-6.800-2.500-12-8-12-16v-9L42 52z" fill="#93C5FD" />
            <path d="M37 66.5l3.5 3.5 6.5-7" stroke="#fff" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" />
            <rect x="60" y="56" width="30" height="5" rx="2.500" fill="#93C5FD" />
            <rect x="60" y="67" width="30" height="5" rx="2.500" fill="#93C5FD" />
            <rect x="60" y="78" width="20" height="5" rx="2.500" fill="#93C5FD" />

            {/* side boxes (tan, matches the user illustration) */}
            <rect x="4" y="82" width="26" height="22" rx="3" fill="#E0B07A" />
            <rect x="4" y="82" width="26" height="6" rx="3" fill="#C98F4E" />
            <circle cx="17" cy="94" r="3.500" fill="#fff" fillOpacity=".85" />
            <path d="M11 102c.8-3.200 3-4.800 6-4.800s5.200 1.600 6 4.800" fill="#fff" fillOpacity=".85" />

            <rect x="90" y="80" width="26" height="24" rx="3" fill="#E0B07A" />
            <rect x="90" y="80" width="26" height="6" rx="3" fill="#C98F4E" />
            <rect x="101" y="80" width="4" height="24" fill="#C98F4E" />
        </svg>
    );
}

export function RoleFormShell({ title, description, children, illustration }) {
    return (
        <div className="grid gap-6 lg:grid-cols-[320px_1fr]">
            {/* Left panel */}
            <aside className="flex flex-col justify-center rounded-2xl border bg-card p-8 shadow-sm">
                {illustration || <RoleIllustration className="mb-6 h-28 w-28" />}
                <h2 className="text-xl font-semibold">{title}</h2>
                {description && <p className="mt-2 text-sm leading-relaxed text-muted-foreground">{description}</p>}
            </aside>

            {/* Right panel */}
            <div className="rounded-2xl border bg-card p-6 shadow-sm md:p-8">{children}</div>
        </div>
    );
}

export default RoleFormShell;
