import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import { initializePasswordPolicies } from '../../resources/js/password-validation.js';

class FakeElement {
    constructor(tagName = 'div', id = '') {
        this.tagName = tagName.toUpperCase();
        this.id = id;
        this.dataset = {};
        this.style = {};
        this.attributes = {};
        this.listeners = {};
        this.children = [];
        this.hidden = false;
        this.value = '';
        this.textValue = '';
        this.validationMessage = '';
    }

    get textContent() {
        return this.children.length
            ? this.children.map((child) => child.textContent).join('')
            : this.textValue;
    }

    set textContent(value) {
        this.textValue = String(value);
        this.children = [];
    }

    addEventListener(name, callback) {
        this.listeners[name] = callback;
    }

    trigger(name, event = {}) {
        return this.listeners[name]?.(event);
    }

    setAttribute(name, value) {
        this.attributes[name] = String(value);
    }

    getAttribute(name) {
        return this.attributes[name] ?? null;
    }

    removeAttribute(name) {
        delete this.attributes[name];
    }

    hasAttribute(name) {
        return Object.hasOwn(this.attributes, name);
    }

    setCustomValidity(message) {
        this.validationMessage = message;
    }

    reportValidity() {
        this.reportedValidity = true;
    }

    closest(selector) {
        return selector === '.form-field' ? this.field : null;
    }

    querySelector(selector) {
        return this.selectors?.[selector] ?? this.children.find((child) => `#${child.id}` === selector) ?? null;
    }

    querySelectorAll(selector) {
        if (this.collections?.[selector]) return this.collections[selector];

        if (selector === '[data-password-server-error]') {
            return this.children.filter((child) => child.hasAttribute('data-password-server-error'));
        }
        if (selector === '[data-password-reuse-error]') {
            return this.children.filter((child) => child.hasAttribute('data-password-reuse-error'));
        }
        return [];
    }

    replaceChildren(...children) {
        this.children = children;
    }

    focus(options) {
        this.focused = true;
        this.focusOptions = options;
    }

    scrollIntoView(options) {
        this.scrollOptions = options;
    }
}

function createPasswordForm({ serverError = null, focusOnLoad = false } = {}) {
    const form = new FakeElement('form');
    const currentPassword = new FakeElement('input', 'current_password');
    const newPassword = new FakeElement('input', 'new_password');
    const confirmation = new FakeElement('input', 'password_confirmation');
    const currentField = new FakeElement();
    const newField = new FakeElement();
    const confirmationField = new FakeElement();
    const equalityMessage = new FakeElement('p', 'password-current-equality');
    const mismatchMessage = new FakeElement('p', 'password-confirmation-mismatch');
    equalityMessage.textContent = 'Your new password must be different from your current password.';
    mismatchMessage.textContent = 'Your password confirmation does not match.';
    equalityMessage.hidden = true;
    mismatchMessage.hidden = true;
    currentPassword.field = currentField;
    newPassword.field = newField;
    confirmation.field = confirmationField;
    confirmation.setAttribute('data-password-mismatch-message-id', mismatchMessage.id);
    currentPassword.form = newPassword.form = confirmation.form = form;

    const summary = new FakeElement('div');
    summary.dataset.focusOnLoad = String(focusOnLoad);
    const summaryList = new FakeElement('ul');
    summary.selectors = { '[data-password-error-summary-list]': summaryList };
    const serverErrorNodes = [];
    if (serverError) {
        const summaryError = new FakeElement('li');
        summaryError.textContent = serverError;
        summaryError.setAttribute('data-password-server-error', '');
        if (serverError === 'Your new password must be different from your current password.') {
            summaryError.setAttribute('data-password-reuse-error', '');
        }
        summaryList.children.push(summaryError);
        serverErrorNodes.push(summaryError);

        const fieldError = new FakeElement('span', 'password-error');
        fieldError.textContent = serverError;
        fieldError.setAttribute('data-password-server-error', '');
        if (serverError === 'Your new password must be different from your current password.') {
            fieldError.setAttribute('data-password-reuse-error', '');
        }
        newField.children.push(fieldError);
        serverErrorNodes.push(fieldError);
    }
    summaryList.collections = {
        '[data-password-server-error]': summaryList.children,
    };

    const requirements = ['length', 'lowercase', 'uppercase', 'number', 'special'].map((rule) => {
        const item = new FakeElement('li');
        item.dataset.passwordRequirement = rule;
        const icon = new FakeElement('span');
        const status = new FakeElement('span');
        item.selectors = {
            '[data-password-requirement-icon]': icon,
            '[data-password-requirement-status]': status,
        };
        return [rule, item];
    });
    const checklist = new FakeElement('section');
    checklist.selectors = {
        '[data-password-progress]': new FakeElement(),
        '[data-password-progress-fill]': new FakeElement(),
        '[data-password-progress-text]': new FakeElement(),
        ...Object.fromEntries(requirements.map(([rule, item]) => [`[data-password-requirement="${rule}"]`, item])),
    };
    form.selectors = {
        '[data-password-checklist]': checklist,
        '[data-password-confirmation-for="new_password"]': confirmation,
        '#password-confirmation-mismatch': mismatchMessage,
        '[data-current-password-for="new_password"]': currentPassword,
        '[data-password-equality-message-for="new_password"]': equalityMessage,
        '[data-password-error-summary]': summary,
    };
    form.addEventListener('submit', (event) => {
        form.submitHandler?.(event);
    });
    const inputsRoot = {
        querySelectorAll: () => [newPassword],
    };
    const documentRef = {
        createElement: (tagName) => new FakeElement(tagName),
    };

    initializePasswordPolicies(inputsRoot, {
        documentRef,
        windowRef: { matchMedia: () => ({ matches: false }) },
    });

    return {
        form,
        currentPassword,
        newPassword,
        confirmation,
        equalityMessage,
        mismatchMessage,
        summary,
        summaryList,
        requirements,
        serverErrorNodes,
    };
}

