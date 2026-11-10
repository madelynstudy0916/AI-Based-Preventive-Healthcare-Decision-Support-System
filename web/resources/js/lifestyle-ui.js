// Presentation helpers only: native controls remain the submitted source of truth.
export const sectionStates = (current, count = 4) => Array.from({ length: count }, (_, index) =>
    index === current ? 'current' : index < current ? 'completed' : 'upcoming');

export const optionIcon = (field, value) => {
    if (field === 'Sex') return value === '0' ? 'female' : 'male';
    if (['diagnosed', 'activity_any', 'HighBP', 'HighChol', 'Smoker'].includes(field)) {
        return ['yes', '1'].includes(value) ? 'check-circle' : 'x-circle';
    }
    if (field.endsWith('.mode')) return value === 'never' ? 'x-circle' : value === 'less_monthly' ? 'clock' : 'calendar';
    if (field.endsWith('.period')) return 'clock';
    if (field.endsWith('.code')) return value === '88' ? 'x-circle' : 'pulse';
    return field === 'GenHlth' ? 'heart' : 'records';
};

export const selectKeyAction = (key, state, count, selected = -1) => {
    if (!count) return null;
    if (['ArrowDown', 'ArrowUp'].includes(key)) {
        const initial = selected >= 0 ? selected : key === 'ArrowUp' ? count - 1 : 0;
        return { open: true, active: state.open ? Math.max(0, Math.min(count - 1, state.active + (key === 'ArrowDown' ? 1 : -1))) : initial, commit: false, prevent: true };
    }
    if (key === 'Home' || key === 'End') return { open: true, active: key === 'Home' ? 0 : count - 1, commit: false, prevent: true };
    if (['Enter', ' ', 'Spacebar'].includes(key)) return { open: !state.open, active: state.open ? state.active : Math.max(0, selected), commit: state.open, prevent: true };
    if (key === 'Escape') return { ...state, open: false, commit: false, prevent: state.open };
    if (key === 'Tab') return { ...state, open: false, commit: false, prevent: false };
    return null;
};

export const findOption = (labels, query, start = -1) => {
    const normalized = query.toLocaleLowerCase();
    for (let offset = 1; offset <= labels.length; offset += 1) {
        const index = (start + offset) % labels.length;
        if (labels[index].toLocaleLowerCase().startsWith(normalized)) return index;
    }
    return -1;
};

