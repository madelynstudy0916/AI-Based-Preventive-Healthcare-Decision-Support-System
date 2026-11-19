const dialog = document.querySelector('[data-measurement-guide-dialog]');

if (dialog instanceof HTMLDialogElement) {
    const title = dialog.querySelector('[data-measurement-guide-title]');
    const content = dialog.querySelector('[data-measurement-guide-content]');
    const closeButtons = dialog.querySelectorAll('[data-measurement-guide-close]');
    const icons = dialog.querySelectorAll('[data-measurement-guide-icon]');
    let returnFocus = null;
    let scrollLock = null;

    const rememberStyles = (element, properties) => properties.map(property => [property, element.style.getPropertyValue(property), element.style.getPropertyPriority(property)]);
    const restoreStyles = (element, styles) => styles.forEach(([property, value, priority]) => {
        if (value) element.style.setProperty(property, value, priority);
        else element.style.removeProperty(property);
    });

    const lockScroll = () => {
        if (scrollLock) return;
        const root = document.documentElement;
        const body = document.body;
        const scrollbarWidth = Math.max(0, window.innerWidth - root.clientWidth);
        const bodyPadding = parseFloat(window.getComputedStyle(body).paddingRight) || 0;
        scrollLock = {
            x: window.scrollX,
            y: window.scrollY,
            root: rememberStyles(root, ['overflow']),
            body: rememberStyles(body, ['overflow', 'position', 'top', 'left', 'right', 'width', 'padding-right']),
        };
        root.style.setProperty('overflow', 'hidden');
        body.style.setProperty('overflow', 'hidden');
        body.style.setProperty('position', 'fixed');
        body.style.setProperty('top', `-${scrollLock.y}px`);
        body.style.setProperty('left', '0');
        body.style.setProperty('right', '0');
        body.style.setProperty('width', '100%');
        body.style.setProperty('padding-right', `${bodyPadding + scrollbarWidth}px`);
    };

    const unlockScroll = () => {
        if (!scrollLock) return;
        const previous = scrollLock;
        scrollLock = null;
        restoreStyles(document.documentElement, previous.root);
        restoreStyles(document.body, previous.body);
        window.scrollTo({ left: previous.x, top: previous.y, behavior: 'instant' });
    };

    document.querySelectorAll('[data-measurement-guide]').forEach((trigger) => {
        trigger.addEventListener('click', () => {
            const template = document.querySelector(`[data-measurement-guide-template="${CSS.escape(trigger.dataset.measurementGuide ?? '')}"]`);
            if (!(template instanceof HTMLTemplateElement) || !(title instanceof HTMLElement) || !(content instanceof HTMLElement) || typeof dialog.showModal !== 'function') return;

            returnFocus = trigger;
            title.textContent = trigger.dataset.measurementGuideTitle ?? 'Measurement guide';
            content.replaceChildren(template.content.cloneNode(true));
            icons.forEach(icon => { icon.hidden = icon.dataset.measurementGuideIcon !== trigger.dataset.measurementGuide; });
            // Native showModal supplies modal semantics and makes the background inert.
            if (!dialog.open) dialog.showModal();
            lockScroll();
            content.scrollTop = 0;
            closeButtons[0]?.focus({ preventScroll: true });
        });
    });

    closeButtons.forEach(button => button.addEventListener('click', () => dialog.close()));
    dialog.addEventListener('cancel', event => {
        event.preventDefault();
        dialog.close();
    });
    dialog.addEventListener('keydown', event => {
        if (event.key !== 'Tab') return;
        const focusable = [...dialog.querySelectorAll('button:not([disabled]), a[href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])')]
            .filter(element => element.getClientRects().length > 0 && !element.closest('[hidden], [inert]'));
        const first = focusable[0];
        const last = focusable.at(-1);
        if (first && (event.shiftKey && document.activeElement === first || !event.shiftKey && document.activeElement === last)) {
            event.preventDefault();
            (event.shiftKey ? last : first).focus({ preventScroll: true });
        }
    });
    dialog.addEventListener('close', () => {
        unlockScroll();
        if (returnFocus instanceof HTMLElement && returnFocus.isConnected) returnFocus.focus({ preventScroll: true });
        returnFocus = null;
    });
}
