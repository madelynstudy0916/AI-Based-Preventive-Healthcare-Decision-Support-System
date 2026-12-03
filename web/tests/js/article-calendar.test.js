import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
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

const [calendarCss, calendarJs, calendarView] = await Promise.all([
    readFile(new URL('../../resources/css/article-calendar.css', import.meta.url), 'utf8'),
    readFile(new URL('../../resources/js/article-calendar.js', import.meta.url), 'utf8'),
    readFile(new URL('../../resources/views/admin/articles/calendar.blade.php', import.meta.url), 'utf8'),
]);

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

test('publication drawer is hidden until the native dialog is open', () => {
    const closedRule = calendarCss.match(/\.cp-article-calendar dialog\.apc-event-dialog:not\(\[open\]\)\s*\{([^}]*)\}/s)?.[1] || '';
    const openRule = calendarCss.match(/\.cp-article-calendar dialog\.apc-event-dialog\[open\]\s*\{([^}]*)\}/s)?.[1] || '';

    assert.match(closedRule, /display:\s*none\s*!important/);
    assert.match(closedRule, /visibility:\s*hidden/);
    assert.match(closedRule, /pointer-events:\s*none/);
    assert.match(openRule, /display:\s*flex/);
    assert.match(openRule, /pointer-events:\s*auto/);
    assert.match(calendarView, /<dialog class="cp-dialog apc-event-dialog" data-event-dialog/);
    assert.doesNotMatch(calendarView, /<dialog[^>]*\sopen(?:\s|=|>)/);
});

test('drawer markup and calendar controls match the JavaScript lifecycle selectors', () => {
    for (const selector of [
        'data-event-dialog', 'data-event-close', 'data-daily-view',
        'data-daily-published-list', 'data-daily-scheduled-list',
        'data-calendar-today', 'data-calendar-previous', 'data-calendar-next',
        'data-calendar-view="month"', 'data-calendar-view="week"',
        'data-calendar-status="all"', 'data-calendar-status="published"',
        'data-calendar-status="scheduled"',
    ]) assert.ok(calendarView.includes(selector), 'calendar markup is missing selector: ' + selector);

    for (const lifecycleHook of [
        'dialog.showModal()', 'dialog.close()', "dialog.addEventListener('close'",
        "dialog.addEventListener('click'",
        "dialogClose.addEventListener('click'",
        'focusReturn.focus(', "previousButton.addEventListener('click'",
        "nextButton.addEventListener('click'", "todayButton.addEventListener('click'",
        "button.addEventListener('click'",
        "dateButton.addEventListener('click', () => showDailyDetails",
        'showDailyDetails(isoDate(date), type, count)',
        "statusButtons.forEach(button => button.addEventListener('click'",
    ]) assert.ok(calendarJs.includes(lifecycleHook), 'calendar JavaScript is missing lifecycle hook: ' + lifecycleHook);
});
