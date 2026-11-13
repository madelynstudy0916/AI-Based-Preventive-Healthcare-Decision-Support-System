import { calculateBmi } from './assessment-inputs';
import { activityDetailsRequired, dietaryFrequencyRequired, unsupportedAnswer } from './lifestyle-inputs';
import { enhanceLifestyleSelects, sectionStates } from './lifestyle-ui';

const form = document.querySelector('[data-rf-assessment]');
if (form instanceof HTMLFormElement) {
    const steps = [...form.querySelectorAll('[data-rf-step]')];
    const summary = form.querySelector('[data-rf-summary]');
    const progress = form.querySelector('[data-rf-progress]');
    const errors = new Map();
    const selects = enhanceLifestyleSelects(form);
    const control = (name) => form.elements.namedItem(name);
    const value = (name) => control(name)?.value ?? '';
    let current = 0;
    const setEnabled = (container, enabled) => {
        container.hidden = !enabled;
        container.querySelectorAll('input, select').forEach((input) => { input.disabled = !enabled; });
    };
    const show = (index, focus = true) => {
        current = Math.max(0, Math.min(steps.length - 1, index));
        steps.forEach((step, i) => { step.hidden = i !== current; });
        progress.querySelector('progress').value = current + 1;
        progress.querySelector('[data-rf-section-number]').textContent = String(current + 1).padStart(2, '0');
        progress.querySelector('[data-rf-progress-label]').textContent = `Section ${current + 1} of 4: ${steps[current].querySelector('h2').textContent}`;
        const states = sectionStates(current, steps.length);
        progress.querySelectorAll('[data-rf-progress-step]').forEach((step, index) => {
            step.dataset.state = states[index];
            if (index === current) step.setAttribute('aria-current', 'step'); else step.removeAttribute('aria-current');
            step.querySelector('[data-rf-step-status]').textContent = { completed: 'Completed', current: 'Current section', upcoming: 'Upcoming' }[states[index]];
        });
        if (focus) steps[current].querySelector('h2').focus();
    };
    const refresh = () => {
        const active = value('activity_any') === 'yes';
        setEnabled(form.querySelector('[data-rf-activities]'), active);
        form.querySelectorAll('[data-rf-activity-details]').forEach((container) => {
            const code = value(`activities[${container.dataset.rfActivityDetails}][code]`);
            setEnabled(container, activityDetailsRequired(value('activity_any'), code));
        });
        form.querySelectorAll('[data-rf-diet-frequency]').forEach((container) => {
            setEnabled(container, dietaryFrequencyRequired(value(`diet[${container.dataset.rfDietFrequency}][mode]`)));
        });
        form.querySelectorAll('input, select').forEach((input) => {
            input.setCustomValidity('');
            if (!input.disabled && input.dataset.rfKnown === '1' && unsupportedAnswer(input.value)) {
                input.setCustomValidity('Choose a known answer, or pause without generating a score. Unknown cannot become No or zero.');
            }
            if (input.disabled) mark(input);
        });
        const bmi = calculateBmi(Number(value('height_cm')), Number(value('weight_kg')));
        form.querySelector('[data-rf-bmi]').textContent = bmi
            ? `Calculated BMI: ${bmi.value.toFixed(2)} kg/m²; ${bmi.supported ? `rounded model input ${bmi.encoded}` : 'outside the supported 12–98 range'}.`
            : 'Enter height and weight to see the calculated BMI.';
        if (bmi && !bmi.supported) control('weight_kg').setCustomValidity('Check height and weight: BMI must be within the supported 12–98 kg/m².');
        const diagnosed = value('diagnosed') === 'yes';
        form.querySelector('[data-rf-existing-care]').hidden = !diagnosed;
        steps[0].querySelector('[data-rf-next]').disabled = diagnosed;
        selects.sync();
    };
    const mark = (input) => {
        const field = input.closest('[data-rf-field]');
        if (!field) return true;
        const message = input.disabled || input.validity.valid ? '' : input.validationMessage;
        input.setAttribute('aria-invalid', String(Boolean(message)));
        selects.syncControl(input);
        field.classList.toggle('assessment-question-invalid', Boolean(message));
        const text = field.querySelector('[data-rf-error]');
        text.textContent = message; text.hidden = !message;
        if (message) errors.set(input.id, { input, message }); else errors.delete(input.id);
        return !message;
    };
    const renderErrors = () => {
        const list = summary.querySelector('[data-rf-errors]');
        list.replaceChildren();
        for (const { input, message } of errors.values()) {
            const item = document.createElement('li');
            const link = document.createElement('a');
            link.href = `#${input.id}`;
            link.textContent = `${input.closest('[data-rf-field]').querySelector('label > span').textContent.trim()}: ${message}`;
            link.addEventListener('click', (event) => {
                event.preventDefault(); show(steps.indexOf(input.closest('[data-rf-step]')), false); selects.focus(input);
            });
            item.append(link); list.append(item);
        }
        summary.hidden = errors.size === 0;
    };
    const validate = (container) => {
        refresh();
        const valid = [...container.querySelectorAll('input:not([type="hidden"]), select')].map(mark).every(Boolean);
        renderErrors();
        if (!valid) summary.focus();
        return valid;
    };
    progress.hidden = false;
    form.dataset.rfGuided = 'true';
    form.querySelectorAll('[data-rf-controls]').forEach((element) => { element.hidden = false; });
    form.querySelectorAll('[data-rf-next]').forEach((button) => button.addEventListener('click', () => {
        if (validate(steps[current])) show(current + 1);
    }));
    form.querySelectorAll('[data-rf-back]').forEach((button) => button.addEventListener('click', () => show(current - 1)));
    form.addEventListener('input', refresh);
    form.addEventListener('change', (event) => { refresh(); if (event.target.closest('[data-rf-field]')) { mark(event.target); renderErrors(); } });
    document.addEventListener('submit', (event) => {
        if (event.target !== form) return;
        if (value('diagnosed') === 'yes') {
            event.preventDefault(); event.stopImmediatePropagation(); form.querySelector('[data-rf-existing-care] a').focus(); return;
        }
        if (current !== steps.length - 1) {
            event.preventDefault(); event.stopImmediatePropagation(); if (validate(steps[current])) show(current + 1); return;
        }
        if (!validate(form)) {
            event.preventDefault(); event.stopImmediatePropagation();
            const first = [...errors.values()][0]?.input;
            if (first) show(steps.indexOf(first.closest('[data-rf-step]')), false);
            summary.focus();
        }
    }, true);
    refresh();
    form.querySelectorAll('[data-rf-server-section]').forEach((link) => link.addEventListener('click', (event) => {
        event.preventDefault(); show(steps.findIndex((step) => step.dataset.rfStep === link.dataset.rfServerSection));
    }));
    const invalid = form.querySelector('.assessment-question-invalid');
    const requested = form.querySelector('[data-rf-server-section]')?.dataset.rfServerSection ?? new URL(window.location.href).searchParams.get('section');
    const index = invalid ? steps.indexOf(invalid.closest('[data-rf-step]')) : steps.findIndex((step) => step.dataset.rfStep === requested);
    show(index >= 0 ? index : 0, false);
}