const errorTexts = (summaryList) => summaryList.children.map((item) => item.textContent);

test('equal non-empty current and new passwords show the error before confirmation', () => {
    const ui = createPasswordForm();
    ui.currentPassword.value = 'SecurePass123!';
    ui.newPassword.value = 'SecurePass123!';

    ui.newPassword.trigger('input');

    assert.equal(ui.equalityMessage.hidden, false);
    assert.equal(ui.newPassword.validationMessage, 'Your new password must be different from your current password.');
    assert.equal(ui.newPassword.getAttribute('aria-invalid'), 'true');
    assert.equal(ui.summary.hidden, false);
    assert.deepEqual(errorTexts(ui.summaryList), ['Your new password must be different from your current password.']);
});

test('the equality error clears immediately when either value differs', () => {
    const ui = createPasswordForm();
    ui.currentPassword.value = 'SecurePass123!';
    ui.newPassword.value = 'SecurePass123!';
    ui.newPassword.trigger('input');

    ui.newPassword.value = 'NewPass456!';
    ui.newPassword.trigger('input');

    assert.equal(ui.equalityMessage.hidden, true);
    assert.equal(ui.newPassword.validationMessage, '');
    assert.equal(ui.newPassword.getAttribute('aria-invalid'), null);
    assert.equal(ui.summary.hidden, true);

    ui.newPassword.value = 'SecurePass123!';
    ui.newPassword.trigger('input');
    ui.currentPassword.value = 'DifferentPass456!';
    ui.currentPassword.trigger('input');
    assert.equal(ui.equalityMessage.hidden, true);
});

test('empty current or new password values do not trigger equality feedback', () => {
    const ui = createPasswordForm();
    ui.currentPassword.value = '';
    ui.newPassword.value = '';
    ui.newPassword.trigger('input');
    assert.equal(ui.equalityMessage.hidden, true);

    ui.currentPassword.value = 'SecurePass123!';
    ui.newPassword.value = '';
    ui.currentPassword.trigger('input');
    assert.equal(ui.equalityMessage.hidden, true);

    ui.currentPassword.value = '';
    ui.newPassword.value = 'SecurePass123!';
    ui.currentPassword.trigger('input');
    assert.equal(ui.equalityMessage.hidden, true);
});

