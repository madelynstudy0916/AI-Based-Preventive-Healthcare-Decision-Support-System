import test from 'node:test';
import assert from 'node:assert/strict';
import { sectionStates, selectKeyAction, findOption, optionIcon } from '../../resources/js/lifestyle-ui.js';

test('section presentation follows forward and backward navigation with exactly one current step', () => {
    assert.deepEqual(sectionStates(0), ['current', 'upcoming', 'upcoming', 'upcoming']);
    assert.deepEqual(sectionStates(3), ['completed', 'completed', 'completed', 'current']);
    assert.deepEqual(sectionStates(1), ['completed', 'current', 'upcoming', 'upcoming']);
});

test('dropdown keyboard exploration does not commit an answer before selection', () => {
    const opened = selectKeyAction('ArrowDown', { open: false, active: 0 }, 3, -1);
    assert.equal(opened.open, true);
    assert.equal(opened.active, 0);
    assert.equal(opened.commit, false);
    const explored = selectKeyAction('ArrowDown', opened, 3, -1);
    assert.equal(explored.active, 1);
    assert.equal(explored.commit, false);
    assert.equal(selectKeyAction('Enter', explored, 3).commit, true);
    assert.equal(selectKeyAction(' ', explored, 3).commit, true);
    assert.equal(selectKeyAction('Enter', explored, 3).open, false);
});

test('Escape and Tab leave unanswered values unchanged without trapping focus, and arrows stay in bounds', () => {
    const state = { open: true, active: 2 };
    assert.equal(selectKeyAction('Escape', state, 3).commit, false);
    assert.equal(selectKeyAction('Escape', state, 3).open, false);
    assert.equal(selectKeyAction('Tab', state, 3).commit, false);
    assert.equal(selectKeyAction('Tab', state, 3).prevent, false);
    assert.equal(selectKeyAction('ArrowDown', state, 3).active, 2);
    assert.equal(selectKeyAction('ArrowUp', { open: true, active: 0 }, 3).active, 0);
    assert.equal(selectKeyAction('Home', state, 3).active, 0);
    assert.equal(selectKeyAction('End', state, 3).active, 2);
    assert.equal(selectKeyAction('ArrowUp', { open: false, active: 0 }, 3, -1).active, 2);
    assert.equal(selectKeyAction('F5', state, 3), null);
});

test('typeahead supports case-insensitive prefixes and cycling the long activity list', () => {
    const labels = ['Walking for exercise', 'Running', 'Water aerobics', 'Yoga'];
    assert.equal(findOption(labels, 'water'), 2);
    assert.equal(findOption(labels, 'W', 0), 2);
    assert.equal(findOption(labels, 'W', 2), 0);
    assert.equal(findOption(labels, 'RUN'), 1);
    assert.equal(findOption(labels, 'unavailable'), -1);
});

test('presentation icons distinguish Yes/No, sex encodings and survey response types', () => {
    assert.equal(optionIcon('HighBP', '0'), 'x-circle');
    assert.equal(optionIcon('HighBP', '1'), 'check-circle');
    assert.equal(optionIcon('diagnosed', 'no'), 'x-circle');
    assert.equal(optionIcon('Sex', '0'), 'female');
    assert.equal(optionIcon('Sex', '1'), 'male');
    assert.equal(optionIcon('GenHlth', '1'), 'heart');
    assert.equal(optionIcon('activities.1.code', '88'), 'x-circle');
    assert.equal(optionIcon('diet.FRUIT1.mode', 'less_monthly'), 'clock');
    assert.equal(optionIcon('diet.FRUIT1.mode', 'never'), 'x-circle');
});
