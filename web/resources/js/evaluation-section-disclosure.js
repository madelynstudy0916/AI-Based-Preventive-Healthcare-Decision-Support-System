// A disclosure of ordinary section links, rather than a form select/listbox.
export const initialiseSectionDisclosure = (navigation) => {
    const picker = navigation.querySelector('[data-section-picker]');
    const trigger = picker.querySelector('[data-section-trigger]');
    const display = picker.querySelector('[data-section-current]');
    const menu = picker.querySelector('[data-section-menu]');
    const links = [...menu.querySelectorAll('a[href]')];
    let current = links[0];
    let scheduled = false;

    const keepVisible = (link) => {
        const item = link.getBoundingClientRect();
        const bounds = menu.getBoundingClientRect();
        const padding = 6;
        if (item.top < bounds.top + padding) menu.scrollTop += item.top - bounds.top - padding;
        else if (item.bottom > bounds.bottom - padding) menu.scrollTop += item.bottom - bounds.bottom + padding;
    };

    const updatePosition = () => {
        if (menu.hidden) return;
        const viewport = window.visualViewport;
        const margin = 8;
        const leftEdge = (viewport?.offsetLeft || 0) + margin;
        const rightEdge = (viewport?.offsetLeft || 0) + (viewport?.width || window.innerWidth) - margin;
        const headerBottom = document.querySelector('.cp-header')?.getBoundingClientRect().bottom || 0;
        const topEdge = Math.max((viewport?.offsetTop || 0) + margin, headerBottom + margin);
        const bottomEdge = (viewport?.offsetTop || 0) + (viewport?.height || window.innerHeight) - margin;
        const bounds = trigger.getBoundingClientRect();
        const rem = parseFloat(getComputedStyle(document.documentElement).fontSize);
        const width = Math.max(0, Math.min(Math.max(bounds.width, 22 * rem), rightEdge - leftEdge));
        menu.style.width = `${width}px`;
        menu.style.left = `${Math.max(leftEdge, Math.min(bounds.right - width, rightEdge - width))}px`;

        const below = Math.max(0, bottomEdge - bounds.bottom - margin);
        const above = Math.max(0, bounds.top - margin - topEdge);
        const preferredHeight = Math.min(menu.scrollHeight, 24 * rem);
        const upwards = below < preferredHeight && above > below;
        // In a very short/zoomed viewport, use the space below the main header
        // rather than clipping the list between the trigger and a viewport edge.
        const useViewport = Math.max(above, below) < 3 * rem;
        const available = useViewport ? Math.max(0, bottomEdge - topEdge) : upwards ? above : below;
        menu.dataset.placement = useViewport ? 'viewport' : upwards ? 'above' : 'below';
        menu.style.maxHeight = `${Math.min(preferredHeight, available)}px`;
        const height = menu.getBoundingClientRect().height;
        menu.style.top = `${useViewport ? topEdge : upwards ? bounds.top - margin - height : bounds.bottom + margin}px`;
    };

    const schedulePosition = () => {
        if (menu.hidden || scheduled) return;
        scheduled = true;
        requestAnimationFrame(() => { scheduled = false; updatePosition(); });
    };

    const close = (restoreFocus = false) => {
        menu.hidden = true;
        trigger.setAttribute('aria-expanded', 'false');
        if (restoreFocus) trigger.focus({ preventScroll: true });
    };

    const focusLink = (link) => {
        link.focus({ preventScroll: true });
        keepVisible(link);
    };

    const open = (keyboard = false) => {
        menu.hidden = false;
        trigger.setAttribute('aria-expanded', 'true');
        updatePosition();
        keepVisible(current);
        if (keyboard) focusLink(current);
    };

    trigger.addEventListener('click', (event) => {
        if (menu.hidden) open(event.detail === 0);
        else close();
    });
    trigger.addEventListener('keydown', (event) => {
        if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
        event.preventDefault();
        open(true);
    });
    picker.addEventListener('keydown', (event) => {
        if (menu.hidden) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            close(true);
            return;
        }
        const index = links.indexOf(event.target);
        if (index < 0) return;
        let next;
        if (event.key === 'ArrowDown') next = Math.min(index + 1, links.length - 1);
        else if (event.key === 'ArrowUp') next = Math.max(index - 1, 0);
        else if (event.key === 'Home') next = 0;
        else if (event.key === 'End') next = links.length - 1;
        else return;
        event.preventDefault();
        focusLink(links[next]);
    });
    menu.addEventListener('click', (event) => {
        if (event.target.closest('a[href]')) close();
        // The existing section-navigation handler keeps native URLs and scrolling.
    });
    document.addEventListener('pointerdown', (event) => {
        if (!picker.contains(event.target)) close();
    });
    document.addEventListener('click', (event) => {
        if (!picker.contains(event.target)) close();
    });
    document.addEventListener('focusin', (event) => {
        if (!picker.contains(event.target)) close();
    });
    window.addEventListener('scroll', schedulePosition, { passive: true });
    window.addEventListener('resize', schedulePosition, { passive: true });
    window.visualViewport?.addEventListener('resize', schedulePosition, { passive: true });
    window.visualViewport?.addEventListener('scroll', schedulePosition, { passive: true });
    if ('ResizeObserver' in window) new ResizeObserver(schedulePosition).observe(trigger);

    return {
        updatePosition,
        setCurrent: (hash) => {
            current = links.find(link => link.hash === hash) || links[0];
            links.forEach(link => {
                if (link === current) link.setAttribute('aria-current', 'location');
                else link.removeAttribute('aria-current');
            });
            display.textContent = current.dataset.sectionLabel;
            if (!menu.hidden) { updatePosition(); keepVisible(current); }
        },
    };
};
