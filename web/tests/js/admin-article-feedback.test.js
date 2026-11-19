import assert from 'node:assert/strict';
import test from 'node:test';
import { initializeAdminReplyConfirmation } from '../../resources/js/admin-article-feedback.js';
import { initializeGlobalSubmissionProtection } from '../../resources/js/form-submission-protection.js';

class FakeElement {
    constructor(tagName = 'div') {
        this.tagName = tagName;
        this.dataset = {};
        this.listeners = {};
        this.attributes = {};
        this.classList = { values: new Set(), add: (value) => this.classList.values.add(value) };
        this.disabled = false;
        this.value = '';
        this.textContent = '';
        this.name = '';
    }

    addEventListener(name, callback) { this.listeners[name] = callback; }
    setAttribute(name, value) { this.attributes[name] = value; }
    getAttribute(name) { return this.attributes[name] ?? null; }
    matches(selector) { return selector === '[data-admin-reply-form]' && this.adminReplyForm === true; }
    querySelector(selector) { return this.selectors?.[selector] ?? null; }
    append(element) { (this.children ??= []).push(element); }
    showModal() { this.open = true; }
    close() { this.open = false; }
    reportValidity() { return this.valid !== false; }
    focus() { this.focused = true; }
    async trigger(name, event = {}) { return this.listeners[name]?.(event); }
}

class FakeForm extends FakeElement {
    constructor() {
        super('form');
        this.method = 'post';
        this.adminReplyForm = true;
        this.nativePostCount = 0;
    }

    requestSubmit(submitter = null) {
        if (!this.reportValidity()) return;
        const event = {
            target: this,
            submitter,
            defaultPrevented: false,
            preventDefault() { this.defaultPrevented = true; },
        };
        this.documentRef.captureSubmit(event);
        this.listeners.submit?.(event);
        if (!event.defaultPrevented) this.nativePostCount += 1;
    }
}

class FakeButton extends FakeElement {}
class FakeInput extends FakeElement {}
class FakeSelect extends FakeElement {}
class FakeTextarea extends FakeElement {}
class FakeDialog extends FakeElement {}

class FakeDocument {
    querySelector(selector) { return this.selectors[selector] ?? null; }
    addEventListener(name, callback, capture) {
        assert.equal(name, 'submit');
        assert.equal(capture, true);
        this.captureSubmit = callback;
    }
    createElement(tagName) { return new FakeElement(tagName); }
}

function replyFixture() {
    const documentRef = new FakeDocument();
    const form = new FakeForm();
    const dialog = new FakeDialog('dialog');
    const submitButton = new FakeButton('button');
    submitButton.textContent = 'Send Private Reply';
    const confirmationButton = new FakeButton('button');
    const cancelButton = new FakeButton('button');
    const confirmedInput = new FakeInput('input');
    const templateSelect = new FakeSelect('select');
    templateSelect.selectedOptions = [{ dataset: { content: 'Template content.' } }];
    const replyText = new FakeTextarea('textarea');
    replyText.maxLength = 2000;
    replyText.value = 'A general educational response.';
    const replyCount = new FakeElement('span');

    form.selectors = {
        '[data-send-confirmed]': confirmedInput,
        '[data-reply-template]': templateSelect,
        '[data-reply-text]': replyText,
        '[data-reply-count]': replyCount,
        '[type="submit"]': submitButton,
    };
    dialog.selectors = {
        '[data-confirm-reply]': confirmationButton,
        '[data-cancel-reply]': cancelButton,
    };
    form.documentRef = documentRef;
    documentRef.selectors = {
        '[data-admin-reply-form]': form,
        '[data-reply-confirmation]': dialog,
    };

    const constructors = {
        HTMLFormElementClass: FakeForm,
        HTMLButtonElementClass: FakeButton,
        HTMLInputElementClass: FakeInput,
    };

    initializeGlobalSubmissionProtection(documentRef, constructors);
    initializeAdminReplyConfirmation(documentRef, {
        ...constructors,
        HTMLDialogElementClass: FakeDialog,
        HTMLTextAreaElementClass: FakeTextarea,
        HTMLSelectElementClass: FakeSelect,
        HTMLElementClass: FakeElement,
    });

    return { documentRef, form, dialog, submitButton, confirmationButton, cancelButton, confirmedInput };
}

function dispatchInitialSubmit(fixture) {
    const event = {
        target: fixture.form,
        submitter: fixture.submitButton,
        defaultPrevented: false,
        preventDefault() { this.defaultPrevented = true; },
    };
    fixture.documentRef.captureSubmit(event);
    fixture.form.listeners.submit(event);
    if (!event.defaultPrevented) fixture.form.nativePostCount += 1;
    return event;
}

test('first submit opens confirmation without locking or sending; cancel sends no POST', async () => {
    const ui = replyFixture();
    const event = dispatchInitialSubmit(ui);

    assert.equal(event.defaultPrevented, true);
    assert.equal(ui.dialog.open, true);
    assert.equal(ui.form.dataset.submitting, undefined);
    assert.equal(ui.form.attributes['aria-busy'], undefined);
    assert.equal(ui.submitButton.disabled, false);
    assert.equal(ui.form.nativePostCount, 0);

    await ui.cancelButton.trigger('click');
    assert.equal(ui.dialog.open, false);
    assert.equal(ui.confirmedInput.value, '0');
    assert.equal(ui.form.nativePostCount, 0);
});

test('confirm enables one native POST and starts loading only after confirmation', async () => {
    const ui = replyFixture();
    dispatchInitialSubmit(ui);

    await ui.confirmationButton.trigger('click');
    assert.notEqual(ui.dialog.open, true);
    assert.equal(ui.confirmedInput.value, '1');
    assert.equal(ui.form.nativePostCount, 1);
    assert.equal(ui.form.dataset.submitting, 'true');
    assert.equal(ui.form.attributes['aria-busy'], 'true');
    assert.equal(ui.submitButton.disabled, true);
    assert.equal(ui.submitButton.textContent, 'Submitting…');

    // A repeated confirmation click and another requestSubmit are both blocked.
    await ui.confirmationButton.trigger('click');
    ui.form.requestSubmit(ui.submitButton);
    assert.equal(ui.form.nativePostCount, 1);
});

test('ordinary CarePulse forms retain global duplicate-submission protection', () => {
    const documentRef = new FakeDocument();
    const form = new FakeForm();
    form.adminReplyForm = false;
    const submitButton = new FakeButton('button');
    submitButton.textContent = 'Save changes';
    initializeGlobalSubmissionProtection(documentRef, {
        HTMLFormElementClass: FakeForm,
        HTMLButtonElementClass: FakeButton,
        HTMLInputElementClass: FakeInput,
    });

    const first = { target: form, submitter: submitButton, defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } };
    documentRef.captureSubmit(first);
    assert.equal(first.defaultPrevented, false);
    assert.equal(form.dataset.submitting, 'true');
    assert.equal(submitButton.disabled, true);
    assert.equal(submitButton.textContent, 'Submitting…');

    const duplicate = { target: form, submitter: submitButton, defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } };
    documentRef.captureSubmit(duplicate);
    assert.equal(duplicate.defaultPrevented, true);
});

test('native validity is checked before opening the confirmation dialog', () => {
    const ui = replyFixture();
    ui.form.valid = false;
    const event = dispatchInitialSubmit(ui);

    assert.equal(event.defaultPrevented, true);
    assert.notEqual(ui.dialog.open, true);
    assert.equal(ui.form.nativePostCount, 0);
    assert.equal(ui.form.dataset.submitting, undefined);
});
