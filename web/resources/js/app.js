import './navigation';

// Reveal content once, with a fully visible fallback when motion or observers are unavailable.
const motionPreference = window.matchMedia('(prefers-reduced-motion: reduce)');
const revealElements = document.querySelectorAll('.carepulse-experience [data-reveal]');
if (!motionPreference.matches && 'IntersectionObserver' in window && revealElements.length) {
    const revealObserver = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (!entry.isIntersecting) return;
            entry.target.classList.remove('reveal-pending');
            revealObserver.unobserve(entry.target);
        });
    }, { threshold: 0.08 });

    revealElements.forEach((element) => {
        element.classList.add('reveal-pending');
        revealObserver.observe(element);
    });
    motionPreference.addEventListener('change', (event) => {
        if (!event.matches) return;
        revealElements.forEach((element) => element.classList.remove('reveal-pending'));
        revealObserver.disconnect();
    });
}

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

const passwordRuleChecks = (value) => ({
    length: [...value].length >= 8,
    lowercase: /[a-z]/.test(value),
    uppercase: /[A-Z]/.test(value),
    number: /[0-9]/.test(value),
    special: /[\x21-\x2F\x3A-\x40\x5B-\x60\x7B-\x7E]/.test(value),
});

document.querySelectorAll('[data-password-policy]').forEach((passwordInput) => {
    if (!(passwordInput instanceof HTMLInputElement)) return;

    const form = passwordInput.form;
    const checklist = form?.querySelector('[data-password-checklist]');
    const progress = checklist?.querySelector('[data-password-progress]');
    const progressFill = checklist?.querySelector('[data-password-progress-fill]');
    const progressText = checklist?.querySelector('[data-password-progress-text]');
    const confirmationInput = form?.querySelector(
        `[data-password-confirmation-for="${passwordInput.id}"]`,
    );
    const mismatchMessage = confirmationInput
        ? document.getElementById(confirmationInput.getAttribute('data-password-mismatch-message-id') || 'password-confirmation-mismatch')
        : null;

    const updateConfirmation = () => {
        if (!(confirmationInput instanceof HTMLInputElement)) return;

        const mismatch = confirmationInput.value.length > 0
            && confirmationInput.value !== passwordInput.value;
        const message = 'Your password confirmation does not match.';

        confirmationInput.setCustomValidity(mismatch ? message : '');
        if (mismatch) {
            confirmationInput.setAttribute('aria-invalid', 'true');
        } else if (!confirmationInput.closest('.field')?.querySelector('.field-error')) {
            confirmationInput.removeAttribute('aria-invalid');
        }

        if (mismatchMessage instanceof HTMLElement) {
            mismatchMessage.hidden = !mismatch;

            const describedBy = new Set(
                (confirmationInput.getAttribute('aria-describedby') || '')
                    .split(/\s+/)
                    .filter(Boolean),
            );
            if (mismatch) {
                describedBy.add(mismatchMessage.id);
            } else {
                describedBy.delete(mismatchMessage.id);
            }
            if (describedBy.size) {
                confirmationInput.setAttribute('aria-describedby', [...describedBy].join(' '));
            } else {
                confirmationInput.removeAttribute('aria-describedby');
            }
        }
    };

    const updatePassword = () => {
        const checks = passwordRuleChecks(passwordInput.value);
        const count = Object.values(checks).filter(Boolean).length;
        const percentage = count * 20;
        const progressLabel = `${count} of 5 requirements met — ${percentage}%`;
        const progressColors = [
            'transparent',
            '#852f31',
            '#c05621',
            '#a16207',
            '#5c8a45',
            'var(--cp-success)',
        ];

        if (checklist instanceof HTMLElement) {
            Object.entries(checks).forEach(([rule, met]) => {
                const item = checklist.querySelector(`[data-password-requirement="${rule}"]`);
                if (!(item instanceof HTMLElement)) return;

                item.dataset.met = String(met);
                item.querySelector('[data-password-requirement-icon]').textContent = met ? '✓' : '✕';
                item.querySelector('[data-password-requirement-status]').textContent = met ? 'Met' : 'Not met';
            });
        }

        if (progress instanceof HTMLElement) {
            progress.setAttribute('aria-valuenow', String(percentage));
            progress.setAttribute('aria-valuetext', progressLabel);
        }
        if (progressFill instanceof HTMLElement) {
            progressFill.style.width = `${percentage}%`;
            progressFill.style.backgroundColor = progressColors[count];
        }
        if (progressText instanceof HTMLElement) progressText.textContent = progressLabel;

        passwordInput.setCustomValidity(count === 5
            ? ''
            : 'Your password must meet all five requirements.');
        updateConfirmation();
    };

    passwordInput.addEventListener('input', updatePassword);
    passwordInput.addEventListener('change', updatePassword);
    passwordInput.addEventListener('focus', updatePassword);

    if (confirmationInput instanceof HTMLInputElement) {
        confirmationInput.addEventListener('input', updateConfirmation);
        confirmationInput.addEventListener('change', updateConfirmation);
        confirmationInput.addEventListener('focus', updateConfirmation);
    }

    updatePassword();
});
