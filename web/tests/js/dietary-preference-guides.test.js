import test from 'node:test';
import assert from 'node:assert/strict';
import { initializePreferenceGuides } from '../../resources/js/dietary-preference-guides.js';

class FakeHTMLElement {
    constructor(dataset = {}) {
        this.dataset = dataset;
        this.listeners = new Map();
        this.isConnected = true;
        this.focused = false;
    }

    addEventListener(type, handler) {
        const handlers = this.listeners.get(type) ?? [];
        handlers.push(handler);
        this.listeners.set(type, handlers);
    }

    fire(type, event = {}) {
        (this.listeners.get(type) ?? []).forEach((handler) => handler({ target: this, ...event }));
    }

    focus() { this.focused = true; }
}

class FakeDialog extends FakeHTMLElement {
    constructor(key) {
        super({ preferenceGuideDialog: key });
        this.open = false;
        this.closeButton = new FakeHTMLElement();
    }

    querySelector() { return this.closeButton; }
    showModal() { this.open = true; }
    close() { this.open = false; this.fire('close'); }
}

const setup = () => {
    globalThis.HTMLElement = FakeHTMLElement;
    globalThis.HTMLDialogElement = FakeDialog;
    const food = new FakeDialog('food');
    const restrictions = new FakeDialog('restrictions');
    const foodButton = new FakeHTMLElement({ preferenceGuideOpen: 'food' });
    const restrictionsButton = new FakeHTMLElement({ preferenceGuideOpen: 'restrictions' });
    const root = {
        querySelectorAll: (selector) => selector === '[data-preference-guide-dialog]'
            ? [food, restrictions]
            : selector === '[data-preference-guide-open]'
                ? [foodButton, restrictionsButton]
                : [],
    };
    initializePreferenceGuides(root);
    return { food, restrictions, foodButton, restrictionsButton };
};

test('food and dietary guides open as one modal at a time and focus their close control', () => {
    const { food, restrictions, foodButton, restrictionsButton } = setup();
    foodButton.fire('click');
    assert.equal(food.open, true);
    assert.equal(food.closeButton.focused, true);

    restrictionsButton.fire('click');
    assert.equal(food.open, false);
    assert.equal(restrictions.open, true);
    assert.equal(restrictions.closeButton.focused, true);
});

test('closing the guide by its button, backdrop or Escape restores focus to its opener', () => {
    const { food, foodButton, restrictions, restrictionsButton } = setup();
    foodButton.fire('click');
    food.closeButton.fire('click');
    assert.equal(food.open, false);
    assert.equal(foodButton.focused, true);

    restrictionsButton.fire('click');
    restrictions.fire('click');
    assert.equal(restrictions.open, false);
    assert.equal(restrictionsButton.focused, true);

    foodButton.focused = false;
    foodButton.fire('click');
    food.close(); // Native dialog close event, as used by Escape.
    assert.equal(foodButton.focused, true);
});
