import { modulo, padTime, parseTimeValue, minuteValues, hour24, displayTime, replaceTime, momentumTarget } from './time-wheel-model.js';

const instances = new Map();
let pickerId = 0;

function element(tag, className, text) {
    const node = document.createElement(tag);
    node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
}

function button(className, text) {
    const node = element('button', className, text);
    node.type = 'button';
    return node;
}

class TimeWheel {
    constructor(node, values, index, { label, loop = true, reduced, onChange, signal }) {
        Object.assign(this, { node, values, loop, reduced, onChange, position: index, target: index, frame: 0, pointer: null });
        node.tabIndex = 0;
        node.setAttribute('role', 'spinbutton');
        node.setAttribute('aria-label', label);
        this.numericValues = values.every(value => /^\d+$/.test(value));
        node.setAttribute('aria-valuemin', this.numericValues ? values[0] : '0');
        node.setAttribute('aria-valuemax', this.numericValues ? values.at(-1) : String(values.length - 1));
        node.setAttribute('aria-description', 'Use Up and Down arrow keys, drag, or click an option. Scroll while focused.');
        this.items = Array.from({ length: 11 }, () => {
            const item = element('span', 'cp-time-picker__option');
            item.setAttribute('aria-hidden', 'true');
            node.append(item);
            return item;
        });
        const listen = (type, listener, options = {}) => node.addEventListener(type, listener, { ...options, signal });
        listen('pointerdown', event => {
            if (!event.isPrimary || (event.pointerType === 'mouse' && event.button !== 0)) return;
            // touch-action owns touch scrolling; retain native touch tap behavior.
            if (event.pointerType !== 'touch') event.preventDefault();
            this.stop();
            node.focus({ preventScroll: true });
            this.pointer = { id: event.pointerId, startY: event.clientY, y: event.clientY, time: event.timeStamp, velocity: 0,
                start: this.position, moved: false, option: event.target.closest('[data-wheel-index]')?.dataset.wheelIndex };
            node.setPointerCapture(event.pointerId);
        });
        listen('pointermove', event => {
            const drag = this.pointer;
            if (!drag || drag.id !== event.pointerId) return;
            const height = this.height();
            const elapsed = event.timeStamp - drag.time;
            if (elapsed > 0) drag.velocity = 0.65 * ((drag.y - event.clientY) / height / (elapsed / 1000)) + 0.35 * drag.velocity;
            const position = drag.start + (drag.startY - event.clientY) / height;
            this.position = this.loop ? position : position < 0 ? position * 0.22
                : position > this.values.length - 1 ? this.values.length - 1 + (position - this.values.length + 1) * 0.22 : position;
            drag.moved ||= Math.abs(event.clientY - drag.startY) > 4;
            drag.y = event.clientY;
            drag.time = event.timeStamp;
            this.render();
        });
        const release = event => {
            const drag = this.pointer;
            if (!drag || drag.id !== event.pointerId) return;
            this.pointer = null;
            if (node.hasPointerCapture(event.pointerId)) node.releasePointerCapture(event.pointerId);
            if (!drag.moved && drag.option !== undefined && event.type === 'pointerup') this.animate(Number(drag.option));
            else this.animate(momentumTarget(this.position, event.type === 'pointerup' && event.timeStamp - drag.time < 100 ? drag.velocity : 0,
                values.length, loop, reduced.matches));
        };
        listen('pointerup', release);
        listen('pointercancel', release);
        listen('lostpointercapture', release);
        // Only a focused wheel owns scrolling; hovering never traps page scrolling.
        listen('wheel', event => {
            if (document.activeElement !== node || event.ctrlKey || !event.deltaY) return;
            const direction = Math.sign(event.deltaY);
            if (!loop && ((this.target <= 0 && direction < 0) || (this.target >= values.length - 1 && direction > 0))) return;
            event.preventDefault();
            const pixels = event.deltaY * (event.deltaMode === 1 ? 16 : event.deltaMode === 2 ? node.clientHeight : 1);
            this.animate(this.target + Math.sign(pixels) * Math.min(3, Math.max(1, Math.round(Math.abs(pixels) / this.height()))));
        }, { passive: false });
        listen('keydown', event => {
            const shifts = { ArrowUp: -1, ArrowDown: 1, PageUp: -5, PageDown: 5 };
            if (event.key in shifts) { event.preventDefault(); this.animate(this.target + shifts[event.key]); }
            else if (event.key === 'Home' || event.key === 'End') {
                event.preventDefault(); this.animate(event.key === 'Home' ? 0 : values.length - 1);
            }
        });
        reduced.addEventListener('change', () => this.finish(), { signal });
        this.render(true);
    }

