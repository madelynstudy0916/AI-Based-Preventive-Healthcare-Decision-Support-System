const initializePreferenceGuides = (root = document) => {
    const dialogs = new Map([...root.querySelectorAll('[data-preference-guide-dialog]')]
        .map((dialog) => [dialog.dataset.preferenceGuideDialog, dialog]));
    const openButtons = root.querySelectorAll('[data-preference-guide-open]');
    let activeDialog = null;
    let returnFocus = null;

    if (!dialogs.size || !openButtons.length) return;

    const closeActive = (returnToInvoker = true) => {
        if (!activeDialog?.open) return;
        const dialogToClose = activeDialog;
        const focusTarget = returnFocus;
        activeDialog = null;
        returnFocus = null;
        dialogToClose.close('dismiss');
        if (returnToInvoker && focusTarget instanceof HTMLElement && focusTarget.isConnected) focusTarget.focus();
    };

    openButtons.forEach((button) => button.addEventListener('click', () => {
        const dialog = dialogs.get(button.dataset.preferenceGuideOpen);
        if (!(dialog instanceof HTMLDialogElement) || typeof dialog.showModal !== 'function') return;
        if (activeDialog?.open) closeActive(false);
        activeDialog = dialog;
        returnFocus = button;
        dialog.showModal();
        dialog.querySelector('[data-preference-guide-close]')?.focus();
    }));

    dialogs.forEach((dialog) => {
        dialog.querySelector('[data-preference-guide-close]')?.addEventListener('click', () => closeActive());
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) closeActive();
        });
        dialog.addEventListener('close', () => {
            if (activeDialog !== dialog) return;
            const focusTarget = returnFocus;
            activeDialog = null;
            returnFocus = null;
            if (focusTarget instanceof HTMLElement && focusTarget.isConnected) focusTarget.focus();
        });
    });
};

if (typeof document !== 'undefined') initializePreferenceGuides();

export { initializePreferenceGuides };
