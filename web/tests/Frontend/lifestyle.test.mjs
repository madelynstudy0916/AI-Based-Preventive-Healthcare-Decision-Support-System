import test from 'node:test';
import assert from 'node:assert/strict';
import { activityDetailsRequired, dietaryFrequencyRequired, unsupportedAnswer } from '../../resources/js/lifestyle-inputs.js';

test('explicit inactivity and second none disable irrelevant required controls', () => {
    assert.equal(activityDetailsRequired('no', '64'), false);
    assert.equal(activityDetailsRequired('yes', '88'), false);
    assert.equal(activityDetailsRequired('yes', '64'), true);
    assert.equal(activityDetailsRequired('unknown', '64'), false);
});
test('never and less-monthly are separate known responses, without invented numeric counts', () => {
    assert.equal(dietaryFrequencyRequired('frequency'), true);
    for (const mode of ['never', 'less_monthly', 'unknown', '']) assert.equal(dietaryFrequencyRequired(mode), false);
});
test('unknown clinical/lifestyle answers remain unsupported while preliminary diagnosis unknown may proceed', () => {
    assert.equal(unsupportedAnswer('unknown'), true);
    assert.equal(unsupportedAnswer('unknown', true), false);
    assert.equal(unsupportedAnswer('0'), false);
});