    height() { return this.node.clientHeight / 5 || 44; }
    index(position = this.position) { return this.loop ? modulo(Math.round(position), this.values.length) : Math.max(0, Math.min(this.values.length - 1, Math.round(position))); }
    stop() { cancelAnimationFrame(this.frame); this.frame = 0; this.target = Math.round(this.position); }
    finish() { const target = this.target; this.stop(); this.position = target; this.target = target; this.render(true); }

    render(announce = false) {
        const center = Math.round(this.position);
        const index = this.index();
        const height = this.height();
        const radius = height / (2 * Math.tan(Math.PI / 18));
        this.items.forEach((item, offset) => {
            const logical = center + offset - 5;
            const distance = logical - this.position;
            const valid = this.loop || (logical >= 0 && logical < this.values.length);
            item.hidden = !valid || Math.abs(distance) > 4;
            if (item.hidden) return;
            item.dataset.wheelIndex = String(logical);
            item.textContent = this.values[modulo(logical, this.values.length)];
            item.style.transform = this.reduced.matches
                ? `translateY(calc(-50% + ${distance * height}px))`
                : `translateY(-50%) translateZ(${-radius}px) rotateX(${-distance * 20}deg) translateZ(${radius}px)`;
            item.style.opacity = String(Math.max(0.08, 1 - Math.abs(distance) * 0.23));
            item.style.filter = Math.abs(distance) < 0.5 ? 'none' : `blur(${Math.abs(distance) * 0.15}px)`;
            item.classList.toggle('cp-time-picker__option--selected', logical === center);
        });
        // Keep screen-reader updates to completed selections, not animation frames.
        if (announce) {
            this.node.setAttribute('aria-valuenow', this.numericValues ? this.values[index] : String(index));
            this.node.setAttribute('aria-valuetext', this.values[index]);
        }
        this.onChange(index);
    }

    animate(target) {
        this.stop();
        target = this.loop ? Math.round(target) : Math.max(0, Math.min(this.values.length - 1, Math.round(target)));
        this.target = target;
        const start = this.position;
        if (this.reduced.matches || Math.abs(target - start) < 0.001) { this.finish(); return; }
        const began = performance.now();
        const tick = now => {
            const progress = Math.min(1, (now - began) / 420);
            this.position = start + (target - start) * (1 - (1 - progress) ** 4);
            this.render(progress === 1);
            this.frame = progress < 1 ? requestAnimationFrame(tick) : 0;
        };
        this.frame = requestAnimationFrame(tick);
    }

    destroy() { this.stop(); this.pointer = null; }
}

