import test from 'node:test';
import assert from 'node:assert/strict';
import { calculateBmi, diagnosisAllowsAssessment, answerError, progressState } from '../../resources/js/assessment-inputs.js';

test('BMI uses centimetres and kilograms and the whole-number convention, ties to even', () => {
    assert.deepEqual(calculateBmi(200, 106), { value: 26.5, encoded: 26, supported: true });
    assert.deepEqual(calculateBmi(200, 110), { value: 27.5, encoded: 28, supported: true });
    assert.equal(calculateBmi(170, 72.25).encoded, 25);
    assert.equal(calculateBmi(100, 12).supported, true);
    assert.equal(calculateBmi(200, 392).encoded, 98);
    assert.equal(calculateBmi(100, 11).supported, false);
    assert.equal(calculateBmi(100, 99).supported, false);
});

test('unavailable or non-finite measurements never silently become a zero BMI', () => {
    for (const [height, weight] of [[0, 70], [170, 0], [-1, 70], [NaN, 70], [170, Infinity]]) {
        assert.equal(calculateBmi(height, weight), null);
    }
});

test('uncertain diagnosis permits progression while yes requires existing-care guidance', () => {
    assert.equal(diagnosisAllowsAssessment('no'), true);
    assert.equal(diagnosisAllowsAssessment('unknown'), true);
    assert.equal(diagnosisAllowsAssessment('yes'), false);
    assert.equal(diagnosisAllowsAssessment(undefined), false);
});

test('binary answers keep explicit No distinct from missing or unsupported values', () => {
    const binary = { name: 'HighBP', options: ['1', '0'] };
    assert.equal(answerError({ ...binary, value: '0' }), '');
    assert.equal(answerError({ ...binary, value: '1' }), '');
    for (const value of ['', undefined, 'unknown', '2', true]) {
        assert.notEqual(answerError({ ...binary, value }), '');
    }
    assert.equal(answerError({ name: 'diagnosed', options: ['no', 'yes', 'unknown'], value: 'unknown' }), '');
});

test('age, BMI controls and five-category general health enforce supported boundaries', () => {
    const age = { name: 'age_years', min: 18, max: 120, integer: true };
    assert.equal(answerError({ ...age, value: '18' }), '');
    assert.equal(answerError({ ...age, value: '80' }), '');
    for (const value of ['17', '121', '35.5', 'Infinity', '']) assert.notEqual(answerError({ ...age, value }), '');
    for (const value of ['1', '2', '3', '4', '5']) assert.equal(answerError({ name: 'GenHlth', options: ['1','2','3','4','5'], value }), '');
    assert.notEqual(answerError({ name: 'GenHlth', options: ['1','2','3','4','5'], value: '6' }), '');
});

test('progress describes exactly four sections and a separate preliminary stage', () => {
    const sections = ['About You', 'Health History', 'Lifestyle Habits', 'General Health'];
    assert.deepEqual(progressState(0, sections), { value: 0, max: 4, label: 'Before you begin' });
    assert.deepEqual(progressState(1, sections), { value: 1, max: 4, label: 'Section 1 of 4: About You' });
    assert.deepEqual(progressState(4, sections), { value: 4, max: 4, label: 'Section 4 of 4: General Health' });
    assert.equal(progressState(3, sections).value, 3);
});