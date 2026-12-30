/**
 * The website (resources/views/landing.blade.php): plain JavaScript, no React. Everything here is
 * optional polish; the page works without it.
 *  - the header gets a background once the page scrolls
 *  - the menu button opens and closes the navigation on small screens
 *  - blocks marked .lp-reveal fade in as they scroll into view
 *  - the tour video plays while it is on screen, and its chapter buttons jump to a part of it
 *  - the Features cards' pictures move while the section is on screen, and a glow follows the pointer over them
 *  - the How it works steps light up one after another while the section is on screen
 *  - the hero picture plays while it is on screen, and tilts towards the pointer
 */

const header = document.querySelector('[data-lp-header]');
const menuButton = document.querySelector('[data-lp-menu-button]');
const menu = document.querySelector('[data-lp-menu]');

if (header) {
    const onScroll = () => header.classList.toggle('is-scrolled', window.scrollY > 12);
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
}

if (menuButton && menu) {
    const setOpen = (open) => {
        menuButton.setAttribute('aria-expanded', String(open));
        menuButton.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
        menu.hidden = !open;
        header?.classList.toggle('is-open', open);
    };

    menuButton.addEventListener('click', () => setOpen(menuButton.getAttribute('aria-expanded') !== 'true'));
    // A link in the menu scrolls to its section, so close the menu behind it
    menu.addEventListener('click', (event) => {
        if (event.target.closest('a')) setOpen(false);
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && menuButton.getAttribute('aria-expanded') === 'true') {
            setOpen(false);
            menuButton.focus();
        }
    });
    // From xl (1280px) the header shows its links itself (landing.blade.php)
    window.matchMedia('(min-width: 1280px)').addEventListener('change', (query) => query.matches && setOpen(false));
}

const revealing = document.querySelectorAll('.lp-reveal');

if ('IntersectionObserver' in window) {
    const observer = new IntersectionObserver(
        (entries) => {
            for (const entry of entries) {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                    observer.unobserve(entry.target);
                }
            }
        },
        { threshold: 0.12, rootMargin: '0px 0px -40px 0px' },
    );

    revealing.forEach((element) => observer.observe(element));
} else {
    revealing.forEach((element) => element.classList.add('is-visible'));
}

/*
 * The tour video has a voice-over, but browsers only let a video start by itself without sound. So it starts muted
 * once half of it is on screen (with a "Turn on sound" button over it), and pauses when it leaves the screen. It
 * never starts by itself for people who ask for less motion, nor after they paused it. "Play with sound" plays it
 * with its voice.
 */
const tour = document.querySelector('[data-lp-tour]');

if (tour) {
    const lessMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const playButton = document.querySelector('[data-lp-tour-play]');
    const soundButton = document.querySelector('[data-lp-tour-sound]');
    let pausedByVisitor = false;
    let pausingOffScreen = false;

    // If a browser refuses to play with sound, play muted (the sound button comes back); refused even then, the
    // play button or the video's controls remain
    const play = () =>
        tour.play().catch(() => {
            if (tour.muted) return;
            tour.muted = true;
            return tour.play().catch(() => {});
        });
    const playWithSound = () => {
        tour.muted = false;
        play();
        tour.focus(); // the button pressed is gone, so keep the keyboard on the video
    };

    // Until it first plays, a big "Play with sound" button stands in for the video's own controls
    const showControls = () => {
        tour.controls = true;
        if (playButton) playButton.hidden = true;
    };
    if (playButton && tour.paused) {
        tour.controls = false;
        playButton.hidden = false;
        playButton.addEventListener('click', () => {
            showControls();
            playWithSound();
        });
    }

    const showSoundButton = () => {
        if (soundButton) soundButton.hidden = !(tour.muted && !tour.paused);
    };
    soundButton?.addEventListener('click', playWithSound);
    tour.addEventListener('volumechange', showSoundButton);

    tour.addEventListener('play', () => {
        pausedByVisitor = false;
        showControls();
        showSoundButton();
    });
    tour.addEventListener('pause', () => {
        if (!pausingOffScreen) pausedByVisitor = true;
        pausingOffScreen = false;
        showSoundButton();
    });

    if ('IntersectionObserver' in window) {
        new IntersectionObserver(
            ([entry]) => {
                if (entry.intersectionRatio >= 0.5) {
                    if (tour.paused && !pausedByVisitor && !lessMotion.matches) play();
                } else if (!entry.isIntersecting && !tour.paused) {
                    pausingOffScreen = true;
                    tour.pause();
                }
            },
            { threshold: [0, 0.5] },
        ).observe(tour);
    }

    const chapters = [...document.querySelectorAll('[data-lp-chapters] [data-from]')];

    chapters.forEach((button) =>
        button.addEventListener('click', () => {
            tour.currentTime = Number(button.dataset.from);
            play();
        }),
    );

    // Light up the chapter that is playing
    tour.addEventListener('timeupdate', () => {
        const time = tour.currentTime;
        chapters.forEach((button) => {
            const current = time >= Number(button.dataset.from) && time < Number(button.dataset.to);
            button.setAttribute('aria-current', String(current));
        });
    });
}

/*
 * Features: a card's small picture moves only while a quarter of the card is on screen (landing.css keeps it still
 * otherwise, and always for people who ask for less motion). With a mouse, a soft glow follows the pointer across the
 * cards and lights the edges of the cards near it.
 */
const featureCards = [...document.querySelectorAll('[data-lp-features] .lp-feature')];

