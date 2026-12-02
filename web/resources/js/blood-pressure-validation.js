import { isVeryHighBloodPressure, validateBloodPressure } from './blood-pressure-policy.js';

const systolicField = document.getElementById('value_primary');
const diastolicField = document.getElementById('value_secondary');

if (systolicField instanceof HTMLInputElement
    && diastolicField instanceof HTMLInputElement
    && systolicField.form === diastolicField.form
    && systolicField.form?.dataset.bloodPressureForm === 'true') {
    const form = systolicField.form;
    const systolicError = form.querySelector('[data-bp-systolic-error]');
    const diastolicError = form.querySelector('[data-bp-diastolic-error]');
    const highGuidance = form.querySelector('[data-bp-high-guidance]');

    const setError = (field, message, errorNode) => {
        if (!(errorNode instanceof HTMLElement)) return;
        errorNode.textContent = message;
        field.setAttribute('aria-invalid', String(Boolean(message)));
    };

    const update = () => {
        const result = validateBloodPressure(systolicField.value, diastolicField.value);
        setError(systolicField, result.systolicError, systolicError);
        setError(diastolicField, result.diastolicError, diastolicError);
        if (highGuidance instanceof HTMLElement) {
            highGuidance.hidden = !isVeryHighBloodPressure(systolicField.value, diastolicField.value);
        }
        return result;
    };

    [systolicField, diastolicField].forEach(field => {
        field.addEventListener('input', update);
        field.addEventListener('change', update);
    });

    form.addEventListener('submit', event => {
        const result = update();
        if (result.valid) return;

        event.preventDefault();
        (result.systolicError ? systolicField : diastolicField).focus();
    });

    update();
}
