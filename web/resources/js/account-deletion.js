const initializeAccountDeletion = (root) => {
    const dialog = root.querySelector('[data-account-delete-dialog]');
    const openButton = root.querySelector('[data-account-delete-open]');
    const cancelButton = root.querySelector('[data-account-delete-cancel]');
    const form = root.querySelector('[data-account-delete-form]');
    const password = root.querySelector('[data-account-delete-password]');
    const confirmation = root.querySelector('[data-account-delete-confirmation]');
    const submit = root.querySelector('[data-account-delete-submit]');

    if (!(dialog instanceof HTMLDialogElement)
        || !(openButton instanceof HTMLButtonElement)
        || !(form instanceof HTMLFormElement)
        || !(password instanceof HTMLInputElement)
        || !(confirmation instanceof HTMLInputElement)
        || !(submit instanceof HTMLButtonElement)) return;

    const updateSubmitState = () => {
        submit.disabled = password.value.length === 0 || confirmation.value !== 'DELETE';
    };

    const openDialog = () => {
        if (typeof dialog.showModal !== 'function') return;

        dialog.showModal();
        document.body.classList.add('account-delete-open');
        password.focus();
    };

    const clearSensitiveFields = () => {
        password.value = '';
        confirmation.value = '';
        password.removeAttribute('aria-invalid');
        confirmation.removeAttribute('aria-invalid');
        updateSubmitState();
    };

    openButton.addEventListener('click', () => {
        openDialog();
    });

    cancelButton?.addEventListener('click', () => dialog.close('cancel'));
    dialog.addEventListener('close', () => {
        document.body.classList.remove('account-delete-open');
        clearSensitiveFields();
        openButton.focus();
    });

    password.addEventListener('input', updateSubmitState);
    confirmation.addEventListener('input', updateSubmitState);
    form.addEventListener('submit', (event) => {
        if (password.value.length === 0 || confirmation.value !== 'DELETE') {
            updateSubmitState();
            event.preventDefault();
        }
    });

    updateSubmitState();
    if (dialog.hasAttribute('data-open-on-load') && typeof dialog.showModal === 'function') {
        openDialog();
        const firstInvalidField = dialog.querySelector('[aria-invalid="true"]');
        (firstInvalidField instanceof HTMLElement ? firstInvalidField : password).focus();
    }
};

initializeAccountDeletion(document);
