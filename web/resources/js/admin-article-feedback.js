export const initializeAdminReplyConfirmation = (documentRef, {
    HTMLFormElementClass = globalThis.HTMLFormElement,
    HTMLDialogElementClass = globalThis.HTMLDialogElement,
    HTMLInputElementClass = globalThis.HTMLInputElement,
    HTMLButtonElementClass = globalThis.HTMLButtonElement,
    HTMLTextAreaElementClass = globalThis.HTMLTextAreaElement,
    HTMLSelectElementClass = globalThis.HTMLSelectElement,
    HTMLElementClass = globalThis.HTMLElement,
} = {}) => {
    const replyForm = documentRef.querySelector('[data-admin-reply-form]');
    const replyDialog = documentRef.querySelector('[data-reply-confirmation]');

    if (!(replyForm instanceof HTMLFormElementClass) || !(replyDialog instanceof HTMLDialogElementClass)) return;
    const templateSelect = replyForm.querySelector('[data-reply-template]');
    const replyText = replyForm.querySelector('[data-reply-text]');
    const replyCount = replyForm.querySelector('[data-reply-count]');
    const confirmedInput = replyForm.querySelector('[data-send-confirmed]');
    const confirmButton = replyDialog.querySelector('[data-confirm-reply]');
    const cancelButton = replyDialog.querySelector('[data-cancel-reply]');
    let confirmed = false;
    let submissionStarted = false;

    const updateCount = () => {
        if (replyText instanceof HTMLTextAreaElementClass && replyCount instanceof HTMLElementClass) {
            replyCount.textContent = `${replyText.value.length} / ${Number(replyText.maxLength).toLocaleString()}`;
        }
    };

    if (templateSelect instanceof HTMLSelectElementClass && replyText instanceof HTMLTextAreaElementClass) {
        templateSelect.addEventListener('change', () => {
            const content = templateSelect.selectedOptions[0]?.dataset.content ?? '';
            replyText.value = content;
            updateCount();
            replyText.focus();
        });
        replyText.addEventListener('input', updateCount);
        updateCount();
    }

    replyForm.addEventListener('submit', (event) => {
        if (confirmed) {
            confirmed = false;
            submissionStarted = true;
            return;
        }

        event.preventDefault();
        if (!replyForm.reportValidity()) return;
        replyDialog.showModal();
    });

    confirmButton?.addEventListener('click', () => {
        if (submissionStarted || !(confirmedInput instanceof HTMLInputElementClass)) return;
        confirmedInput.value = '1';
        confirmed = true;
        replyDialog.close();
        const submitButton = replyForm.querySelector('[type="submit"]');
        if (submitButton instanceof HTMLButtonElementClass || submitButton instanceof HTMLInputElementClass) {
            replyForm.requestSubmit(submitButton);
        } else {
            replyForm.requestSubmit();
        }
    });

    cancelButton?.addEventListener('click', () => {
        if (confirmedInput instanceof HTMLInputElementClass) confirmedInput.value = '0';
        replyDialog.close();
    });

    replyDialog.addEventListener('cancel', () => {
        if (confirmedInput instanceof HTMLInputElementClass) confirmedInput.value = '0';
    });
};

if (typeof document !== 'undefined') {
    initializeAdminReplyConfirmation(document);
}
