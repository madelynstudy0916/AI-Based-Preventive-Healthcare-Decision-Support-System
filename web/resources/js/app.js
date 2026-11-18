import './navigation';
import './assessment';
import './lifestyle-assessment';
import './admin-dashboard';
import './recommendation-methodology';
import './model-evaluation';
import './developer-profiles';
import './logout-confirmation';
import './confirmation-dialog';
import './measurement-guidance';
import './blood-pressure-ocr';

const supportedThemes = new Set(['light', 'dark']);

const syncThemePicker = (picker, theme) => {
    picker.dataset.currentTheme = theme;
    picker.querySelectorAll('[data-theme-option]').forEach((option) => {
        if (!(option instanceof HTMLInputElement)) return;
        option.checked = option.value === theme;
        option.closest('[data-theme-option-card]')?.toggleAttribute('data-selected', option.checked);
    });
};

const showThemeFeedback = (feedback, message, type) => {
    if (!(feedback instanceof HTMLElement)) return;

    feedback.hidden = !message;
    feedback.textContent = message;
    feedback.classList.toggle('is-error', type === 'error');
    feedback.classList.toggle('is-success', type === 'success');
    feedback.setAttribute('role', type === 'error' ? 'alert' : 'status');
};

const initializeThemePreference = (root) => root.querySelectorAll('[data-theme-picker]').forEach((picker) => {
    if (!(picker instanceof HTMLElement) || picker.dataset.themeInitialized === 'true') return;
    picker.dataset.themeInitialized = 'true';

    const options = [...picker.querySelectorAll('[data-theme-option]')]
        .filter((option) => option instanceof HTMLInputElement && supportedThemes.has(option.value));
    const feedback = picker.querySelector('[data-theme-feedback]');
    const updateUrl = picker.dataset.themeUpdateUrl;
    const initialTheme = supportedThemes.has(document.documentElement.dataset.theme)
        ? document.documentElement.dataset.theme
        : 'light';

    syncThemePicker(picker, initialTheme);
    if (!(updateUrl && options.length)) return;

    options.forEach((option) => option.addEventListener('change', async () => {
        if (!option.checked || picker.dataset.themeSaving === 'true') return;

        const previousTheme = picker.dataset.currentTheme || initialTheme;
        const selectedTheme = option.value;
        document.documentElement.dataset.theme = selectedTheme;
        syncThemePicker(picker, selectedTheme);
        picker.dataset.themeSaving = 'true';
        picker.setAttribute('aria-busy', 'true');
        options.forEach((themeOption) => { themeOption.disabled = true; });
        showThemeFeedback(feedback, 'Saving appearance preference…', 'success');

        try {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
            const response = await fetch(updateUrl, {
                method: 'PATCH',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
                },
                body: JSON.stringify({ theme: selectedTheme }),
            });

            const payload = await response.json().catch(() => ({}));
            if (!response.ok) {
                throw new Error(payload.message || 'We could not save your appearance preference.');
            }

            const savedTheme = supportedThemes.has(payload.theme) ? payload.theme : selectedTheme;
            document.documentElement.dataset.theme = savedTheme;
            syncThemePicker(picker, savedTheme);
            showThemeFeedback(feedback, payload.message || 'Appearance preference saved.', 'success');
        } catch (error) {
            document.documentElement.dataset.theme = previousTheme;
            syncThemePicker(picker, previousTheme);
            showThemeFeedback(feedback, error instanceof Error
                ? `${error.message} Your previous theme has been restored.`
                : 'We could not save your appearance preference. Your previous theme has been restored.', 'error');
        } finally {
            picker.dataset.themeSaving = 'false';
            picker.removeAttribute('aria-busy');
            options.forEach((themeOption) => { themeOption.disabled = false; });
        }
    }));
});

initializeThemePreference(document);

// Reveal content once, with a fully visible fallback when motion or observers are unavailable.
const motionPreference = window.matchMedia('(prefers-reduced-motion: reduce)');
const revealElements = document.querySelectorAll('.carepulse-experience [data-reveal]');
if (!motionPreference.matches && 'IntersectionObserver' in window && revealElements.length) {
    try {
        const revealObserver = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (!entry.isIntersecting) return;
                entry.target.classList.remove('reveal-pending');
                revealObserver.unobserve(entry.target);
            });
        }, { threshold: 0.08 });

        revealElements.forEach((element) => revealObserver.observe(element));
        revealElements.forEach((element) => element.classList.add('reveal-pending'));
        motionPreference.addEventListener('change', (event) => {
            if (!event.matches) return;
            revealElements.forEach((element) => element.classList.remove('reveal-pending'));
            revealObserver.disconnect();
        });
    } catch {
        revealElements.forEach((element) => element.classList.remove('reveal-pending'));
    }
}

