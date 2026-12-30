// Soft lavender backdrop shared by every module: layered corner circles and dot grids.
// Sticky with a negative bottom margin so it stays pinned to the viewport without taking up space.
const dotGridClass =
    'absolute bg-[radial-gradient(circle,#c4b5fd_1.5px,transparent_2px)] bg-[length:18px_18px] opacity-80';

export function AppBackground() {
    return (
        <div aria-hidden="true" className="pointer-events-none sticky top-0 z-0 -mb-[100svh] h-svh w-full overflow-hidden">
            <div className="absolute inset-0 bg-[linear-gradient(135deg,#fcfbff_0%,#f7f5ff_45%,#f2eeff_100%)]" />

            {/* Top-right circles */}
            <div className="absolute right-0 top-0 size-[clamp(20rem,46vw,44rem)] translate-x-[52%] -translate-y-[56%] rounded-full bg-gradient-to-bl from-violet-200/60 via-violet-100/60 to-violet-50/40" />
            <div className="absolute right-0 top-0 size-[clamp(12rem,28vw,27rem)] translate-x-[50%] -translate-y-[54%] rounded-full bg-gradient-to-bl from-violet-300/55 to-violet-200/45" />

            {/* Bottom-left circles */}
            <div className="absolute bottom-0 left-0 size-[clamp(20rem,48vw,46rem)] -translate-x-1/2 translate-y-[56%] rounded-full bg-gradient-to-tr from-violet-200/70 via-violet-100/60 to-violet-50/40" />
            <div className="absolute bottom-0 left-0 size-[clamp(12rem,28vw,27rem)] -translate-x-1/2 translate-y-[54%] rounded-full bg-gradient-to-tr from-violet-300/70 to-violet-200/45" />

            {/* Dot grids */}
            <div className={`${dotGridClass} left-6 top-20 h-[72px] w-[108px]`} />
            <div className={`${dotGridClass} bottom-8 right-8 h-[72px] w-[126px]`} />
        </div>
    );
}
