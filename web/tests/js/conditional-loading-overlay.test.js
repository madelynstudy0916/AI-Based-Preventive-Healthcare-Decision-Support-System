import test from 'node:test';
import assert from 'node:assert/strict';
import { createConditionalLoadingOverlay } from '../../resources/js/conditional-loading-overlay.js';

const createOverlayHarness = () => {
    let nextTimer = 1;
    let currentTime = 0;
    const timers = new Map();
    const listeners = new Map();
    const dismissListeners = new Map();
    const message = { textContent: '' };
    const recovery = { hidden: true, textContent: 'This is taking longer than expected. We can’t confirm whether the request completed.' };
    const dismiss = {
        hidden: true,
        addEventListener: (event, callback) => dismissListeners.set(event, callback),
    };
    const overlay = {
        hidden: true,
        querySelector: (selector) => ({
            '[data-loading-message]': message,
            '[data-loading-recovery]': recovery,
            '[data-loading-dismiss]': dismiss,
        })[selector] ?? null,
    };
    const documentRef = {
        querySelector: (selector) => selector === '[data-loading-overlay-root]' ? overlay : null,
        addEventListener: (event, callback) => listeners.set(`document:${event}`, callback),
        dispatchEvent: (event) => listeners.get(`document:${event.type}`)?.(event),
    };
    const windowRef = {
        setTimeout: (callback, delay) => {
            const id = nextTimer++;
            timers.set(id, { callback, due: currentTime + delay });
            return id;
        },
        clearTimeout: (id) => timers.delete(id),
        addEventListener: (event, callback) => listeners.set(event, callback),
    };
    const advance = (duration) => {
        const end = currentTime + duration;
        while (true) {
            const next = [...timers.entries()].sort((first, second) => first[1].due - second[1].due)[0];
            if (!next || next[1].due > end) break;
            currentTime = next[1].due;
            timers.delete(next[0]);
            next[1].callback();
        }
        currentTime = end;
    };

    return {
        ...createConditionalLoadingOverlay(documentRef, windowRef),
        advance,
        dismiss: () => dismissListeners.get('click')(),
        dismissButton: dismiss,
        listeners,
        message,
        overlay,
        recovery,
        startAsync: (statusMessage) => {
            const event = { type: 'carepulse:loading:start', detail: { message: statusMessage, finish: () => {} } };
            documentRef.dispatchEvent(event);
            return event.detail.finish;
        },
    };
};

test('fast operations finish before the delayed overlay appears', () => {
    const harness = createOverlayHarness();
    const finish = harness.begin('Preparing your assessment…');

    harness.advance(299);
    assert.equal(harness.overlay.hidden, true);
    finish();
    harness.advance(30000);
    assert.equal(harness.overlay.hidden, true);
});

test('slow operations show their message and an uncertainty recovery before dismissal', () => {
    const harness = createOverlayHarness();
    const finish = harness.begin('Preparing your report…');

    harness.advance(300);
    assert.equal(harness.overlay.hidden, false);
    assert.equal(harness.message.textContent, 'Preparing your report…');
    harness.advance(30000);
    assert.equal(harness.recovery.hidden, false);
    assert.equal(harness.dismissButton.hidden, false);
    assert.match(harness.recovery.textContent, /longer than expected/);

    harness.dismiss();
    assert.equal(harness.overlay.hidden, true);
    finish();
});

test('completion after display and page restoration both clear loading state', () => {
    const harness = createOverlayHarness();
    const finish = harness.begin('Preparing your assessment…');

    harness.advance(300);
    finish();
    assert.equal(harness.overlay.hidden, true);
    assert.equal(harness.recovery.hidden, true);

    const restoredOperation = harness.begin('Preparing your assessment…');
    harness.advance(300);
    harness.listeners.get('pageshow')();
    assert.equal(harness.overlay.hidden, true);
    restoredOperation();
});

test('asynchronous report loading starts through the shared lifecycle and clears after failure', () => {
    const harness = createOverlayHarness();
    const finish = harness.startAsync('Preparing your report…');

    harness.advance(300);
    assert.equal(harness.overlay.hidden, false);
    finish();
    assert.equal(harness.overlay.hidden, true);
});

test('an overlay missing from a page leaves operations usable', () => {
    const controller = createConditionalLoadingOverlay(
        { querySelector: () => null, addEventListener: () => {} },
        { setTimeout: () => 1, clearTimeout: () => {}, addEventListener: () => {} },
    );

    assert.doesNotThrow(() => controller.begin('Please wait…')());
});