export function enhanceTimePicker(wrapper) {
    if (instances.has(wrapper)) return;
    const source = wrapper.querySelector('input[type="time"], input[type="datetime-local"]');
    // On unsupported browsers the original input stays fully usable.
    if (!source || !window.PointerEvent || !window.AbortController || !window.MutationObserver || !window.matchMedia) return;
    const abort = new AbortController();
    const { signal } = abort;
    const listen = (node, type, listener, options = {}) => node.addEventListener(type, listener, { ...options, signal });
    const label = wrapper.dataset.timeLabel || 'Time';
    const step = Number(wrapper.dataset.minuteStep || 1);
    const datetime = source.type === 'datetime-local';
    const originalTabIndex = source.getAttribute('tabindex');
    const originalAriaHidden = source.getAttribute('aria-hidden');
    const id = `cp-time-${++pickerId}`;
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
    const trigger = button('cp-time-picker__trigger secondary', 'Choose time');
    trigger.id = `${id}-trigger`;
    trigger.setAttribute('aria-expanded', 'false');
    trigger.setAttribute('aria-controls', id);
    const panel = element('section', 'cp-time-picker__panel');
    panel.id = id;
    panel.hidden = true;
    panel.setAttribute('aria-label', label);
    const header = element('div', 'cp-time-picker__header');
    const preview = element('strong', 'cp-time-picker__preview');
    header.append(element('span', 'cp-time-picker__context', label), preview);
    const columns = element('div', 'cp-time-picker__columns');
    const actions = element('div', 'cp-time-picker__actions');
    const apply = button('cp-time-picker__apply', 'Apply');
    const cancel = button('cp-time-picker__cancel secondary', 'Cancel');
    const clear = button('cp-time-picker__clear secondary', 'Clear time');
    const help = element('p', 'cp-time-picker__help', 'Drag or use arrow keys. Scroll a focused wheel to change it. Apply to save your selection.');
    help.id = `${id}-help`;
    actions.append(cancel, clear, apply);
    panel.append(header, columns, help, actions);
    let dateInput = null;
    if (datetime) {
        dateInput = element('input', 'cp-time-picker__date');
        dateInput.type = 'date';
        dateInput.id = `${id}-date`;
        dateInput.setAttribute('aria-label', 'Publication date (Malaysia time)');
        wrapper.append(dateInput);
    }
    wrapper.append(trigger, panel);
    const associatedLabels = [...(source.labels || [])].map(node => [node, node.htmlFor]);
    let wheels = [];
    let wheelAbort = null;
    let draft = null;
    let snapshot = '';
    let lastValue = source.value;
    let dateDraft = parseTimeValue(source.value)?.date || '';

    const sync = () => {
        const parsed = parseTimeValue(source.value);
        if (source.value !== lastValue && parsed?.date) dateDraft = parsed.date;
        lastValue = source.value;
        trigger.textContent = parsed ? displayTime(parsed) : 'Choose time';
        trigger.setAttribute('aria-label', `${label}: ${trigger.textContent}`);
        const description = source.getAttribute('aria-describedby');
        if (description) trigger.setAttribute('aria-describedby', description);
        else trigger.removeAttribute('aria-describedby');
        trigger.setAttribute('aria-invalid', String(source.getAttribute('aria-invalid') === 'true'));
        trigger.setAttribute('aria-required', String(source.required));
        const disabled = source.matches(':disabled') || source.readOnly;
        if (trigger.disabled !== disabled) trigger.disabled = disabled;
        clear.hidden = source.required;
        if (dateInput) {
            dateInput.value = parsed?.date || dateDraft;
            dateInput.min = source.min.split('T')[0];
            dateInput.max = source.max.split('T')[0];
            dateInput.required = source.required;
            if (dateInput.disabled !== source.matches(':disabled')) dateInput.disabled = source.matches(':disabled');
            dateInput.readOnly = source.readOnly;
            dateInput.setAttribute('aria-invalid', trigger.getAttribute('aria-invalid'));
            if (description) dateInput.setAttribute('aria-describedby', description);
        }
    };
    const close = (restoreFocus = true) => {
        wheels.forEach(wheel => wheel.destroy());
        wheels = [];
        wheelAbort?.abort();
        panel.hidden = true;
        dateInput?.setCustomValidity('');
        trigger.setAttribute('aria-expanded', 'false');
        if (restoreFocus && wrapper.isConnected) trigger.focus({ preventScroll: true });
        sync();
    };
    const open = () => {
        sync();
        if (trigger.disabled || !panel.hidden) return;
        instances.forEach(instance => { if (instance.wrapper !== wrapper) instance.close(false); });
        snapshot = source.value;
        const original = parseTimeValue(snapshot);
        draft = { hour: original?.hour ?? 0, minute: original?.minute ?? 0, seconds: original?.seconds || '' };
        const minutes = minuteValues(step, original?.minute);
        preview.textContent = displayTime(draft);
        columns.replaceChildren();
        wheelAbort = new AbortController();
        panel.hidden = false;
        trigger.setAttribute('aria-expanded', 'true');
        const specs = [
            { label: 'Hour', values: Array.from({ length: 12 }, (_, i) => String(i + 1)), index: (draft.hour % 12 || 12) - 1,
                update: index => { draft.hour = hour24(index + 1, draft.hour >= 12 ? 1 : 0); } },
            { label: 'Minute', values: minutes.map(padTime), index: minutes.indexOf(draft.minute),
                update: index => { draft.minute = minutes[index]; } },
            { label: 'AM/PM', values: ['AM', 'PM'], index: draft.hour >= 12 ? 1 : 0, loop: false,
                update: index => { draft.hour = hour24(draft.hour % 12 || 12, index); } },
        ];
        specs.forEach(spec => {
            const column = element('div', 'cp-time-picker__column');
            const wheelNode = element('div', 'cp-time-picker__wheel');
            column.append(element('span', 'cp-time-picker__column-label', spec.label), wheelNode);
            columns.append(column);
            wheels.push(new TimeWheel(wheelNode, spec.values, spec.index, { label: `${label}, ${spec.label}`, loop: spec.loop,
                reduced, signal: wheelAbort.signal, onChange: index => { spec.update(index); preview.textContent = displayTime(draft); } }));
        });
        wheels[0].node.focus({ preventScroll: true });
    };
    const commit = value => {
        const changed = source.value !== value;
        source.value = value;
        close();
        if (changed) {
            source.dispatchEvent(new Event('input', { bubbles: true }));
            source.dispatchEvent(new Event('change', { bubbles: true }));
        }
    };
    listen(trigger, 'click', () => {
        try { panel.hidden ? open() : close(); }
        catch { instances.get(wrapper)?.destroy(); source.focus(); }
    });
    listen(cancel, 'click', () => close());
    listen(clear, 'click', () => commit(''));
    listen(apply, 'click', () => {
        if (source.matches(':disabled') || source.readOnly) { close(); return; }
        wheels.forEach(wheel => wheel.finish());
        if (datetime && !dateInput.value) {
            dateInput.setCustomValidity('Choose a publication date.');
            dateInput.reportValidity();
            return;
        }
        commit(replaceTime(snapshot, draft, dateInput?.value));
    });
    listen(wrapper, 'keydown', event => {
        if (panel.hidden) return;
        if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); close(); }
        // Do not let wheel Enter presses submit the parent form.
        else if (event.key === 'Enter' && event.target.matches('.cp-time-picker__wheel')) {
            event.preventDefault(); event.stopPropagation(); apply.click();
        }
    });
    listen(document, 'pointerdown', event => { if (!panel.hidden && !wrapper.contains(event.target)) close(); });
    listen(document, 'focusin', event => { if (!panel.hidden && !wrapper.contains(event.target)) close(false); });
    listen(document, 'close', event => { if (event.target.contains?.(wrapper)) close(false); }, { capture: true });
    listen(source, 'focus', () => (dateInput || trigger).focus());
    listen(source, 'input', () => { if (!panel.hidden) close(false); sync(); });
    listen(source, 'change', () => { if (!panel.hidden) close(false); sync(); });
    listen(source, 'invalid', event => {
        event.preventDefault();
        trigger.setAttribute('aria-invalid', 'true');
        if (dateInput && !dateInput.value) dateInput.focus();
        else { open(); trigger.setAttribute('aria-invalid', 'true'); }
    });
    if (dateInput) listen(dateInput, 'input', event => {
        event.stopPropagation();
        const selectedDate = dateInput.value;
        dateInput.setCustomValidity('');
        if (!panel.hidden) close(false);
        dateDraft = selectedDate;
        dateInput.value = selectedDate;
        const parsed = parseTimeValue(source.value);
        if (parsed) commit(dateDraft ? replaceTime('', parsed, dateDraft) + parsed.seconds : '');
    });
    if (source.form) {
        // Reset's default action runs after its event. A task observes the restored values;
        // a microtask can run before that default action in native reset-button clicks.
        listen(source.form, 'reset', () => setTimeout(() => {
            if (signal.aborted) return;
            dateDraft = parseTimeValue(source.value)?.date || '';
            close(false);
        }, 0));
        // An unfinished draft is discarded on parent submission, so preview and payload agree.
        listen(source.form, 'submit', () => { if (!panel.hidden) close(false); }, { capture: true });
    }
    const attributes = new MutationObserver(() => {
        sync();
        if (trigger.disabled && !panel.hidden) close(false);
    });
    attributes.observe(source, { attributes: true, attributeFilter: ['disabled', 'readonly', 'required', 'min', 'max', 'aria-invalid', 'aria-describedby', 'value'] });
    sync();
    const instance = { wrapper, source, close, destroy() {
        close(false);
        attributes.disconnect();
        abort.abort();
        trigger.remove(); panel.remove(); dateInput?.remove();
        source.classList.remove('cp-time-picker__native');
        if (originalTabIndex === null) source.removeAttribute('tabindex'); else source.setAttribute('tabindex', originalTabIndex);
        if (originalAriaHidden === null) source.removeAttribute('aria-hidden'); else source.setAttribute('aria-hidden', originalAriaHidden);
        associatedLabels.forEach(([node, htmlFor]) => { node.htmlFor = htmlFor; });
        instances.delete(wrapper);
    } };
    instances.set(wrapper, instance);
    // Only retire the native presentation once all enhancement setup succeeded.
    associatedLabels.forEach(([node]) => { node.htmlFor = dateInput?.id || trigger.id; });
    source.classList.add('cp-time-picker__native');
    source.tabIndex = -1;
    source.setAttribute('aria-hidden', 'true');
    return instance;
}

