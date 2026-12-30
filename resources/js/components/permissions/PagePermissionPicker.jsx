import { Checkbox } from '@/components/ui/checkbox';

/**
 * Page-based access checkboxes, shared by the Role form and the User form: one card per sidebar page
 * (from GET /api/permissions/by-category), grouped by sidebar section, each with the actions that can
 * be given on it.
 *
 *  - `selected`: the ticked permission ids; `onChange(ids)` receives the full new list.
 *  - `locked`: ids already given some other way (the User form: by the user's roles). They show
 *    ticked and can't be changed here; `lockedNote` labels them (a text, or id => text).
 *  - `allAccess`: everything shown ticked and locked (Super Admin).
 *
 * Ticking an action also ticks the page's base action (its View / Read, or Create for Create Task),
 * since without it the page can't be opened; unticking the base unticks the page's other actions.
 */

function CheckTile({ id, checked, onChange, label, note, disabled = false }) {
    return (
        <label
            htmlFor={id}
            className={`flex items-center gap-3 rounded-xl border px-4 py-3 text-sm shadow-sm transition-colors ${
                disabled ? 'cursor-not-allowed' : 'cursor-pointer'
            } ${checked ? 'border-blue-300 bg-blue-50' : 'bg-blue-50/40 hover:bg-blue-50'}`}
        >
            <Checkbox id={id} checked={checked} onCheckedChange={onChange} disabled={disabled} />
            <span className="font-medium">{label}</span>
            {note && (
                <span className="ml-auto rounded-full bg-violet-100 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-violet-700">
                    {note}
                </span>
            )}
        </label>
    );
}

/** Ids every company member has without a role (Permission::COMPANY_DEFAULTS) */
export const companyDefaultIds = (pages = []) => pages.flatMap((page) => page.permissions.filter((p) => p.default).map((p) => p.id));

/** The action every other action on a page depends on: View/Read, or the first one (Create Task: Create). */
function baseOf(page) {
    return page.permissions.find((p) => p.action === 'read') ?? page.permissions[0];
}

function toggleOnPage(selected, locked, page, permission) {
    const next = new Set(selected);
    const base = baseOf(page);

    if (next.has(permission.id)) {
        next.delete(permission.id);
        if (permission.id === base.id) {
            page.permissions.forEach((p) => next.delete(p.id));
        }
    } else {
        next.add(permission.id);
        if (!locked.includes(base.id)) {
            next.add(base.id);
        }
    }

    return [...next];
}

/** Pages in sidebar order, grouped by their sidebar section. */
function groupBySection(pages) {
    return pages.reduce((sections, page) => {
        const section = sections.find((s) => s.name === page.section);
        if (section) {
            section.pages.push(page);
        } else {
            sections.push({ name: page.section, pages: [page] });
        }
        return sections;
    }, []);
}

export default function PagePermissionPicker({
    pages = [],
    selected = [],
    onChange,
    locked = [],
    lockedNote = '',
    allAccess = false,
    idPrefix = 'permission',
}) {
    const sections = groupBySection(pages);
    const isLocked = (id) => allAccess || locked.includes(id);
    const isTicked = (id) => isLocked(id) || selected.includes(id);

    const toggleWholePage = (page) => {
        const free = page.permissions.map((p) => p.id).filter((id) => !isLocked(id));
        const allTicked = page.permissions.every((p) => isTicked(p.id));
        onChange?.(allTicked ? selected.filter((id) => !free.includes(id)) : [...new Set([...selected, ...free])]);
    };

    if (sections.length === 0) {
        return <p className="text-sm text-muted-foreground">No permissions available.</p>;
    }

    return (
        <div className="space-y-6">
            {sections.map((section) => (
                <div key={section.name} className="space-y-3">
                    <h4 className="text-sm font-semibold text-violet-700">{section.name}</h4>

                    {section.pages.map((page) => {
                        const pageLocked = page.permissions.every((p) => isLocked(p.id));
                        const pageCheckboxId = `${idPrefix}-page-${page.category}`;

                        return (
                            <div key={page.category} className="space-y-3 rounded-xl border p-4 shadow-sm">
                                <div className="flex flex-wrap items-start justify-between gap-2">
                                    <div className="min-w-0">
                                        <p className="text-sm font-semibold">{page.label}</p>
                                        {page.hint && <p className="mt-0.5 text-xs text-muted-foreground">{page.hint}</p>}
                                    </div>
                                    {page.permissions.length > 1 && (
                                        <label
                                            htmlFor={pageCheckboxId}
                                            className={`flex items-center gap-2 text-xs font-medium text-muted-foreground ${
                                                pageLocked ? 'cursor-not-allowed' : 'cursor-pointer'
                                            }`}
                                        >
                                            <Checkbox
                                                id={pageCheckboxId}
                                                checked={page.permissions.every((p) => isTicked(p.id))}
                                                onCheckedChange={() => toggleWholePage(page)}
                                                disabled={pageLocked}
                                            />
                                            All
                                        </label>
                                    )}
                                </div>

                                <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
                                    {page.permissions.map((permission) => (
                                        <CheckTile
                                            key={permission.id}
                                            id={`${idPrefix}-${permission.id}`}
                                            label={permission.label}
                                            checked={isTicked(permission.id)}
                                            onChange={() => onChange?.(toggleOnPage(selected, locked, page, permission))}
                                            disabled={isLocked(permission.id)}
                                            note={!allAccess && locked.includes(permission.id) ? (typeof lockedNote === 'function' ? lockedNote(permission.id) : lockedNote) : ''}
                                        />
                                    ))}
                                </div>
                            </div>
                        );
                    })}
                </div>
            ))}
        </div>
    );
}
