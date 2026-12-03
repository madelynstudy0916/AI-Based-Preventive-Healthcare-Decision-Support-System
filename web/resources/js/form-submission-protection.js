import { beginConditionalLoading } from './conditional-loading-overlay.js';

export const initializeGlobalSubmissionProtection = (documentRef, {
    HTMLFormElementClass = globalThis.HTMLFormElement,
    HTMLButtonElementClass = globalThis.HTMLButtonElement,
    HTMLInputElementClass = globalThis.HTMLInputElement,
    beginLoading = beginConditionalLoading,
} = {}) => {
    documentRef.addEventListener('submit', (event) => {
        if (event.defaultPrevented) return;
        const form = event.target;
        if (!(form instanceof HTMLFormElementClass) || form.method.toLowerCase() === 'dialog') return;
        if (form.matches('[data-async-submit]')) return;
        if (form.matches('[data-confirm-logout]') && form.dataset.logoutConfirmed !== 'true') return;
        if (form.matches('[data-confirm-action]') && form.dataset.confirmed !== 'true') return;

        // Let the form's own confirmation flow decide whether the initial submit is canceled.
        // Once its hidden confirmation value is set, the regular duplicate-submit lock applies.
        if (form.matches('[data-admin-reply-form]')
            && form.querySelector('[data-send-confirmed]')?.value !== '1') return;

        if (form.matches('[data-article-editor]')
            && event.submitter instanceof HTMLButtonElementClass
            && event.submitter.matches('[data-schedule]')) return;

        if (form.dataset.submitting === 'true') {
            event.preventDefault();
            return;
        }

        form.dataset.submitting = 'true';
        form.setAttribute('aria-busy', 'true');
        if (form.matches('[data-loading-overlay]')) {
            beginLoading(form.dataset.loadingMessage || 'Please wait…');
        }
        const submitter = event.submitter;
        if (submitter instanceof HTMLButtonElementClass || submitter instanceof HTMLInputElementClass) {
            if (submitter.name) {
                const submittedValue = documentRef.createElement('input');
                submittedValue.type = 'hidden';
                submittedValue.name = submitter.name;
                submittedValue.value = submitter.value;
                form.append(submittedValue);
            }
            submitter.disabled = true;
            submitter.setAttribute('aria-label', submitter.dataset.loadingLabel || 'Submitting, please wait');
            if (submitter instanceof HTMLButtonElementClass) {
                submitter.dataset.previousLabel = submitter.textContent || '';
                submitter.textContent = submitter.dataset.loadingLabel || 'Submitting…';
            } else {
                submitter.dataset.previousLabel = submitter.value;
                submitter.value = submitter.dataset.loadingLabel || 'Submitting…';
            }
            submitter.classList.add('button-loading');
        }
    }, true);
};
