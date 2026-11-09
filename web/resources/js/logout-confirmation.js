const dialog = document.querySelector('[data-logout-dialog]');

if (dialog instanceof HTMLDialogElement) {
    const cancelButton = dialog.querySelector('[data-logout-cancel]');
    const confirmButton = dialog.querySelector('[data-logout-confirm]');
    let pendingForm = null;
    let returnFocus = null;
    let confirming = false;

    document.addEventListener('submit', (event) => {
        if (event.defaultPrevented) return;
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.matches('[data-confirm-logout]')) return;
        if (form.dataset.logoutConfirmed === 'true') {
            delete form.dataset.logoutConfirmed;
            return;
        }
        if (typeof dialog.showModal !== 'function' || dialog.open) return;

        event.preventDefault();
        pendingForm = form;
        returnFocus = event.submitter instanceof HTMLElement
            ? event.submitter
            : form.querySelector('button[type="submit"], input[type="submit"]');
        dialog.showModal();
        cancelButton?.focus();
    });

    cancelButton?.addEventListener('click', () => dialog.close('cancel'));

    confirmButton?.addEventListener('click', () => {
        if (!(pendingForm instanceof HTMLFormElement) || confirmButton.disabled) return;

        const form = pendingForm;
        pendingForm = null;
        confirming = true;
        confirmButton.disabled = true;
        dialog.close('confirm');

        if (typeof form.requestSubmit === 'function') {
            form.dataset.logoutConfirmed = 'true';
            form.requestSubmit();
        } else {
            form.submit();
        }
    });

    dialog.addEventListener('close', () => {
        if (!confirming && returnFocus instanceof HTMLElement && returnFocus.isConnected) {
            returnFocus.focus();
        }
        returnFocus = null;
        confirming = false;
        if (confirmButton instanceof HTMLButtonElement) confirmButton.disabled = false;
    });
}
