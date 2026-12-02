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
const { validateBloodPressure, isVeryHighBloodPressure } = await import('../../resources/js/blood-pressure-policy.js');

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

test('blood-pressure validation accepts supported inclusive limits and rejects malformed readings', () => {
    for (const [systolic, diastolic] of [['120', '80'], ['60', '40'], ['260', '215']]) {
        assert.equal(validateBloodPressure(systolic, diastolic).valid, true);
    }

    for (const [systolic, diastolic] of [
        ['80', '120'], ['120', '120'], ['500', '499'], ['-50', '80'],
        ['59', '40'], ['261', '80'], ['120', '39'], ['120', '216'],
        ['', '80'], ['not-a-number', '80'], ['120.001', '80'],
    ]) {
        assert.equal(validateBloodPressure(systolic, diastolic).valid, false, `${systolic}/${diastolic}`);
    }
    assert.match(validateBloodPressure('80', '120').systolicError, /must be higher/);
    assert.match(validateBloodPressure('120', '120').diastolicError, /cannot be the same/);
    assert.match(validateBloodPressure('500', '499').systolicError, /between 60 and 260/);
    assert.match(validateBloodPressure('500', '499').diastolicError, /between 40 and 215/);
});

test('very-high guidance uses strict OR thresholds regardless of entry errors', () => {
    for (const [systolic, diastolic] of [['190', '125'], ['181', '80'], ['170', '121'], ['500', '80']]) {
        assert.equal(isVeryHighBloodPressure(systolic, diastolic), true);
    }
    assert.equal(isVeryHighBloodPressure('180', '120'), false);
    assert.equal(isVeryHighBloodPressure('120', '80'), false);
});
