import { findOption, selectKeyAction } from './lifestyle-ui';

const initializePreferenceSelects = (root = document) => {
    const controls = new Map();
    const closeAll = (except = null) => controls.forEach((control) => {
        if (control !== except) control.close();
    });

    root.querySelectorAll('[data-profile-preference-select]').forEach((wrapper) => {
        const select = root.getElementById?.(wrapper.dataset.nativeId) ?? document.getElementById(wrapper.dataset.nativeId);
        const label = root.getElementById?.(wrapper.dataset.labelId) ?? document.getElementById(wrapper.dataset.labelId);
        const templates = root.getElementById?.(wrapper.dataset.iconTemplates) ?? document.getElementById(wrapper.dataset.iconTemplates);
        const trigger = wrapper.querySelector('.profile-preference-select__trigger');
        const display = wrapper.querySelector('[data-selected-label]');
        const selectedIcon = wrapper.querySelector('[data-selected-icon]');
        const list = wrapper.querySelector('[role="listbox"]');
        if (!(select instanceof HTMLSelectElement) || !(label instanceof HTMLLabelElement)
            || !(trigger instanceof HTMLButtonElement) || !(display instanceof HTMLElement)
            || !(selectedIcon instanceof HTMLElement) || !(list instanceof HTMLElement)
            || !(templates instanceof HTMLElement)) return;

        const options = [...select.options];
        if (!options.length) return;
        const icon = (name) => templates.querySelector(`template[data-preference-icon="${CSS.escape(name)}"]`)?.content.firstElementChild?.cloneNode(true);
        const items = options.map((option, index) => {
            const item = document.createElement('div');
            const optionIcon = document.createElement('span');
            const optionText = document.createElement('span');
            const check = document.createElement('span');
            item.className = 'profile-preference-select__option';
            item.id = `${select.id}-option-${index}`;
            item.setAttribute('role', 'option');
            item.dataset.value = option.value;
            optionIcon.className = 'profile-preference-select__option-icon';
            const graphic = icon(option.dataset.optionIcon || 'circle');
            if (graphic) optionIcon.append(graphic);
            optionText.textContent = option.textContent.trim();
            optionText.className = 'profile-preference-select__option-label';
            check.className = 'profile-preference-select__check';
            const checkGraphic = icon('check');
            if (checkGraphic) check.append(checkGraphic);
            item.append(optionIcon, optionText, check);
            list.append(item);
            return item;
        });
        const sourceDescription = select.getAttribute('aria-describedby');
        trigger.setAttribute('aria-labelledby', `${label.id} ${display.id || `${select.id}-selected-label`}`);
        display.id = `${select.id}-selected-label`;
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-controls', list.id);
        trigger.setAttribute('aria-expanded', 'false');
        trigger.setAttribute('aria-required', String(select.required));
        if (sourceDescription) trigger.setAttribute('aria-describedby', sourceDescription);
        if (select.getAttribute('aria-invalid') === 'true') trigger.setAttribute('aria-invalid', 'true');
        label.htmlFor = trigger.id;
        select.hidden = true;
        select.setAttribute('aria-hidden', 'true');
        select.tabIndex = -1;
        trigger.hidden = false;

        let state = { open: false, active: 0 };
        let buffer = '';
        let lastTyped = 0;
        const selectedIndex = () => options.findIndex((option) => option.value === select.value);
        const revealOption = (index) => {
            const item = items[index];
            if (!item) return;
            const itemBounds = item.getBoundingClientRect();
            const listBounds = list.getBoundingClientRect();
            if (itemBounds.top < listBounds.top) list.scrollTop -= listBounds.top - itemBounds.top;
            else if (itemBounds.bottom > listBounds.bottom) list.scrollTop += itemBounds.bottom - listBounds.bottom;
        };
        const layoutList = () => {
            if (!state.open) return;
            const bounds = trigger.getBoundingClientRect();
            const below = Math.max(0, window.innerHeight - bounds.bottom - 12);
            const above = Math.max(0, bounds.top - 12);
            const placeAbove = below < 160 && above > below;
            const available = placeAbove ? above : below;
            list.dataset.placement = placeAbove ? 'above' : 'below';
            list.style.maxHeight = `${Math.min(288, Math.max(64, available))}px`;
        };
        const paint = () => {
            const currentIndex = selectedIndex();
            const current = options[currentIndex];
            display.textContent = current?.textContent.trim() ?? '';
            selectedIcon.replaceChildren();
            const currentGraphic = current ? icon(current.dataset.optionIcon || 'circle') : null;
            if (currentGraphic) selectedIcon.append(currentGraphic);
            trigger.disabled = select.disabled;
            trigger.setAttribute('role', 'combobox');
            trigger.setAttribute('aria-invalid', select.getAttribute('aria-invalid') ?? 'false');
            trigger.setAttribute('aria-expanded', String(state.open));
            if (state.open) trigger.setAttribute('aria-activedescendant', items[state.active].id);
            else trigger.removeAttribute('aria-activedescendant');
            list.hidden = !state.open;
            wrapper.classList.toggle('is-open', state.open);
            items.forEach((item, index) => {
                item.setAttribute('aria-selected', String(index === currentIndex));
                item.toggleAttribute('data-active', state.open && index === state.active);
            });
            layoutList();
        };
        const close = () => {
            state.open = false;
            buffer = '';
            paint();
        };
        const control = { close, sync: paint };
        controls.set(select, control);
        const activate = (index) => {
            state = { open: true, active: Math.max(0, Math.min(options.length - 1, index)) };
            paint();
            revealOption(state.active);
        };
        const choose = (index) => {
            select.value = options[index].value;
            close();
            select.dispatchEvent(new Event('input', { bubbles: true }));
            select.dispatchEvent(new Event('change', { bubbles: true }));
        };

        trigger.addEventListener('click', () => {
            closeAll(control);
            if (state.open) close();
            else activate(Math.max(0, selectedIndex()));
        });
        trigger.addEventListener('keydown', (event) => {
            if (event.ctrlKey || event.metaKey) return;
            if (event.key.length === 1 && (event.key !== ' ' || (buffer && Date.now() - lastTyped <= 700))) {
                event.preventDefault();
                const now = Date.now();
                buffer = now - lastTyped > 700 ? event.key : buffer + event.key;
                lastTyped = now;
                const repeated = [...buffer].every((character) => character.toLocaleLowerCase() === buffer[0].toLocaleLowerCase());
                const match = findOption(options.map((option) => option.textContent.trim()), repeated ? buffer[0] : buffer, repeated ? state.open ? state.active : selectedIndex() : -1);
                if (match >= 0) { closeAll(control); activate(match); }
                return;
            }
            const action = selectKeyAction(event.key, state, options.length, selectedIndex());
            if (!action) return;
            buffer = '';
            if (action.prevent) event.preventDefault();
            closeAll(control);
            state = { open: action.open, active: action.active };
            if (action.commit) choose(action.active);
            else paint();
            if (state.open) revealOption(state.active);
        });
        items.forEach((item, index) => {
            item.addEventListener('mousedown', (event) => event.preventDefault());
            item.addEventListener('click', () => { choose(index); trigger.focus(); });
        });
        document.addEventListener('pointerdown', (event) => {
            if (!wrapper.contains(event.target)) close();
        });
        select.addEventListener('change', paint);
        window.addEventListener('resize', layoutList);
        window.addEventListener('scroll', layoutList, true);
        trigger.addEventListener('blur', (event) => {
            if (!wrapper.contains(event.relatedTarget)) close();
        });
        paint();
    });
};

initializePreferenceSelects();

export { initializePreferenceSelects };
