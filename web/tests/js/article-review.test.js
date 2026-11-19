import assert from 'node:assert/strict';
import test from 'node:test';
import { initializeArticleReview } from '../../resources/js/article-review.js';

class FakeElement {
    constructor(tagName = 'div') {
        this.tagName = tagName;
        this.dataset = {};
        this.listeners = {};
        this.children = [];
        this.attributes = {};
        this.hidden = false;
        this.disabled = false;
        this.value = '';
        this.open = false;
        this.textValue = '';
    }

    get textContent() {
        return this.children.length ? this.children.map((child) => child.textContent).join('') : this.textValue;
    }

    set textContent(value) {
        this.textValue = String(value);
        this.children = [];
    }

    addEventListener(name, callback) { this.listeners[name] = callback; }
    async trigger(name, event = {}) { return this.listeners[name]?.(event); }
    append(...children) { this.children.push(...children); }
    replaceChildren(...children) { this.children = children; }
    replaceWith(element) { this.replacement = element; }
    setAttribute(name, value) { this.attributes[name] = value; }
    focus() { this.focused = true; }
    showModal() { this.open = true; }
    close() { this.open = false; }
    querySelector(selector) { return this.selectors?.[selector] ?? null; }
    querySelectorAll(selector) { return this.collections?.[selector] ?? []; }
}

function createReviewFixture(options = {}) {
    const form = new FakeElement('form');
    form.action = '/health-education/17/feedback';
    form.method = 'POST';
    const starRating = new FakeElement('div');
    starRating.dataset = {};
    const radio = new FakeElement('input');
    Object.assign(radio, { value: '5', checked: true });
    starRating.selectors = { 'input:checked': radio };
    starRating.collections = { 'input[name="rating"]': [radio] };
    const selection = new FakeElement('output');
    const submit = new FakeElement('button');
    submit.disabled = true;
    const loading = new FakeElement('p');
    loading.hidden = true;
    const result = new FakeElement('p');
    result.hidden = true;
    const textarea = new FakeElement('textarea');
    textarea.value = 'Clear and useful.';
    const feedbackCount = new FakeElement('span');
    const confirm = new FakeElement('button');
    const cancel = new FakeElement('button');
    const confirmRating = new FakeElement('p');
    const dialog = new FakeElement('dialog');
    dialog.selectors = {
        '[data-confirm-submission]': confirm,
        '[data-cancel-submission]': cancel,
        '[data-confirm-rating]': confirmRating,
    };
    form.selectors = {
        '.cp-star-rating': starRating,
        '[data-rating-selection]': selection,
        '[data-review-submit]': submit,
        '[data-review-loading]': loading,
        '[data-review-result]': result,
        textarea,
        '[data-feedback-count]': feedbackCount,
    };
    form.selectors['[data-review-submit]'].focus = () => { submit.focused = true; };

    const documentRef = {
        querySelector: () => form,
        getElementById: () => dialog,
        createTextNode: (value) => ({ textContent: String(value) }),
        createElement: (tagName) => new FakeElement(tagName),
    };
    const windowRef = { location: { href: 'https://carepulse.test/health-education/17' } };
    initializeArticleReview(documentRef, {
        fetchImpl: options.fetchImpl ?? (async () => ({ status: 201, json: async () => ({ review: { rating: 5, feedback_text: 'Clear and useful.', created_at: '2026-11-19T05:00:00Z' }, message: 'Review saved.' }) })),
        FormDataClass: class { constructor(value) { this.form = value; } },
        AbortControllerClass: options.AbortControllerClass ?? AbortController,
        setTimeoutImpl: options.setTimeoutImpl ?? (() => 1),
        clearTimeoutImpl: options.clearTimeoutImpl ?? (() => {}),
        timeoutMs: 20000,
        windowRef,
    });

    return { form, starRating, selection, submit, loading, result, dialog, confirm, cancel, confirmRating, feedbackCount };
}

function submitEvent() {
    return { prevented: false, preventDefault() { this.prevented = true; } };
}

