import assert from 'node:assert/strict';
import test from 'node:test';
import {
    eventMinutesInMalaysia,
    groupNearbyEvents,
    malaysiaDate,
    monthGridDates,
    monthQueryAnchors,
    weekDates,
    isoDate,
} from '../../resources/js/article-calendar-model.js';

test('month grid includes adjacent dates and starts on Monday', () => {
    const dates = monthGridDates('2026-12-15');

    assert.equal(isoDate(dates[0]), '2026-11-30');
    assert.equal(isoDate(dates[dates.length - 1]), '2027-01-03');
    assert.equal(dates.length % 7, 0);
    assert.equal(dates[0].getUTCDay(), 1);
});

test('month request anchors include adjacent months across year boundaries', () => {
    assert.deepEqual(monthQueryAnchors('2027-01-15'), ['2026-12-01', '2027-01-01', '2027-02-01']);
});

test('week dates preserve the selected week and run Monday through Sunday', () => {
    const dates = weekDates('2026-12-02');

    assert.deepEqual(dates.map(isoDate), [
        '2026-11-30', '2026-12-01', '2026-12-02', '2026-12-03',
        '2026-12-04', '2026-12-05', '2026-12-06',
    ]);
});

test('Today and event positions use Malaysia time across UTC date boundaries', () => {
    assert.equal(malaysiaDate(new Date('2026-12-02T16:30:00Z')), '2026-12-03');
    assert.equal(eventMinutesInMalaysia({ dateTime: '2026-12-02T14:40:00+08:00' }), 14 * 60 + 40);
});

test('nearby event times cluster accessibly without losing event details', () => {
    const events = [
        { key: 'later', dateTime: '2026-12-02T15:15:00+08:00' },
        { key: 'first', dateTime: '2026-12-02T14:40:00+08:00' },
        { key: 'nearby', dateTime: '2026-12-02T15:05:00+08:00' },
    ];
    const groups = groupNearbyEvents(events);

    assert.deepEqual(groups.map(group => group.events.map(event => event.key)), [['first', 'nearby'], ['later']]);
    assert.equal(groups[0].minute, 14 * 60 + 40);
});