export function initializeTimePickers(root = document) {
    const wrappers = [...root.querySelectorAll('[data-time-picker]')];
    if (root.matches?.('[data-time-picker]')) wrappers.unshift(root);
    wrappers.forEach(wrapper => {
        try { enhanceTimePicker(wrapper); } catch {
            instances.get(wrapper)?.destroy();
            wrapper.querySelectorAll('.cp-time-picker__trigger, .cp-time-picker__panel, .cp-time-picker__date').forEach(node => node.remove());
        }
    });
}

if (typeof document !== 'undefined') {
    initializeTimePickers();
    const observer = new MutationObserver(records => {
        instances.forEach(instance => {
            if (!instance.wrapper.isConnected || !instance.wrapper.contains(instance.source)) {
                instance.destroy();
                if (instance.wrapper.isConnected) initializeTimePickers(instance.wrapper);
            }
        });
        records.forEach(record => record.addedNodes.forEach(node => {
            if (node instanceof Element && (node.matches('[data-time-picker]') || node.querySelector('[data-time-picker]'))) initializeTimePickers(node);
        }));
        // Also cover a containing fieldset becoming disabled or read-only.
        if (records.some(record => record.type === 'attributes')) instances.forEach(instance => {
            const source = instance.wrapper.querySelector('.cp-time-picker__native');
            const trigger = instance.wrapper.querySelector('.cp-time-picker__trigger');
            const disabled = source.matches(':disabled') || source.readOnly;
            if (trigger.disabled !== disabled) trigger.disabled = disabled;
            if (trigger.disabled) instance.close(false);
        });
    });
    observer.observe(document.documentElement, { childList: true, subtree: true, attributes: true, attributeFilter: ['disabled'] });
}