if ('IntersectionObserver' in window) {
    const watcher = new IntersectionObserver(
        (entries) => {
            for (const entry of entries) entry.target.classList.toggle('is-playing', entry.intersectionRatio >= 0.25);
        },
        { threshold: [0, 0.25] },
    );

    featureCards.forEach((card) => watcher.observe(card));
} else {
    featureCards.forEach((card) => card.classList.add('is-playing'));
}

const featureGrid = document.querySelector('[data-lp-features] .lp-features-grid');

if (featureGrid && window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
    let pointer = null;
    let frame = 0;

    // At most once a frame: each card gets the pointer's place relative to itself
    const follow = () => {
        frame = 0;
        for (const card of featureCards) {
            const box = card.getBoundingClientRect();
            card.style.setProperty('--x', `${pointer.x - box.left}px`);
            card.style.setProperty('--y', `${pointer.y - box.top}px`);
        }
    };

    featureGrid.addEventListener('pointermove', (event) => {
        pointer = { x: event.clientX, y: event.clientY };
        frame ||= requestAnimationFrame(follow);
    });
}

/*
 * How it works: while the middle of the screen is on the section, the steps light up one after another (landing.css):
 * the lit step's card glows and its small picture plays, the line runs on to the next step, and after the last one
 * every step stays lit for a moment before it starts again. Pointing at a step lights it and holds the cycle there;
 * tapping one lights it. People who ask for less motion see every step lit and still, as without JavaScript.
 */
const stepsSection = document.querySelector('[data-lp-steps]');

if (stepsSection && 'IntersectionObserver' in window && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    const steps = [...stepsSection.querySelectorAll('[data-lp-step]')];
    const STEP_MS = 4500; // how long each step stays lit
    const DONE_MS = 2800; // how long all of them stay lit after the last one
    const FIRST_MS = 700; // before the first step lights, while the cards fade in
    let current = -1; // the lit step; steps.length once all are done
    let visible = false;
    let held = false;
    let timer = 0;

    stepsSection.style.setProperty('--lp-step-ms', `${STEP_MS}ms`);
    stepsSection.classList.add('is-live');

    const light = (index) => {
        current = index;
        steps.forEach((step, i) => {
            step.classList.toggle('is-active', i === index);
            step.classList.toggle('is-done', i < index);
        });
        stepsSection.classList.toggle('is-complete', index >= steps.length);
    };

    // (Re)starts the wait for the next step; taking .is-running off and on again restarts the card's timer line with it
    const run = () => {
        clearTimeout(timer);
        stepsSection.classList.remove('is-running');
        if (!visible || held) return;
        void stepsSection.offsetWidth;
        stepsSection.classList.add('is-running');
        const wait = current < 0 ? FIRST_MS : current < steps.length ? STEP_MS : DONE_MS;
        timer = setTimeout(() => {
            light(current < steps.length ? current + 1 : 0);
            run();
        }, wait);
    };

    new IntersectionObserver(
        ([entry]) => {
            visible = entry.isIntersecting;
            run();
        },
        { rootMargin: '-30% 0px -30% 0px' },
    ).observe(stepsSection);

    steps.forEach((step, index) => {
        step.addEventListener('click', () => {
            light(index);
            run();
        });
    });

    if (window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
        steps.forEach((step, index) => {
            step.addEventListener('pointerenter', () => {
                held = true;
                if (index !== current) light(index);
                run();
            });
        });
        stepsSection.querySelector('ol')?.addEventListener('pointerleave', () => {
            held = false;
            run();
        });
    }
}

/*
 * Hero: the loops in its picture (the board's little story, the typing and chat cards, the circling team) run only
 * while it is on screen. With a mouse, and unless less motion is asked for, the picture tilts towards the pointer,
 * the cards around it float at their own depth and the grid lights up round the pointer; all eased, at most once a
 * frame.
 */
const hero = document.querySelector('[data-lp-hero]');

if (hero) {
    if ('IntersectionObserver' in window) {
        new IntersectionObserver(([entry]) => hero.classList.toggle('is-playing', entry.isIntersecting)).observe(hero);
    } else {
        hero.classList.add('is-playing');
    }

    const canPoint = window.matchMedia('(hover: hover) and (pointer: fine)').matches;
    const lessMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    if (canPoint && !lessMotion) {
        const target = { x: 0, y: 0 };
        const now = { x: 0, y: 0 };
        let frame = 0;

        const ease = () => {
            now.x += (target.x - now.x) * 0.08;
            now.y += (target.y - now.y) * 0.08;
            hero.style.setProperty('--px', now.x.toFixed(4));
            hero.style.setProperty('--py', now.y.toFixed(4));
            const settled = Math.abs(target.x - now.x) < 0.001 && Math.abs(target.y - now.y) < 0.001;
            frame = settled ? 0 : requestAnimationFrame(ease);
        };

        hero.addEventListener('pointermove', (event) => {
            const box = hero.getBoundingClientRect();
            const x = event.clientX - box.left;
            const y = event.clientY - box.top;
            target.x = (x / box.width) * 2 - 1;
            target.y = (y / box.height) * 2 - 1;
            hero.style.setProperty('--mx', `${x}px`);
            hero.style.setProperty('--my', `${y}px`);
            hero.classList.add('has-pointer');
            frame ||= requestAnimationFrame(ease);
        });

        hero.addEventListener('pointerleave', () => {
            target.x = 0;
            target.y = 0;
            hero.classList.remove('has-pointer');
            frame ||= requestAnimationFrame(ease);
        });
    }
}
