import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import { runInNewContext } from 'node:vm';

test('empty distribution selections can be shown and hidden with an accessible toggle state', async () => {
    const source = await readFile(new URL('../../resources/js/admin-dashboard.js', import.meta.url), 'utf8');
    const emptySelections = [{ hidden: true }, { hidden: true }, { hidden: true }];
    const label = { textContent: 'Show 3 empty selections' };
    const listeners = {};
    const attributes = new Map([['aria-expanded', 'false'], ['aria-controls', 'diet-selections']]);
    const toggle = {
        dataset: { showLabel: 'Show 3 empty selections', hideLabel: 'Hide 3 empty selections' },
        getAttribute: (name) => attributes.get(name),
        setAttribute: (name, value) => attributes.set(name, value),
        querySelector: () => label,
        addEventListener: (name, listener) => { listeners[name] = listener; },
    };
    const dashboard = {
        dataset: { endpoint: '/admin/dashboard' },
        querySelector: () => null,
        querySelectorAll: (selector) => selector === '[data-empty-selection-toggle]' ? [toggle] : [],
        addEventListener: () => {},
    };
    const document = {
        querySelector: () => dashboard,
        querySelectorAll: () => [],
        getElementById: (id) => id === 'diet-selections'
            ? { querySelectorAll: () => emptySelections }
            : null,
        addEventListener: () => {},
    };
    const window = { matchMedia: () => ({ matches: true, addEventListener: () => {} }) };

    runInNewContext(source, { document, window, Intl });

    assert.equal(typeof listeners.click, 'function');
    listeners.click();
    assert.equal(attributes.get('aria-expanded'), 'true');
    assert.equal(label.textContent, 'Hide 3 empty selections');
    assert.deepEqual(emptySelections.map((selection) => selection.hidden), [false, false, false]);

    listeners.click();
    assert.equal(attributes.get('aria-expanded'), 'false');
    assert.equal(label.textContent, 'Show 3 empty selections');
    assert.deepEqual(emptySelections.map((selection) => selection.hidden), [true, true, true]);
});
