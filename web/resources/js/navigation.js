// Disclosure navigation: ordinary links retain their native browser behaviour.
document.querySelectorAll('[data-carepulse-navigation]').forEach((navigation) => {
    const triggers = [...navigation.querySelectorAll('[data-cp-panel]')];
    const accordions = [...navigation.querySelectorAll('[data-cp-accordion]')];
    const overlay = navigation.querySelector('[data-cp-overlay]');
    const mobile = window.matchMedia('(max-width: 900px)');
    let activePanel = null;
    let activeTrigger = null;

    const focusable = (panel) => [...panel.querySelectorAll('a[href], button:not(:disabled)')]
        .filter((element) => element.getClientRects().length > 0);

    const close = (restoreFocus = false) => {
        const trigger = activeTrigger;
        if (activePanel) activePanel.hidden = true;
        triggers.forEach((button) => button.setAttribute('aria-expanded', 'false'));
        accordions.forEach((button) => {
            button.setAttribute('aria-expanded', 'false');
            document.getElementById(button.getAttribute('aria-controls')).hidden = true;
        });
        overlay.hidden = true;
        activePanel = null;
        activeTrigger = null;
        if (restoreFocus) trigger?.focus();
    };

    const open = (trigger, moveFocus = false) => {
        const panel = document.getElementById(trigger.dataset.cpPanel);
        if (activePanel === panel) {
            if (moveFocus) focusable(panel)[0]?.focus();
            else close();
            return;
        }
        close();
        activePanel = panel;
        activeTrigger = trigger;
        panel.hidden = false;
        trigger.setAttribute('aria-expanded', 'true');
        overlay.hidden = false;
        if (moveFocus) focusable(panel)[0]?.focus();
    };

    triggers.forEach((trigger) => {
        trigger.addEventListener('click', () => open(trigger));
        trigger.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                open(trigger, true);
                if (event.key === 'ArrowUp') focusable(activePanel).at(-1)?.focus();
            }
        });
    });

    accordions.forEach((button) => {
        button.addEventListener('click', () => {
            const shouldOpen = button.getAttribute('aria-expanded') !== 'true';
            accordions.forEach((heading) => {
                heading.setAttribute('aria-expanded', 'false');
                document.getElementById(heading.getAttribute('aria-controls')).hidden = true;
            });
            button.setAttribute('aria-expanded', String(shouldOpen));
            document.getElementById(button.getAttribute('aria-controls')).hidden = !shouldOpen;
        });
    });

    navigation.querySelectorAll('[data-cp-close]').forEach((button) => {
        button.addEventListener('click', () => close(true));
    });

    document.addEventListener('click', (event) => {
        if (!activePanel) return;
        const isTrigger = triggers.some((button) => button.contains(event.target));
        if (!isTrigger && !activePanel.contains(event.target)) close();
    });

    document.addEventListener('keydown', (event) => {
        if (!activePanel) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            close(true);
            return;
        }

        const desktopTriggers = [...navigation.querySelectorAll('.cp-desktop-nav a, .cp-desktop-nav button')];
        if (desktopTriggers.includes(event.target) && ['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) {
            event.preventDefault();
            const index = desktopTriggers.indexOf(event.target);
            const next = event.key === 'Home' ? 0 : event.key === 'End' ? desktopTriggers.length - 1
                : (index + (event.key === 'ArrowRight' ? 1 : -1) + desktopTriggers.length) % desktopTriggers.length;
            const target = desktopTriggers[next];
            if (target.dataset.cpPanel) open(target, true);
            else { close(); target.focus(); }
            return;
        }

        // Panels follow the header in the DOM. Bridge Tab into them and back
        // to the next header action, without trapping focus or hiding content.
        if (event.key !== 'Tab') return;
        const links = focusable(activePanel);
        if (event.target === activeTrigger && !event.shiftKey) {
            event.preventDefault();
            links[0]?.focus();
        } else if (event.target === links[0] && event.shiftKey) {
            event.preventDefault();
            activeTrigger.focus();
        } else if (event.target === links.at(-1) && !event.shiftKey) {
            event.preventDefault();
            const headerLinks = [...navigation.querySelectorAll('.cp-header a, .cp-header button')]
                .filter((element) => element.getClientRects().length > 0);
            const next = headerLinks[headerLinks.indexOf(activeTrigger) + 1];
            close();
            const content = document.querySelector('main');
            const destination = next || content?.querySelector('a[href], button, input');
            if (destination) destination.focus();
            else if (content) {
                content.setAttribute('tabindex', '-1');
                content.focus();
            }
        }
    });

    document.addEventListener('focusin', (event) => {
        if (activePanel && !activePanel.contains(event.target)
            && !triggers.some((button) => button.contains(event.target))) close();
    });

    navigation.addEventListener('click', (event) => {
        const link = event.target.closest('a[href]');
        if (!link) return;
        const destination = new URL(link.href, window.location.href);
        close();
        if (destination.pathname === window.location.pathname && destination.hash) {
            const target = document.getElementById(decodeURIComponent(destination.hash.slice(1)));
            if (target) {
                if (!target.hasAttribute('tabindex')) target.setAttribute('tabindex', '-1');
                target.focus({ preventScroll: true });
            }
        }
    });

    mobile.addEventListener('change', () => {
        const restoreFocus = activePanel?.contains(document.activeElement) || activeTrigger === document.activeElement;
        close();
        if (restoreFocus) {
            navigation.querySelector(mobile.matches ? '.cp-mobile-toggle' : '.cp-nav-link')?.focus();
        }
    });
    window.addEventListener('pageshow', () => close());
});
