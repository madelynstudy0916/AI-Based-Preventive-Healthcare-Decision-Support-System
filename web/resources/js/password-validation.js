const passwordRuleChecks = (value) => ({
    length: [...value].length >= 8,
    lowercase: /[a-z]/.test(value),
    uppercase: /[A-Z]/.test(value),
    number: /[0-9]/.test(value),
    special: /[\x21-\x2F\x3A-\x40\x5B-\x60\x7B-\x7E]/.test(value),
});

const setDescribedBy = (input, id, enabled) => {
    if (!input || !id) return;

    const describedBy = new Set(
        (input.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean),
    );
    if (enabled) {
        describedBy.add(id);
    } else {
        describedBy.delete(id);
    }

    if (describedBy.size) {
        input.setAttribute('aria-describedby', [...describedBy].join(' '));
    } else {
        input.removeAttribute('aria-describedby');
    }
};

const setInvalid = (input, invalid) => {
    const field = input?.closest('.form-field');
    const hasServerError = [...(field?.querySelectorAll('[data-password-server-error]') ?? [])]
        .some((message) => !message.hidden);
    if (invalid || hasServerError) {
        input.setAttribute('aria-invalid', 'true');
    } else {
        input.removeAttribute('aria-invalid');
    }
};

export const initializePasswordPolicies = (root, {
    documentRef = globalThis.document,
    windowRef = globalThis.window,
} = {}) => root.querySelectorAll('[data-password-policy]').forEach((passwordInput) => {
    if (!passwordInput || passwordInput.tagName !== 'INPUT') return;
    if (passwordInput.dataset.passwordPolicyInitialized === 'true') return;
    passwordInput.dataset.passwordPolicyInitialized = 'true';

    const form = passwordInput.form;
    const checklist = form?.querySelector('[data-password-checklist]');
    const progress = checklist?.querySelector('[data-password-progress]');
    const progressFill = checklist?.querySelector('[data-password-progress-fill]');
    const progressText = checklist?.querySelector('[data-password-progress-text]');
    const confirmationInput = form?.querySelector(
        `[data-password-confirmation-for="${passwordInput.id}"]`,
    );
    const mismatchMessage = confirmationInput
        ? form.querySelector(confirmationInput.getAttribute('data-password-mismatch-message-id')
            ? `#${confirmationInput.getAttribute('data-password-mismatch-message-id')}`
            : '#password-confirmation-mismatch')
        : null;
    const currentPasswordInput = form?.querySelector(
        `[data-current-password-for="${passwordInput.id}"]`,
    );
    const equalityMessage = currentPasswordInput
        ? form.querySelector(`[data-password-equality-message-for="${passwordInput.id}"]`)
        : null;
    const errorSummary = form?.querySelector('[data-password-error-summary]');
    const errorSummaryList = errorSummary?.querySelector('[data-password-error-summary-list]');
    let sameAsCurrent = false;
    let confirmationMismatch = false;

    const serverErrorItems = [...(errorSummaryList?.querySelectorAll('[data-password-server-error]') ?? [])];
    let passwordPairEdited = false;

    const updateSummary = () => {
        if (!(errorSummary && errorSummaryList && documentRef?.createElement)) return;

        const clientMessages = [];
        if (sameAsCurrent) clientMessages.push(equalityMessage?.textContent.trim());
        if (confirmationMismatch) clientMessages.push(mismatchMessage?.textContent.trim());
        const serverMessages = serverErrorItems
            .filter((item) => !item.hidden)
            .map((item) => item.textContent.trim());
        const messages = [...new Set([...serverMessages, ...clientMessages].filter(Boolean))];

        errorSummaryList.replaceChildren(...messages.map((message) => {
            const item = documentRef.createElement('li');
            item.textContent = message;

            return item;
        }));
        errorSummary.hidden = messages.length === 0;
    };

    const updateConfirmation = () => {
        if (!confirmationInput || confirmationInput.tagName !== 'INPUT') return;

        confirmationMismatch = confirmationInput.value.length > 0
            && confirmationInput.value !== passwordInput.value;
        const message = 'Your password confirmation does not match.';
        confirmationInput.setCustomValidity(confirmationMismatch ? message : '');
        if (mismatchMessage) {
            mismatchMessage.hidden = !confirmationMismatch;
            setDescribedBy(confirmationInput, mismatchMessage.id, confirmationMismatch);
        }
        setInvalid(confirmationInput, confirmationMismatch);
    };

    const updateEquality = () => {
        if (!currentPasswordInput || currentPasswordInput.tagName !== 'INPUT') return;

        sameAsCurrent = currentPasswordInput.value.length > 0
            && passwordInput.value.length > 0
            && currentPasswordInput.value === passwordInput.value;
        const message = 'Your new password must be different from your current password.';
        if (passwordPairEdited) {
            const staleReuseErrors = [
                ...(passwordInput.closest('.form-field')?.querySelectorAll('[data-password-reuse-error]') ?? []),
                ...serverErrorItems.filter((item) => item.hasAttribute('data-password-reuse-error')),
            ];
            staleReuseErrors.forEach((serverMessage) => {
                serverMessage.hidden = !sameAsCurrent;
                if (serverMessage.id) {
                    setDescribedBy(passwordInput, serverMessage.id, sameAsCurrent);
                }
            });
        }
        const serverReuseMessageIsVisible = [...(passwordInput.closest('.form-field')
            ?.querySelectorAll('[data-password-reuse-error]') ?? [])]
            .some((serverMessage) => !serverMessage.hidden);
        if (equalityMessage) {
            equalityMessage.hidden = !sameAsCurrent || serverReuseMessageIsVisible;
            setDescribedBy(passwordInput, equalityMessage.id, sameAsCurrent && !serverReuseMessageIsVisible);
        }

        const checks = passwordRuleChecks(passwordInput.value);
        const requirementsMet = Object.values(checks).every(Boolean);
        passwordInput.setCustomValidity(sameAsCurrent
            ? message
            : passwordInput.value.length > 0 && !requirementsMet
                ? 'Your password must meet all five requirements.'
                : '');
        setInvalid(passwordInput, sameAsCurrent);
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

        if (checklist) {
            Object.entries(checks).forEach(([rule, met]) => {
                const item = checklist.querySelector(`[data-password-requirement="${rule}"]`);
                if (!item) return;

                item.dataset.met = String(met);
                const icon = item.querySelector('[data-password-requirement-icon]');
                const status = item.querySelector('[data-password-requirement-status]');
                if (icon) icon.textContent = met ? '✓' : '✕';
                if (status) status.textContent = met ? 'Met' : 'Not met';
            });
        }

        if (progress) {
            progress.setAttribute('aria-valuenow', String(percentage));
            progress.setAttribute('aria-valuetext', progressLabel);
        }
        if (progressFill) {
            progressFill.style.width = `${percentage}%`;
            progressFill.style.backgroundColor = progressColors[count];
        }
        if (progressText) progressText.textContent = progressLabel;

        updateEquality();
        updateConfirmation();
        updateSummary();
    };

    const handlePasswordInput = () => {
        if (currentPasswordInput) passwordPairEdited = true;
        updatePassword();
    };
    passwordInput.addEventListener('input', handlePasswordInput);
    passwordInput.addEventListener('change', handlePasswordInput);
    passwordInput.addEventListener('focus', updatePassword);

    if (currentPasswordInput?.tagName === 'INPUT') {
        const handleCurrentPasswordInput = () => {
            passwordPairEdited = true;
            updatePassword();
        };
        ['input', 'change'].forEach((eventName) => currentPasswordInput.addEventListener(eventName, handleCurrentPasswordInput));
        currentPasswordInput.addEventListener('focus', updatePassword);
    }

    if (confirmationInput?.tagName === 'INPUT') {
        const updateConfirmationAndSummary = () => {
            updateConfirmation();
            updateSummary();
        };
        ['input', 'change', 'focus'].forEach((eventName) => {
            confirmationInput.addEventListener(eventName, updateConfirmationAndSummary);
        });
    }

    if (form && currentPasswordInput && confirmationInput) {
        form.addEventListener('submit', (event) => {
            updatePassword();
            if (!sameAsCurrent && !confirmationMismatch) return;

            event.preventDefault();
            (sameAsCurrent ? passwordInput : confirmationInput).reportValidity();
        });
    }

    updatePassword();

    if (errorSummary?.dataset.focusOnLoad === 'true') {
        errorSummary.focus({ preventScroll: true });
        const reducedMotion = windowRef?.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches;
        errorSummary.scrollIntoView?.({
            block: 'start',
            behavior: reducedMotion ? 'auto' : 'smooth',
        });
    }
});