export const enhanceLifestyleSelects = (form) => {
    const controls = new Map();
    const glyph = (name) => form.querySelector(`[data-rf-select-glyph="${name}"]`).content.firstElementChild.cloneNode(true);
    const closeAll = (except = null) => controls.forEach((api) => { if (api !== except) api.close(); });

    form.querySelectorAll('select[data-rf-select]').forEach((select) => {
        const field = select.closest('[data-rf-field]');
        const label = field.querySelector('label');
        const options = [...select.options].filter((option) => option.value !== '' && !option.disabled);
        if (!options.length) return;
        const wrapper = document.createElement('div');
        wrapper.className = 'lifestyle-select';
        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'lifestyle-select-trigger secondary';
        trigger.id = `${select.id}-trigger`;
        trigger.setAttribute('role', 'combobox');
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');
        trigger.setAttribute('aria-required', String(select.required));
        trigger.setAttribute('aria-describedby', `${select.getAttribute('aria-describedby')} rf-select-instructions`);
        const display = document.createElement('span');
        display.className = 'lifestyle-select-value';
        display.id = `${select.id}-value`;
        trigger.setAttribute('aria-labelledby', `${label.id} ${display.id}`);
        const leading = glyph('records');
        const chevron = glyph('chevron-down');
        chevron.classList.add('lifestyle-select-chevron');
        trigger.append(leading, display, chevron);
        const list = document.createElement('div');
        list.className = 'lifestyle-select-list';
        list.id = `${select.id}-options`;
        list.hidden = true;
        list.setAttribute('role', 'listbox');
        list.setAttribute('aria-labelledby', label.id);
        trigger.setAttribute('aria-controls', list.id);
        const items = options.map((option, index) => {
            const item = document.createElement('div');
            item.className = 'lifestyle-select-option';
            item.id = `${select.id}-option-${index}`;
            item.setAttribute('role', 'option');
            const text = document.createElement('span');
            text.textContent = option.textContent;
            const check = glyph('check');
            check.classList.add('lifestyle-option-check');
            item.append(glyph(optionIcon(field.dataset.rfField, option.value)), text, check);
            list.append(item);
            return item;
        });
        wrapper.append(trigger, list);
        select.after(wrapper);
        label.htmlFor = trigger.id;
        select.hidden = true;
        let state = { open: false, active: 0 };
        let buffer = '';
        let lastTyped = 0;
        const selected = () => options.findIndex((option) => option.value === select.value);
        const paint = () => {
            const index = selected();
            display.textContent = index < 0 ? 'Choose an answer' : options[index].textContent;
            trigger.toggleAttribute('data-placeholder', index < 0);
            trigger.disabled = select.disabled;
            trigger.setAttribute('aria-invalid', select.getAttribute('aria-invalid') ?? 'false');
            if (select.disabled) state.open = false;
            trigger.setAttribute('aria-expanded', String(state.open));
            if (state.open) trigger.setAttribute('aria-activedescendant', items[state.active].id);
            else trigger.removeAttribute('aria-activedescendant');
            list.hidden = !state.open;
            if (state.open) {
                const bounds = trigger.getBoundingClientRect();
                const below = window.innerHeight - bounds.bottom - 12;
                const above = bounds.top - 12;
                const useAbove = below < 200 && above > below;
                list.dataset.placement = useAbove ? 'above' : 'below';
                list.style.maxHeight = `${Math.max(100, Math.min(272, useAbove ? above : below))}px`;
            }
            trigger.firstElementChild.replaceWith(glyph(index < 0 ? 'records' : optionIcon(field.dataset.rfField, select.value)));
            items.forEach((item, position) => {
                item.setAttribute('aria-selected', String(position === index));
                item.toggleAttribute('data-active', state.open && position === state.active);
            });
        };
        const close = () => { state.open = false; buffer = ''; paint(); };
        const api = { close, sync: paint, focus: () => trigger.focus() };
        controls.set(select, api);
        const choose = (index) => {
            select.value = options[index].value;
            close();
            select.dispatchEvent(new Event('input', { bubbles: true }));
            select.dispatchEvent(new Event('change', { bubbles: true }));
        };
        trigger.addEventListener('click', () => {
            closeAll(api);
            state = { open: !state.open, active: Math.max(0, selected()) };
            if (!state.open) buffer = '';
            paint();
            if (state.open) items[state.active].scrollIntoView({ block: 'nearest' });
        });
        trigger.addEventListener('keydown', (event) => {
            if (event.ctrlKey || event.metaKey) return;
            if (event.key.length === 1 && (event.key !== ' ' || (buffer && Date.now() - lastTyped <= 700))) {
                event.preventDefault();
                const now = Date.now();
                buffer = now - lastTyped > 700 ? event.key : buffer + event.key;
                lastTyped = now;
                const repeated = [...buffer].every((character) => character.toLocaleLowerCase() === buffer[0].toLocaleLowerCase());
                const match = findOption(options.map((option) => option.textContent), repeated ? buffer[0] : buffer, repeated ? state.open ? state.active : selected() : -1);
                if (match >= 0) {
                    closeAll(api); state = { open: true, active: match }; paint(); items[match].scrollIntoView({ block: 'nearest' });
                }
                return;
            }
            const action = selectKeyAction(event.key, state, options.length, selected());
            if (!action) return;
            buffer = '';
            if (action.prevent) event.preventDefault();
            closeAll(api);
            state = { open: action.open, active: action.active };
            if (!state.open) buffer = '';
            if (action.commit) choose(action.active); else paint();
            if (state.open) items[state.active].scrollIntoView({ block: 'nearest' });
        });
        items.forEach((item, index) => {
            item.addEventListener('mousedown', (event) => event.preventDefault());
            item.addEventListener('click', () => { choose(index); trigger.focus(); });
        });
        trigger.addEventListener('blur', close);
        document.addEventListener('pointerdown', (event) => { if (!wrapper.contains(event.target)) close(); });
        select.addEventListener('change', paint);
        paint();
    });
    return {
        sync: () => controls.forEach((api) => api.sync()),
        syncControl: (input) => controls.get(input)?.sync(),
        focus: (input) => controls.has(input) ? controls.get(input).focus() : input.focus(),
    };
};
