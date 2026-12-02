import test from 'node:test';
import assert from 'node:assert/strict';
import { initializeGlobalSubmissionProtection } from '../../resources/js/form-submission-protection.js';

class FormElement {}
class ButtonElement {
    constructor() {
        this.disabled = false;
        this.name = 'intent';
        this.value = 'schedule';
    }

    matches(selector) { return selector === '[data-schedule]'; }
}
class InputElement {}

const createForm = ({ marked = false, submitting = false, articleEditor = false } = {}) => ({
    method: 'post',
    dataset: { ...(submitting ? { submitting: 'true' } : {}), loadingMessage: 'Preparing your assessment…' },
    attributes: {},
    matches(selector) {
        return (selector === '[data-loading-overlay]' && marked)
            || (selector === '[data-article-editor]' && articleEditor);
    },
    setAttribute(name, value) { this.attributes[name] = value; },
    querySelector: () => null,
});

const submit = (form, { defaultPrevented = false, submitter = null } = {}) => {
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
        submitter,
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

test('article schedule submissions are left unlocked for the editor confirmation flow', () => {
    const form = createForm({ articleEditor: true });
    const submitter = new ButtonElement();
    const result = submit(form, { submitter });

    assert.equal(result.event.defaultPrevented, false);
    assert.equal(result.event.target.dataset.submitting, undefined);
    assert.equal(result.event.target.attributes['aria-busy'], undefined);
    assert.equal(submitter.disabled, false);
    assert.deepEqual(result.calls, []);
});
