//

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || form.method.toLowerCase() === 'dialog') return;
    if (form.dataset.submitting === 'true') {
        event.preventDefault();
        return;
    }

    form.dataset.submitting = 'true';
    form.setAttribute('aria-busy', 'true');
    const submitter = event.submitter;
    if (submitter instanceof HTMLButtonElement || submitter instanceof HTMLInputElement) {
        if (submitter.name) {
            const submittedValue = document.createElement('input');
            submittedValue.type = 'hidden';
            submittedValue.name = submitter.name;
            submittedValue.value = submitter.value;
            form.append(submittedValue);
        }
        submitter.disabled = true;
        submitter.setAttribute('aria-label', submitter.dataset.loadingLabel || 'Submitting, please wait');
        if (submitter instanceof HTMLButtonElement) {
            submitter.dataset.previousLabel = submitter.textContent || '';
            submitter.textContent = submitter.dataset.loadingLabel || 'Submitting…';
        } else {
            submitter.dataset.previousLabel = submitter.value;
            submitter.value = submitter.dataset.loadingLabel || 'Submitting…';
        }
        submitter.classList.add('button-loading');
    }
}, true);

document.querySelectorAll('form .error, form .error-text, form .field-error').forEach((message) => {
    const control = message.previousElementSibling;
    if (!(control instanceof HTMLInputElement || control instanceof HTMLSelectElement || control instanceof HTMLTextAreaElement)) return;

    if (!message.id) message.id = `${control.id || control.name}-error`;
    control.setAttribute('aria-invalid', 'true');
    const describedBy = new Set((control.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean));
    describedBy.add(message.id);
    control.setAttribute('aria-describedby', [...describedBy].join(' '));
});
