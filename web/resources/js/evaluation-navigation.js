import { initialiseSectionDisclosure } from './evaluation-section-disclosure';

// Long-page navigation only. This module never reads or changes evaluation data.
export const initialiseEvaluationNavigation = (page) => {
    const navigation = page.querySelector('[data-evaluation-navigation]');
    if (!navigation) return null;

    const header = document.querySelector('.cp-header');
    const mainNavigation = document.querySelector('[data-carepulse-navigation]');
    const strip = navigation.querySelector('[data-section-strip]');
    const track = navigation.querySelector('[data-section-links]');
    const windowFrame = navigation.querySelector('[data-section-window]');
    const picker = initialiseSectionDisclosure(navigation);
    const previous = navigation.querySelector('[data-section-scroll="previous"]');
    const next = navigation.querySelector('[data-section-scroll="next"]');
    const links = [...track.querySelectorAll('a[href^="#"]')];
    const entries = links.map(link => {
        const heading = document.getElementById(link.hash.slice(1));
        return { link, heading, section: heading?.closest('[data-evaluation-section]') };
    }).filter(entry => entry.heading && entry.section);
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    let headerHeight = 0;
    let barHeight = 0;
    let current = -1;
    let requested = null;
    let releaseTimer;
    let scheduled = false;

    const targetForHash = (hash) => {
        try {
            const target = document.getElementById(decodeURIComponent(hash.slice(1)));
            return target && page.contains(target) ? target : null;
        } catch { return null; }
    };

    const revealAncestors = (target) => {
        for (let node = target; node && node !== page; node = node.parentElement) {
            if (node instanceof HTMLDetailsElement) node.open = true;
        }
    };

    const updateOverflow = () => {
        // Test against the full strip so hiding the buttons cannot cause oscillation.
        const available = strip.clientWidth - 2 * parseFloat(getComputedStyle(strip).columnGap || 0);
        const overflow = strip.clientWidth > 0 && track.scrollWidth > available + 1;
        previous.hidden = !overflow;
        next.hidden = !overflow;
        const remaining = track.scrollWidth - track.clientWidth - track.scrollLeft;
        previous.disabled = track.scrollLeft <= 1;
        next.disabled = remaining <= 1;
        windowFrame.toggleAttribute('data-overflow-start', overflow && !previous.disabled);
        windowFrame.toggleAttribute('data-overflow-end', overflow && !next.disabled);
    };

    const revealLink = (link) => {
        if (!track.getClientRects().length) return;
        const bounds = track.getBoundingClientRect();
        const item = link.getBoundingClientRect();
        // Move this scroll container only, never scrollIntoView on a tab/link.
        if (item.left < bounds.left + 4) track.scrollLeft += item.left - bounds.left - 4;
        else if (item.right > bounds.right - 4) track.scrollLeft += item.right - bounds.right + 4;
        updateOverflow();
    };

    const setCurrent = (index) => {
        if (index < 0 || index === current) return;
        current = index;
        entries.forEach((entry, position) => {
            if (position === index) entry.link.setAttribute('aria-current', 'location');
            else entry.link.removeAttribute('aria-current');
        });
        picker.setCurrent(entries[index].link.hash);
        revealLink(entries[index].link);
    };

    const gap = () => parseFloat(getComputedStyle(page).fontSize) * .75;
    const measure = () => {
        // Fixed mobile menus are overlays. Their existing z-order stays above this bar.
        // Only the actual rendered header edge is the sticky top offset.
        headerHeight = Math.max(0, header?.getBoundingClientRect().bottom || 0);
        barHeight = navigation.getBoundingClientRect().height;
        page.style.setProperty('--evaluation-header-offset', `${headerHeight}px`);
        page.style.setProperty('--evaluation-nav-height', `${barHeight}px`);
        updateOverflow();
        picker.updatePosition();
    };

    const updateCurrent = () => {
        if (requested !== null) { setCurrent(requested); return; }
        const line = headerHeight + barHeight + gap();
        const atBottom = window.scrollY > 0
            && Math.ceil(window.scrollY + window.innerHeight) >= document.documentElement.scrollHeight - 3;
        let index = 0;
        entries.forEach((entry, position) => {
            if (entry.heading.getBoundingClientRect().top <= line) index = position;
        });
        if (atBottom) index = entries.length - 1;
        else if (current >= 0 && index !== current) {
            // A small dead band prevents toggling back and forth at a boundary.
            const tolerance = gap() / 2;
            if (index > current && entries[index].heading.getBoundingClientRect().top > line - tolerance) return;
            if (index < current && entries[current].heading.getBoundingClientRect().top < line + tolerance) return;
        }
        setCurrent(index);
    };

    const schedule = () => {
        if (scheduled) return;
        scheduled = true;
        requestAnimationFrame(() => {
            scheduled = false;
            measure();
            updateCurrent();
        });
    };

    const releaseRequested = () => {
        clearTimeout(releaseTimer);
        requested = null;
        schedule();
    };

    const holdCurrent = (target) => {
        const section = target.closest('[data-evaluation-section]');
        const index = entries.findIndex(entry => entry.section === section);
        if (index >= 0) {
            requested = index;
            setCurrent(index);
            clearTimeout(releaseTimer);
            releaseTimer = setTimeout(releaseRequested, 160);
        }
    };

    const alignTarget = (target, { focus = false, instant = false, settle = true } = {}) => {
        revealAncestors(target);
        measure();
        holdCurrent(target);
        const destination = target.matches('details') ? target.querySelector('summary')
            : target.matches('h2, h3, h4, summary') ? target
                : target.querySelector('h2, h3, h4, summary') || target;
        destination.dataset.evaluationScrollTarget = '';
        if (focus) {
            if (!destination.hasAttribute('tabindex')) destination.setAttribute('tabindex', '-1');
            destination.focus({ preventScroll: true });
        }
        destination.scrollIntoView({
            block: 'start',
            behavior: instant || reducedMotion.matches ? 'instant' : 'smooth',
        });
        // Reconcile viewport reflow and native fragment scrolling after layout settles.
        if (settle) requestAnimationFrame(() => requestAnimationFrame(() => {
            alignTarget(target, { instant: true, settle: false });
        }));
    };

    const openTarget = (target, options = {}) => {
        revealAncestors(target);
        measure();
        // Native fragment history supports copyable URLs and browser Back/Forward.
        const hash = `#${encodeURIComponent(target.id)}`;
        if (window.location.hash !== hash) window.location.hash = hash;
        alignTarget(target, { focus: true, ...options });
    };

    page.addEventListener('click', (event) => {
        const link = event.target.closest('a[href]');
        if (!link || event.defaultPrevented || event.button !== 0
            || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const url = new URL(link.href, window.location.href);
        if (url.origin !== location.origin || url.pathname !== location.pathname
            || url.search !== location.search || !url.hash) return;
        const target = targetForHash(url.hash);
        if (!target) return;
        // Keep the ordinary anchor action, including fragment history and link menus.
        revealAncestors(target);
        measure();
        holdCurrent(target);
        requestAnimationFrame(() => alignTarget(target, { focus: true }));
    });

    [previous, next].forEach(button => button.addEventListener('click', () => {
        track.scrollBy({
            left: track.clientWidth * .8 * (button === previous ? -1 : 1),
            behavior: reducedMotion.matches ? 'instant' : 'smooth',
        });
    }));
    track.addEventListener('scroll', updateOverflow, { passive: true });
    track.addEventListener('focusin', event => {
        const link = event.target.closest('a');
        if (link) revealLink(link);
    });
    window.addEventListener('scroll', () => {
        schedule();
        if (requested !== null) {
            clearTimeout(releaseTimer);
            releaseTimer = setTimeout(releaseRequested, 160);
        }
    }, { passive: true });
    window.addEventListener('scrollend', releaseRequested);
    window.addEventListener('resize', schedule, { passive: true });
    window.visualViewport?.addEventListener('resize', schedule, { passive: true });

    const restoreFragment = () => {
        const target = targetForHash(window.location.hash);
        if (target) alignTarget(target, { instant: true, focus: true });
    };
    window.addEventListener('hashchange', restoreFragment);
    window.addEventListener('pageshow', () => requestAnimationFrame(restoreFragment));
    window.addEventListener('load', restoreFragment, { once: true });

    if ('ResizeObserver' in window) {
        const observer = new ResizeObserver(() => {
            schedule();
            if (current >= 0) revealLink(entries[current].link);
        });
        [header, navigation, strip].filter(Boolean).forEach(node => observer.observe(node));
    }
    if (mainNavigation) {
        new MutationObserver(schedule).observe(mainNavigation, {
            attributes: true, subtree: true,
            attributeFilter: ['hidden', 'aria-expanded', 'class', 'style'],
        });
    }
    navigation.dataset.enhanced = 'true';
    measure();
    updateCurrent();
    // Search assigns stable subsection IDs synchronously after initialisation.
    requestAnimationFrame(restoreFragment);
    return { openTarget };
};
