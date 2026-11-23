import assert from 'node:assert/strict';
import test from 'node:test';

globalThis.document = {
    querySelector: () => null,
    getElementById: () => null,
};
globalThis.HTMLElement = class HTMLElement {};
globalThis.HTMLInputElement = class HTMLInputElement {};
globalThis.HTMLButtonElement = class HTMLButtonElement {};

const { classifyPulse, canSubmitPulseReview } = await import('../../resources/js/blood-pressure-ocr.js');

test('classifies pulse ranges and distinguishes unavailable pulse', () => {
    assert.equal(classifyPulse('70').level, 'normal');
    assert.equal(classifyPulse('100').outsideRange, false);
    assert.equal(classifyPulse('101').level, 'warning');
    assert.equal(classifyPulse('120').outsideRange, true);
    assert.equal(classifyPulse('59').level, 'caution');
    assert.equal(classifyPulse('59').outsideRange, true);
    assert.equal(classifyPulse('').level, 'neutral');
});

test('requires acknowledgement for an outside-range pulse', () => {
    assert.equal(canSubmitPulseReview({
        pulseText: '101', reviewedSignature: '120|80|101', currentSignature: '120|80|101', acknowledged: false,
    }), false);
    assert.equal(canSubmitPulseReview({
        pulseText: '101', reviewedSignature: '120|80|101', currentSignature: '120|80|101', acknowledged: true,
    }), true);
});

test('normal and blank pulse save normally', () => {
    for (const pulseText of ['70', '100', '']) {
        assert.equal(canSubmitPulseReview({
            pulseText, reviewedSignature: '', currentSignature: '120|80|' + pulseText, acknowledged: false,
        }), true);
    }
});

test('pulse or pressure edits invalidate the previous acknowledgement', () => {
    assert.equal(canSubmitPulseReview({
        pulseText: '120', reviewedSignature: '120|80|120', currentSignature: '120|80|70', acknowledged: true,
    }), false);
    assert.equal(canSubmitPulseReview({
        pulseText: '120', reviewedSignature: '120|80|120', currentSignature: '121|80|120', acknowledged: true,
    }), false);
});
