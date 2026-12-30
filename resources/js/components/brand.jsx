/**
 * The TaxkFlow logo in the React app. Its mark is public/images/brand/taxkflow-mark.svg (made by
 * tools/brand/build.mjs); the website draws the same logo with resources/views/components/brand.blade.php.
 */

export const BRAND_MARK_SRC = '/images/brand/taxkflow-mark.svg';

/** The mark alone: a violet tile with a wave running into a tick. Size it with className (e.g. size-10). */
export function BrandMark({ className = 'size-10' }) {
    return <img src={BRAND_MARK_SRC} alt="" width="40" height="40" draggable="false" className={`shrink-0 select-none ${className}`} />;
}

/** The name: "Taxk" plain, "Flow" in a gradient. dark: for dark backgrounds. */
export function BrandName({ dark = false, className = 'text-lg' }) {
    return (
        <span className={`whitespace-nowrap font-bold tracking-tight ${dark ? 'text-white' : 'text-[#0f0a2e]'} ${className}`}>
            Taxk
            <span className={`bg-gradient-to-r bg-clip-text text-transparent ${dark ? 'from-violet-200 to-fuchsia-200' : 'from-violet-600 to-fuchsia-600'}`}>
                Flow
            </span>
        </span>
    );
}