test('confirmation mismatch appears only after confirmation input and clears when corrected', () => {
    const ui = createPasswordForm();
    ui.newPassword.value = 'SecurePass123!';
    ui.newPassword.trigger('input');
    assert.equal(ui.mismatchMessage.hidden, true);

    ui.confirmation.value = 'DifferentPass456!';
    ui.confirmation.trigger('input');
    assert.equal(ui.mismatchMessage.hidden, false);
    assert.equal(ui.confirmation.validationMessage, 'Your password confirmation does not match.');

    ui.confirmation.value = 'SecurePass123!';
    ui.confirmation.trigger('input');
    assert.equal(ui.mismatchMessage.hidden, true);
    assert.equal(ui.confirmation.validationMessage, '');
    assert.equal(ui.confirmation.getAttribute('aria-invalid'), null);
});

test('new-password edits re-evaluate an already-entered confirmation and both errors can coexist', () => {
    const ui = createPasswordForm();
    ui.currentPassword.value = 'SecurePass123!';
    ui.newPassword.value = 'SecurePass123!';
    ui.confirmation.value = 'OtherPass456!';
    ui.newPassword.trigger('input');

    assert.equal(ui.equalityMessage.hidden, false);
    assert.equal(ui.mismatchMessage.hidden, false);
    assert.deepEqual(errorTexts(ui.summaryList), [
        'Your new password must be different from your current password.',
        'Your password confirmation does not match.',
    ]);

    ui.confirmation.value = 'SecurePass123!';
    ui.confirmation.trigger('input');
    assert.equal(ui.mismatchMessage.hidden, true);
    assert.equal(ui.equalityMessage.hidden, false);
    assert.deepEqual(errorTexts(ui.summaryList), [
        'Your new password must be different from your current password.',
    ]);
});

test('repeated server and client equality errors appear once and focus only server-rendered errors', () => {
    const reuseMessage = 'Your new password must be different from your current password.';
    const ui = createPasswordForm({ serverError: reuseMessage, focusOnLoad: true });

    assert.equal(ui.summary.focused, true);
    assert.deepEqual(ui.summary.scrollOptions, { block: 'start', behavior: 'smooth' });
    ui.currentPassword.value = 'SecurePass123!';
    ui.newPassword.value = 'SecurePass123!';
    ui.newPassword.trigger('input');
    assert.deepEqual(errorTexts(ui.summaryList), [reuseMessage]);
    assert.equal(ui.equalityMessage.hidden, true);
    assert.equal(ui.newPassword.getAttribute('aria-describedby'), 'password-error');

    ui.newPassword.value = 'NewPass456!';
    ui.newPassword.trigger('input');
    assert.equal(ui.summary.hidden, true);
    assert.equal(ui.newPassword.getAttribute('aria-describedby'), null);
});

test('active client errors prevent submission while valid input is not intercepted', () => {
    const ui = createPasswordForm();
    ui.currentPassword.value = 'SecurePass123!';
    ui.newPassword.value = 'SecurePass123!';
    ui.newPassword.trigger('input');
    const invalidSubmit = { prevented: false, preventDefault() { this.prevented = true; } };
    ui.form.trigger('submit', invalidSubmit);
    assert.equal(invalidSubmit.prevented, true);
    assert.equal(ui.newPassword.reportedValidity, true);

    ui.newPassword.value = 'NewPass456!';
    ui.confirmation.value = 'NewPass456!';
    ui.newPassword.trigger('input');
    const validSubmit = { prevented: false, preventDefault() { this.prevented = true; } };
    ui.form.trigger('submit', validSubmit);
    assert.equal(validSubmit.prevented, false);
});

test('password validation does not use logging or persistent browser storage APIs', async () => {
    const source = await readFile(new URL('../../resources/js/password-validation.js', import.meta.url), 'utf8');

    assert.doesNotMatch(source, /\b(?:localStorage|sessionStorage)\b/);
    assert.doesNotMatch(source, /\bconsole\s*\./);
    assert.doesNotMatch(source, /\bfetch\s*\(/);
});
