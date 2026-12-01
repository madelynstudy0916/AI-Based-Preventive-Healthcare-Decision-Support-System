import test from 'node:test';
import assert from 'node:assert/strict';
import { initializeGlobalSubmissionProtection } from '../../resources/js/form-submission-protection.js';

class FormElement {}
class ButtonElement {}
class InputElement {}

const createForm = ({ marked = false, submitting = false } = {}) => ({
    method: 'post',
    dataset: { ...(submitting ? { submitting: 'true' } : {}), loadingMessage: 'Preparing your assessment…' },
    attributes: {},
    matches: (selector) => selector === '[data-loading-overlay]' && marked,
    setAttribute(name, value) { this.attributes[name] = value; },
    querySelector: () => null,
});

const submit = (form, { defaultPrevented = false } = {}) => {
    let listener;
    const documentRef = {
        addEventListener: (event, callback) => { if (event === 'submit') listener = callback; },
    };
    const beginLoading = (message) => { submit.calls.push(message); };
    submit.calls = [];
    initializeGlobalSubmissionProtection(documentRef, {
        HTMLFormElementClass: FormElement,
        HTMLButtonElementClass: ButtonElement,
        HTMLInputElementClass: InputElement,
        beginLoading,
    });

    const event = {
        defaultPrevented,
        target: Object.assign(Object.create(FormElement.prototype), form),
        submitter: null,
        preventDefault() { this.defaultPrevented = true; },
    };
    listener(event);
    return { event, calls: submit.calls };
};

test('invalid submissions and unrelated forms do not start the loading overlay', () => {
    assert.deepEqual(submit(createForm({ marked: true }), { defaultPrevented: true }).calls, []);
    assert.deepEqual(submit(createForm()).calls, []);
});

test('the accepted assessment submission starts the overlay once and keeps the submit lock', () => {
    const form = createForm({ marked: true });
    const first = submit(form);

    assert.deepEqual(first.calls, ['Preparing your assessment…']);
    assert.equal(first.event.target.dataset.submitting, 'true');

    const duplicate = submit(createForm({ marked: true, submitting: true }));
    assert.deepEqual(duplicate.calls, []);
    assert.equal(duplicate.event.defaultPrevented, true);
});
