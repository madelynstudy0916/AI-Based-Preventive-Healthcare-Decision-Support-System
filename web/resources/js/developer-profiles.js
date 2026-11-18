document.querySelectorAll('[data-developer-profiles]').forEach((root) => {
    const tabs = [...root.querySelectorAll('[data-developer-tab]')];
    const panels = [...root.querySelectorAll('[data-developer-panel]')];

    const activate = (selected, moveFocus = false) => {
        tabs.forEach((tab) => {
            const active = tab === selected;
            tab.setAttribute('aria-selected', String(active));
            tab.tabIndex = active ? 0 : -1;
            tab.querySelector('[data-developer-tab-status]').textContent = active
                ? 'Viewing profile' : 'View contributions';
        });
        panels.forEach((panel) => {
            const active = panel.id === selected.getAttribute('aria-controls');
            panel.hidden = !active;
            panel.inert = !active;
        });
        if (moveFocus) selected.focus({ preventScroll: true });
    };

    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => activate(tab));
        tab.addEventListener('keydown', (event) => {
            let next;
            if (event.key === 'ArrowRight') next = (index + 1) % tabs.length;
            else if (event.key === 'ArrowLeft') next = (index - 1 + tabs.length) % tabs.length;
            else if (event.key === 'Home') next = 0;
            else if (event.key === 'End') next = tabs.length - 1;
            else return;
            event.preventDefault();
            activate(tabs[next], true);
        });
    });

    root.querySelectorAll('[data-developer-portrait-image]').forEach((image) => {
        const showFallback = () => {
            image.hidden = true;
            image.closest('[data-developer-portrait]').querySelector('[data-developer-portrait-fallback]').hidden = false;
        };
        image.addEventListener('error', showFallback);
        if (image.complete && image.naturalWidth === 0) showFallback();
    });
});
