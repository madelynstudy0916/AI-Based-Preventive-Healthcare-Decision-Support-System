const dialog = document.querySelector('[data-confirmation-dialog]');

if (dialog instanceof HTMLDialogElement) {
    const title = dialog.querySelector('[data-confirmation-title]');
    const message = dialog.querySelector('[data-confirmation-message]');
    const cancelButton = dialog.querySelector('[data-confirmation-cancel]');
    const confirmButton = dialog.querySelector('[data-confirmation-submit]');
    let pendingForm = null;
    let pendingSubmitter = null;
    let returnFocus = null;
    let scrollLock = null;

    const rememberStyles = (element, properties) => properties.map(property => [
        property,
        element.style.getPropertyValue(property),
        element.style.getPropertyPriority(property),
    ]);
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
        window.scrollTo({ left: previous.x, top: previous.y, behavior: 'auto' });
    };

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.matches('[data-confirm-action]')) return;
        if (form.dataset.confirmed === 'true') {
            delete form.dataset.confirmed;
            return;
        }
        if (dialog.open || form.dataset.submitting === 'true') {
            event.preventDefault();
            return;
        }
        if (typeof dialog.showModal !== 'function') return;

        event.preventDefault();
        pendingForm = form;
        pendingSubmitter = event.submitter instanceof HTMLElement ? event.submitter : null;
        returnFocus = event.submitter instanceof HTMLElement
            ? event.submitter
            : document.activeElement instanceof HTMLElement
                ? document.activeElement
                : null;
        if (title) title.textContent = form.dataset.confirmTitle || 'Confirm this action';
        if (message) message.textContent = form.dataset.confirmMessage || 'Are you sure you want to continue?';
        if (confirmButton) {
            confirmButton.textContent = form.dataset.confirmLabel || 'Confirm';
            confirmButton.classList.toggle('danger', form.hasAttribute('data-confirm-danger'));
        }
        dialog.showModal();
        lockScroll();
        cancelButton?.focus({ preventScroll: true });
    });

    cancelButton?.addEventListener('click', () => dialog.close('cancel'));

    dialog.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            event.preventDefault();
            dialog.close('cancel');
            return;
        }
        if (event.key !== 'Tab') return;
        if (event.shiftKey && document.activeElement === cancelButton) {
            event.preventDefault();
            confirmButton?.focus();
        } else if (!event.shiftKey && document.activeElement === confirmButton) {
            event.preventDefault();
            cancelButton?.focus({ preventScroll: true });
        }
    });

    confirmButton?.addEventListener('click', () => {
        if (!(pendingForm instanceof HTMLFormElement) || !pendingForm.isConnected) return;
        if (!pendingForm.reportValidity()) return;

        const form = pendingForm;
        const submitter = pendingSubmitter;
        pendingForm = null;
        pendingSubmitter = null;
        const validSubmitter = (submitter instanceof HTMLButtonElement || submitter instanceof HTMLInputElement)
            && submitter.form === form
            && !submitter.disabled
            ? submitter
            : null;

        form.dataset.confirmed = 'true';
        dialog.close('confirm');

        try {
            if (validSubmitter) {
                form.requestSubmit(validSubmitter);
            } else {
                form.requestSubmit();
            }
        } catch (error) {
            delete form.dataset.confirmed;
            delete form.dataset.submitting;
            form.removeAttribute('aria-busy');
            if (submitter instanceof HTMLButtonElement || submitter instanceof HTMLInputElement) {
                submitter.disabled = false;
                submitter.classList.remove('button-loading');
                submitter.removeAttribute('aria-label');
                if (submitter.dataset.previousLabel) {
                    if (submitter instanceof HTMLButtonElement) {
                        submitter.textContent = submitter.dataset.previousLabel;
                    } else {
                        submitter.value = submitter.dataset.previousLabel;
                    }
                    delete submitter.dataset.previousLabel;
                }
            }

            console.error('Confirmed Admin action could not be submitted.', error);
            pendingForm = form;
            pendingSubmitter = submitter;
            if (message) message.textContent = 'The action could not be submitted. Please try again.';
            if (!dialog.open) dialog.showModal();
            cancelButton?.focus();
        }
    });

    dialog.addEventListener('close', () => {
        unlockScroll();
        if (dialog.returnValue !== 'confirm' && returnFocus instanceof HTMLElement && returnFocus.isConnected) {
            returnFocus.focus({ preventScroll: true });
        }
        returnFocus = null;
        if (dialog.returnValue !== 'confirm') {
            pendingForm = null;
            pendingSubmitter = null;
        }
    });
}
