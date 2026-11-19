import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const source = readFileSync(new URL('../../resources/js/measurement-guidance.js', import.meta.url), 'utf8');

// Exercise the modal lifecycle without a browser or new DOM dependency.
function fixture() {
    let document;
    class Style {
        values = new Map();
        getPropertyValue(name) { return this.values.get(name)?.value ?? ''; }
        getPropertyPriority(name) { return this.values.get(name)?.priority ?? ''; }
        setProperty(name, value, priority = '') { this.values.set(name, { value, priority }); }
        removeProperty(name) { this.values.delete(name); }
    }
    class Element extends EventTarget {
        style = new Style();
        dataset = {};
        hidden = false;
        isConnected = true;
        scrollTop = 200;
        focus() { document.activeElement = this; }
        getClientRects() { return this.hidden ? [] : [{}]; }
        closest() { return this.hidden ? this : null; }
        replaceChildren(child) { this.child = child; }
    }
    class Template extends Element {
        constructor(type) { super(); this.content = { cloneNode: () => ({ type }) }; }
    }
    const title = new Element();
    const content = new Element();
    const headerClose = new Element();
    const footerClose = new Element();
    const types = ['blood_glucose', 'blood_pressure', 'weight', 'heart_rate'];
    const icons = types.map(type => Object.assign(new Element(), { dataset: { measurementGuideIcon: type }, hidden: true }));
    const templates = Object.fromEntries(types.map(type => [type, new Template(type)]));
    const triggers = types.map(type => Object.assign(new Element(), { dataset: { measurementGuide: type, measurementGuideTitle: `Guide for ${type}` } }));
    class Dialog extends Element {
        open = false;
        modalCalls = 0;
        querySelector(selector) { return selector.includes('title') ? title : content; }
        querySelectorAll(selector) {
            if (selector === '[data-measurement-guide-close]') return [headerClose, footerClose];
            if (selector === '[data-measurement-guide-icon]') return icons;
            return [headerClose, content, footerClose];
        }
        showModal() { this.open = true; this.modalCalls++; }
        close() { this.open = false; this.dispatchEvent(new Event('close')); }
    }
    const dialog = new Dialog();
    const root = Object.assign(new Element(), { clientWidth: 1425 });
    const body = new Element();
    root.style.setProperty('overflow', 'auto', 'important');
    body.style.setProperty('position', 'relative');
    body.style.setProperty('padding-right', '5px', 'important');
    document = {
        activeElement: null, documentElement: root, body,
        querySelector: selector => selector === '[data-measurement-guide-dialog]' ? dialog : templates[selector.match(/="(.*?)"/)?.[1]],
        querySelectorAll: () => triggers,
    };
    const scrollCalls = [];
    const window = { innerWidth: 1440, scrollX: 0, scrollY: 480, getComputedStyle: () => ({ paddingRight: '5px' }), scrollTo: options => scrollCalls.push(options) };
    runInNewContext(source, { document, window, HTMLElement: Element, HTMLTemplateElement: Template, HTMLDialogElement: Dialog, CSS: { escape: value => value } });
    return { dialog, document, root, body, triggers, title, content, icons, headerClose, footerClose, scrollCalls };
}

test('every guide opens natively with its title, icon and reset scroll position', () => {
    const f = fixture();
    for (const trigger of f.triggers) {
        f.content.scrollTop = 300;
        trigger.dispatchEvent(new Event('click'));
        assert.equal(f.dialog.open, true);
        assert.equal(f.title.textContent, trigger.dataset.measurementGuideTitle);
        assert.equal(f.content.child.type, trigger.dataset.measurementGuide);
        assert.equal(f.content.scrollTop, 0);
        assert.equal(f.icons.filter(icon => !icon.hidden).length, 1);
        assert.equal(f.icons.find(icon => !icon.hidden).dataset.measurementGuideIcon, trigger.dataset.measurementGuide);
        assert.equal(f.document.activeElement, f.headerClose);
        assert.equal(f.root.style.getPropertyValue('overflow'), 'hidden');
        assert.equal(f.body.style.getPropertyValue('position'), 'fixed');
        assert.equal(f.body.style.getPropertyValue('top'), '-480px');
        assert.equal(f.body.style.getPropertyValue('padding-right'), '20px');
        f.footerClose.dispatchEvent(new Event('click'));
    }
    assert.equal(f.dialog.modalCalls, 4);
});

test('Tab and Shift+Tab wrap at modal boundaries and leave the scroll body reachable', () => {
    const f = fixture();
    f.triggers[0].dispatchEvent(new Event('click'));
    const key = shiftKey => Object.assign(new Event('keydown', { cancelable: true }), { key: 'Tab', shiftKey });
    const previous = key(true);
    f.dialog.dispatchEvent(previous);
    assert.equal(previous.defaultPrevented, true);
    assert.equal(f.document.activeElement, f.footerClose);
    const next = key(false);
    f.dialog.dispatchEvent(next);
    assert.equal(next.defaultPrevented, true);
    assert.equal(f.document.activeElement, f.headerClose);
    f.content.focus();
    const middle = key(false);
    f.dialog.dispatchEvent(middle);
    assert.equal(middle.defaultPrevented, false);
});

test('Escape and both close controls restore the opener, inline styles and page scroll', () => {
    for (const action of ['escape', 'header', 'footer']) {
        const f = fixture();
        f.triggers[0].dispatchEvent(new Event('click'));
        if (action === 'escape') {
            const cancel = new Event('cancel', { cancelable: true });
            f.dialog.dispatchEvent(cancel);
            assert.equal(cancel.defaultPrevented, true);
        } else (action === 'header' ? f.headerClose : f.footerClose).dispatchEvent(new Event('click'));
        assert.equal(f.dialog.open, false);
        assert.equal(f.document.activeElement, f.triggers[0]);
        assert.equal(f.root.style.getPropertyValue('overflow'), 'auto');
        assert.equal(f.root.style.getPropertyPriority('overflow'), 'important');
        assert.equal(f.body.style.getPropertyValue('position'), 'relative');
        assert.equal(f.body.style.getPropertyValue('overflow'), '');
        assert.equal(f.body.style.getPropertyValue('top'), '');
        assert.equal(f.body.style.getPropertyValue('width'), '');
        assert.equal(f.body.style.getPropertyValue('padding-right'), '5px');
        assert.equal(f.body.style.getPropertyPriority('padding-right'), 'important');
        assert.equal(f.scrollCalls[0].top, 480);
        assert.equal(f.scrollCalls[0].behavior, 'instant');
    }
});

test('an unknown guide does not open the dialog or lock the page', () => {
    const f = fixture();
    f.triggers[0].dataset.measurementGuide = 'unknown';
    f.triggers[0].dispatchEvent(new Event('click'));
    assert.equal(f.dialog.open, false);
    assert.equal(f.root.style.getPropertyValue('overflow'), 'auto');
    assert.equal(f.body.style.getPropertyValue('position'), 'relative');
});
