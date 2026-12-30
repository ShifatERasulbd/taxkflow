import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

const cancelBtn = 'min-w-24';
const primaryBtn = 'min-w-32 bg-indigo-600 text-white hover:bg-indigo-700';
/** Input padding that leaves room for the IconInputWrap icon */
const pillInput = 'pl-10';

/** Leading icon for a bare <Input> (use TextField when you also want the label and error) */
function IconInputWrap({ icon: Icon, children }) {
    return (
        <div className="relative">
            {Icon && <Icon className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />}
            {children}
        </div>
    );
}

function errorText(error) {
    if (Array.isArray(error)) return error[0];
    return error;
}

function FieldLabel({ htmlFor, required = false, children }) {
    return (
        <label htmlFor={htmlFor} className="text-sm font-medium leading-none">
            {children}
            {required && <span className="ml-1 text-destructive">*</span>}
        </label>
    );
}

function FormShell({ title, description, illustration, children }) {
    return (
        <section className="mx-auto max-w-5xl overflow-hidden rounded-3xl border bg-card shadow-sm">
            <header className="flex items-center justify-between gap-6 border-b bg-muted/20 px-6 py-5">
                <div>
                    <h2 className="text-xl font-semibold tracking-tight">{title}</h2>
                    {description && <p className="mt-1 max-w-2xl text-sm text-muted-foreground">{description}</p>}
                </div>
                {illustration && <div className="hidden shrink-0 sm:block">{illustration}</div>}
            </header>
            <div className="p-6">{children}</div>
        </section>
    );
}

function TextField({ id, label, required, icon: Icon, error, className, ...props }) {
    const message = errorText(error);
    return (
        <div className="space-y-2">
            <FieldLabel htmlFor={id} required={required}>{label}</FieldLabel>
            <div className="relative">
                {Icon && <Icon className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />}
                <Input
                    id={id}
                    className={cn(Icon && 'pl-10', message && 'border-destructive', className)}
                    aria-invalid={Boolean(message)}
                    aria-describedby={message ? `${id}-error` : undefined}
                    {...props}
                />
            </div>
            {message && <p id={`${id}-error`} className="text-xs text-destructive">{message}</p>}
        </div>
    );
}

function TextAreaField({ id, label, required, error, className, ...props }) {
    const message = errorText(error);
    return (
        <div className="space-y-2">
            <FieldLabel htmlFor={id} required={required}>{label}</FieldLabel>
            <textarea
                id={id}
                className={cn(
                    'flex min-h-24 w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-50',
                    message && 'border-destructive',
                    className,
                )}
                aria-invalid={Boolean(message)}
                aria-describedby={message ? `${id}-error` : undefined}
                {...props}
            />
            {message && <p id={`${id}-error`} className="text-xs text-destructive">{message}</p>}
        </div>
    );
}

function PillSelect({
    id,
    label,
    required,
    icon: Icon,
    value,
    onChange,
    options = [],
    placeholder = 'Select an option',
    clearLabel,
    error,
    disabled,
}) {
    const message = errorText(error);
    return (
        <div className="space-y-2">
            <FieldLabel htmlFor={id} required={required}>{label}</FieldLabel>
            <div className="relative">
                {Icon && <Icon className="pointer-events-none absolute left-3 top-1/2 z-10 size-4 -translate-y-1/2 text-muted-foreground" />}
                <select
                    id={id}
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                    disabled={disabled}
                    aria-invalid={Boolean(message)}
                    aria-describedby={message ? `${id}-error` : undefined}
                    className={cn(
                        'h-10 w-full appearance-none rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-50',
                        Icon && 'pl-10',
                        message && 'border-destructive',
                    )}
                >
                    <option value="">{clearLabel || placeholder}</option>
                    {options.map((option) => (
                        <option key={option.value} value={option.value}>{option.label}</option>
                    ))}
                </select>
            </div>
            {message && <p id={`${id}-error`} className="text-xs text-destructive">{message}</p>}
        </div>
    );
}

export { FieldLabel, FormShell, IconInputWrap, PillSelect, TextAreaField, TextField, cancelBtn, pillInput, primaryBtn };