document.addEventListener('submit', (event) => {
    if (event.defaultPrevented) return;
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || form.method.toLowerCase() === 'dialog') return;
    if (form.matches('[data-confirm-logout]') && form.dataset.logoutConfirmed !== 'true') return;
    if (form.matches('[data-confirm-action]') && form.dataset.confirmed !== 'true') return;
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

const connectFormErrors = (root) => {
    root.querySelectorAll('form .error, form .error-text, form .field-error').forEach((message) => {
        const previousElement = message.previousElementSibling;
        const control = previousElement?.matches('input, select, textarea')
            ? previousElement
            : previousElement?.matches('.password-input-wrap')
                ? previousElement.querySelector('input, select, textarea')
                : null;
        if (!(control instanceof HTMLInputElement || control instanceof HTMLSelectElement || control instanceof HTMLTextAreaElement)) return;

        if (!message.id) message.id = `${control.id || control.name}-error`;
        control.setAttribute('aria-invalid', 'true');
        const describedBy = new Set((control.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean));
        describedBy.add(message.id);
        control.setAttribute('aria-describedby', [...describedBy].join(' '));
    });
};

connectFormErrors(document);

document.addEventListener('click', (event) => {
    const toggle = event.target instanceof Element
        ? event.target.closest('[data-password-visibility-toggle]')
        : null;
    if (!(toggle instanceof HTMLButtonElement)) return;

    const inputId = toggle.getAttribute('aria-controls');
    const input = inputId ? document.getElementById(inputId) : null;
    if (!(input instanceof HTMLInputElement)) return;

    const visible = input.type === 'password';
    const fieldLabel = toggle.dataset.passwordVisibilityLabel || 'password';
    input.type = visible ? 'text' : 'password';
    toggle.setAttribute('aria-pressed', String(visible));
    toggle.setAttribute('aria-label', `${visible ? 'Hide' : 'Show'} ${fieldLabel}`);
});

const passwordRuleChecks = (value) => ({
    length: [...value].length >= 8,
    lowercase: /[a-z]/.test(value),
    uppercase: /[A-Z]/.test(value),
    number: /[0-9]/.test(value),
    special: /[\x21-\x2F\x3A-\x40\x5B-\x60\x7B-\x7E]/.test(value),
});

const initializePasswordPolicies = (root) => root.querySelectorAll('[data-password-policy]').forEach((passwordInput) => {
    if (!(passwordInput instanceof HTMLInputElement)) return;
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
                const icon = item.querySelector('[data-password-requirement-icon]');
                const status = item.querySelector('[data-password-requirement-status]');
                if (icon) icon.textContent = met ? '✓' : '✕';
                if (status) status.textContent = met ? 'Met' : 'Not met';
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

initializePasswordPolicies(document);

const initializeDietaryRestrictions = (root) => root.querySelectorAll('[data-dietary-restrictions]').forEach((group) => {
    const inputs = [...group.querySelectorAll('input[type="checkbox"][name="dietary_restrictions[]"]')];
    const noneInput = inputs.find((input) => input.value === 'none');
    const otherInput = inputs.find((input) => input.value === 'other');
    const otherField = group.querySelector('[data-dietary-other-field]');
    const otherText = group.querySelector('[data-dietary-other-input]');

    if (!(noneInput instanceof HTMLInputElement)) return;

    const sync = (changedInput = null) => {
        const actualRestrictions = inputs.filter((input) => input !== noneInput && input.checked);

        if (changedInput === noneInput && noneInput.checked) {
            actualRestrictions.forEach((input) => {
                input.checked = false;
            });
        } else if (actualRestrictions.length > 0) {
            noneInput.checked = false;
        }

        const otherSelected = otherInput instanceof HTMLInputElement && otherInput.checked;
        if (otherField instanceof HTMLElement) {
            otherField.hidden = !otherSelected;
            otherField.setAttribute('aria-hidden', String(!otherSelected));
        }
        if (!otherSelected && otherText instanceof HTMLInputElement) {
            otherText.value = '';
        }
    };

    inputs.forEach((input) => input.addEventListener('change', () => sync(input)));
    sync();
});

initializeDietaryRestrictions(document);

const authPage = document.querySelector('[data-auth-page]');
if (authPage instanceof HTMLElement) {
    const authModes = new Set(['login', 'register', 'forgot', 'reset', 'verify']);
    const authTransitionDuration = 360;
    let transitionInProgress = false;
    let queuedHistoryUrl = null;

    window.history.replaceState(
        { ...(window.history.state || {}), carePulseAuth: true },
        '',
        window.location.href,
    );

    const wait = (milliseconds) => new Promise((resolve) => window.setTimeout(resolve, milliseconds));

    const processQueuedHistory = () => {
        if (!queuedHistoryUrl) return;

        const nextUrl = queuedHistoryUrl;
        queuedHistoryUrl = null;
        void installAuthPage(nextUrl);
    };

    const installAuthPage = async (url, { addHistoryEntry = false } = {}) => {
        if (transitionInProgress) return;

        const sourceUrl = window.location.href;
        const target = new URL(url, window.location.href);
        if (target.origin !== window.location.origin) {
            window.location.assign(target.href);
            return;
        }

        transitionInProgress = true;
        authPage.setAttribute('aria-busy', 'true');

        let response;
        try {
            response = await fetch(target.href, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
        } catch {
            if (addHistoryEntry) {
                window.location.assign(target.href);
            } else {
                window.location.reload();
            }
            return;
        }

        const responseUrl = new URL(response.url, target.href);
        if (!response.ok || responseUrl.origin !== window.location.origin) {
            if (addHistoryEntry) {
                window.location.assign(target.href);
            } else {
                window.location.reload();
            }
            return;
        }

        const responseHtml = await response.text();
        const nextDocument = new DOMParser().parseFromString(responseHtml, 'text/html');
        const nextPage = nextDocument.querySelector('[data-auth-page]');
        const nextFrame = nextPage?.querySelector('.auth-form-frame');
        const nextMode = nextPage?.getAttribute('data-auth-mode');
        const currentFrame = authPage.querySelector('.auth-form-frame');
        const currentMode = authPage.getAttribute('data-auth-mode');

        if (!(nextPage instanceof HTMLElement)
            || !(nextFrame instanceof HTMLElement)
            || !nextMode
            || !authModes.has(nextMode)
            || !(currentFrame instanceof HTMLElement)) {
            if (addHistoryEntry) {
                window.location.assign(target.href);
            } else {
                window.location.reload();
            }
            return;
        }

        if (addHistoryEntry && window.location.href !== sourceUrl) {
            transitionInProgress = false;
            processQueuedHistory();
            return;
        }

        if (addHistoryEntry) {
            window.history.pushState({ carePulseAuth: true }, '', responseUrl.href);
        } else if (responseUrl.href !== window.location.href) {
            window.history.replaceState({ carePulseAuth: true }, '', responseUrl.href);
        }

        if (nextDocument.title) document.title = nextDocument.title;

        const isGoingToForgot = nextMode === 'forgot' && currentMode !== 'forgot';
        const isReturningFromForgot = currentMode === 'forgot' && nextMode !== 'forgot';
        const reducedMotion = motionPreference.matches;
        const totalDuration = reducedMotion ? 0 : authTransitionDuration;
        const swapDelay = reducedMotion ? 0 : 170;

        authPage.classList.remove(...[...authModes].map((mode) => `auth-page--${mode}`));
        authPage.classList.add(`auth-page--${nextMode}`);
        authPage.dataset.authMode = nextMode;

        currentFrame.classList.remove(
            'auth-form-frame--leaving',
            'auth-form-frame--leaving-up',
            'auth-form-frame--leaving-down',
        );
        currentFrame.classList.add(
            isGoingToForgot
                ? 'auth-form-frame--leaving-up'
                : isReturningFromForgot
                    ? 'auth-form-frame--leaving-down'
                    : 'auth-form-frame--leaving',
        );

        const outgoingHeight = currentFrame.getBoundingClientRect().height;
        if (!reducedMotion) {
            currentFrame.style.minHeight = `${outgoingHeight}px`;
        }

        await wait(swapDelay);

        currentFrame.innerHTML = nextFrame.innerHTML;
        currentFrame.className = nextFrame.className;
        if (isGoingToForgot) {
            currentFrame.classList.add('auth-form-frame--enter-from-below');
        } else if (isReturningFromForgot) {
            currentFrame.classList.add('auth-form-frame--enter-from-above');
        } else {
            currentFrame.classList.add('auth-form-frame--entering');
        }

        let incomingHeight = outgoingHeight;
        if (!reducedMotion) {
            currentFrame.style.minHeight = '0px';
            incomingHeight = currentFrame.getBoundingClientRect().height;
            currentFrame.style.minHeight = `${outgoingHeight}px`;
            void currentFrame.offsetHeight;
        }

        connectFormErrors(currentFrame);
        initializePasswordPolicies(currentFrame);

        requestAnimationFrame(() => {
            if (!reducedMotion) {
                currentFrame.style.minHeight = `${incomingHeight}px`;
            }
            currentFrame.classList.remove(
                'auth-form-frame--entering',
                'auth-form-frame--enter-from-above',
                'auth-form-frame--enter-from-below',
            );
        });

        await wait(Math.max(0, totalDuration - swapDelay));
        currentFrame.style.minHeight = '';
        authPage.removeAttribute('aria-busy');
        const heading = currentFrame.querySelector('h1');
        if (heading instanceof HTMLElement) {
            heading.setAttribute('tabindex', '-1');
            heading.focus({ preventScroll: true });
        }
        transitionInProgress = false;
        processQueuedHistory();
    };

    document.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) return;
        const link = event.target.closest('a[data-auth-transition-link]');
        if (!(link instanceof HTMLAnchorElement)
            || event.defaultPrevented
            || event.button !== 0
            || event.metaKey
            || event.ctrlKey
            || event.shiftKey
            || event.altKey
            || link.target
            || link.hasAttribute('download')) return;

        const target = new URL(link.href, window.location.href);
        if (target.origin !== window.location.origin || target.href === window.location.href) return;

        event.preventDefault();
        void installAuthPage(target.href, { addHistoryEntry: true });
    });

    window.addEventListener('popstate', () => {
        if (!document.querySelector('[data-auth-page]')) {
            window.location.reload();
            return;
        }

        if (transitionInProgress) {
            queuedHistoryUrl = window.location.href;
            return;
        }

        void installAuthPage(window.location.href);
    });
}
