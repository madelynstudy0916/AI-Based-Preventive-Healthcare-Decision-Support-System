import assert from 'node:assert/strict';
import test from 'node:test';
import { parseTimeValue, minuteValues, hour24, displayTime, replaceTime, momentumTarget } from '../../resources/js/time-wheel-model.js';

test('12-hour display and submission distinguish midnight and noon', () => {
    assert.equal(hour24(12, 0), 0);
    assert.equal(hour24(12, 1), 12);
    assert.equal(hour24(1, 1), 13);
    assert.equal(displayTime(parseTimeValue('00:32')), '12:32 AM');
    assert.equal(displayTime(parseTimeValue('12:32')), '12:32 PM');
    assert.equal(replaceTime('', { hour: hour24(12, 0), minute: 5 }), '00:05');
});

test('minute choices preserve off-step values and health-record precision', () => {
    assert.deepEqual(minuteValues(5, 32), [0, 5, 10, 15, 20, 25, 30, 32, 35, 40, 45, 50, 55]);
    assert.equal(minuteValues(1, 32).length, 60);
    assert.equal(minuteValues(5, 30).length, 12);
    assert.deepEqual(minuteValues(60, 59), [0, 59]);
});

test('local date and existing seconds survive time replacement without conversion', () => {
    const original = '2026-12-02T10:32:43.125';
    assert.equal(replaceTime(original, { hour: 12, minute: 5 }), '2026-12-02T12:05:43.125');
    assert.equal(replaceTime(original, parseTimeValue(original)), original);
    assert.equal(replaceTime('', { hour: 0, minute: 5 }, '2026-12-02'), '2026-12-02T00:05');
    assert.equal(parseTimeValue('bad'), null);
    assert.equal(parseTimeValue('25:00'), null);
});

test('momentum uses options per second, loops unrestricted, and bounds AM/PM', () => {
    assert.equal(momentumTarget(10, 20, 12, true), 14);
    assert.equal(momentumTarget(0.2, -20, 2, false), 0);
    assert.equal(momentumTarget(0.8, 20, 2, false), 1);
    assert.equal(momentumTarget(10.2, 20, 12, true, true), 10);
    assert.equal(momentumTarget(10, 0, 12, true), 10);
});