test('opens confirmation without starting loading; cancel restores interactive form', async () => {
    let requestCount = 0;
    const ui = createReviewFixture({ fetchImpl: async () => { requestCount++; return { status: 201, json: async () => ({}) }; } });
    const event = submitEvent();

    await ui.form.trigger('submit', event);
    assert.equal(event.prevented, true);
    assert.equal(ui.dialog.open, true);
    assert.equal(ui.loading.hidden, true);
    assert.equal(ui.submit.disabled, false);
    assert.match(ui.confirmRating.textContent, /5 out of 5 — Very helpful/);

    await ui.cancel.trigger('click');
    assert.equal(ui.dialog.open, false);
    assert.equal(ui.loading.hidden, true);
    assert.equal(ui.submit.disabled, false);
    assert.equal(ui.submit.focused, true);
    assert.equal(requestCount, 0);
});

test('starts loading only after confirmation and shows a read-only success summary', async () => {
    let resolveResponse;
    const ui = createReviewFixture({ fetchImpl: () => new Promise((resolve) => { resolveResponse = resolve; }) });
    await ui.form.trigger('submit', submitEvent());
    assert.equal(ui.loading.hidden, true);

    const pendingSubmission = ui.confirm.trigger('click');
    assert.equal(ui.dialog.open, false);
    assert.equal(ui.loading.hidden, false);
    assert.equal(ui.submit.disabled, true);
    await ui.confirm.trigger('click');
    resolveResponse({ status: 201, json: async () => ({
        message: 'Review saved.',
        review: { rating: 5, feedback_text: 'Clear and useful.', created_at: '2026-11-19T05:00:00Z' },
    }) });
    await pendingSubmission;

    assert.equal(ui.loading.hidden, true);
    assert.ok(ui.form.replacement);
    assert.equal(ui.form.replacement.className, 'cp-my-review');
    assert.match(ui.result.textContent, /Review saved/);
});

test('validation errors clear loading and restore the form for correction', async () => {
    const ui = createReviewFixture({ fetchImpl: async () => ({ status: 422, json: async () => ({ errors: { rating: ['Choose a rating.'] } }) }) });
    await ui.form.trigger('submit', submitEvent());
    await ui.confirm.trigger('click');

    assert.equal(ui.loading.hidden, true);
    assert.equal(ui.submit.disabled, false);
    assert.match(ui.result.textContent, /Choose a rating/);
});

test('server errors report uncertain save status and prevent duplicate retries', async () => {
    const ui = createReviewFixture({ fetchImpl: async () => ({ status: 500, json: async () => ({}) }) });
    await ui.form.trigger('submit', submitEvent());
    await ui.confirm.trigger('click');

    assert.equal(ui.loading.hidden, true);
    assert.equal(ui.submit.disabled, true);
    assert.match(ui.result.textContent, /could not confirm whether your review was saved/);
    assert.match(ui.result.textContent, /Refresh this article to check your review/);
});

test('duplicate response blocks a second submission and directs the user to their saved review', async () => {
    const ui = createReviewFixture({ fetchImpl: async () => ({ status: 409, json: async () => ({ already_submitted: true, message: 'You have already reviewed this article.' }) }) });
    await ui.form.trigger('submit', submitEvent());
    await ui.confirm.trigger('click');

    assert.equal(ui.submit.disabled, true);
    assert.match(ui.result.textContent, /already reviewed/);
    assert.ok(ui.result.children.some((child) => child.href === 'https://carepulse.test/health-education/17'));
});

test('delayed response times out with an uncertain-status message and does not permit a retry', async () => {
    let timeoutCallback;
    const ui = createReviewFixture({
        fetchImpl: (_url, request) => new Promise((resolve, reject) => {
            request.signal.addEventListener('abort', () => reject(Object.assign(new Error('Aborted'), { name: 'AbortError' })));
        }),
        setTimeoutImpl: (callback) => { timeoutCallback = callback; return 7; },
    });
    await ui.form.trigger('submit', submitEvent());
    const pendingSubmission = ui.confirm.trigger('click');
    timeoutCallback();
    await pendingSubmission;

    assert.equal(ui.loading.hidden, true);
    assert.equal(ui.submit.disabled, true);
    assert.match(ui.result.textContent, /may already have been saved/);
    assert.ok(ui.result.children.some((child) => child.href === 'https://carepulse.test/health-education/17'));
});
