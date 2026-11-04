import { answerError, calculateBmi, diagnosisAllowsAssessment, progressState } from './assessment-inputs';

const form = document.querySelector('[data-cdc-assessment]');
if (form instanceof HTMLFormElement) {
    const steps = [...form.querySelectorAll('[data-assessment-step]')];
    const questions = [...form.querySelectorAll('[data-question]')];
    const summary = form.querySelector('[data-error-summary]');
    const progress = form.querySelector('[data-assessment-progress]');
    const errors = new Map();
    const diagnosis = () => form.querySelector('[name="diagnosed"]:checked')?.value;
    let current = 0;

    const show = (index, focus = true) => {
        current = Math.max(0, Math.min(index, steps.length - 1));
        steps.forEach((step, position) => { step.hidden = position !== current; });
        const state = progressState(current, steps.slice(1).map(step => step.querySelector('h2').textContent));
        progress.hidden = false;
        progress.querySelector('[data-progress-label]').textContent = state.label;
        progress.querySelector('progress').value = state.value;
        progress.querySelector('progress').max = state.max;
        progress.querySelectorAll('[data-step-label]').forEach((label, index) => {
            if (index + 1 === current) label.setAttribute('aria-current', 'step');
            else label.removeAttribute('aria-current');
        });
        if (focus) steps[current].querySelector('h2')?.focus();
    };
    const valueOf = (question) => {
        const first = question.querySelector('input, select');
        return first?.type === 'radio' ? question.querySelector('input:checked')?.value : first?.value;
    };
    const errorFor = (question) => {
        const first = question.querySelector('input, select');
        const options = first.type === 'radio'
            ? [...question.querySelectorAll('input')].map(control => control.value)
            : first instanceof HTMLSelectElement ? [...first.options].map(option => option.value).filter(Boolean) : null;
        const error = answerError({ name: question.dataset.question, value: valueOf(question), options,
            min: Number(first.min), max: Number(first.max), integer: first.step === '1' });
        if (error) return error;
        if (question.dataset.question === 'weight_kg') {
            const calculation = calculateBmi(Number(form.elements.height_cm.value), Number(form.elements.weight_kg.value));
            if (calculation && !calculation.supported) return 'Check height and weight: calculated BMI must be within 12–98 kg/m² for this model.';
        }
        return '';
    };
    const markQuestion = (question, message) => {
        const output = question.querySelector('[data-input-error]');
        question.classList.toggle('assessment-question-invalid', Boolean(message));
        output.textContent = message;
        output.hidden = !message;
        question.querySelectorAll('input, select').forEach(control => {
            if (message) control.setAttribute('aria-invalid', 'true');
            else control.removeAttribute('aria-invalid');
        });
        if (message) errors.set(question.dataset.question, { question, message });
        else errors.delete(question.dataset.question);
    };
    const renderSummary = (focus = false) => {
        summary.hidden = errors.size === 0;
        summary.querySelector('[data-error-count]').textContent = `${errors.size} ${errors.size === 1 ? 'question still needs' : 'questions still need'} your attention. Review the highlighted questions before continuing.`;
        const links = summary.querySelector('[data-error-links]');
        links.replaceChildren();
        for (const [name, { question, message }] of errors) {
            const item = document.createElement('li');
            const link = document.createElement('a');
            link.href = `#${question.id}`;
            link.dataset.errorTarget = name;
            link.textContent = `${question.dataset.label}: ${message}`;
            item.append(link);
            links.append(item);
        }
        if (focus && errors.size) summary.focus();
    };
    const update = () => {
        const calculation = calculateBmi(Number(form.elements.height_cm.value), Number(form.elements.weight_kg.value));
        form.querySelector('[data-bmi-output]').textContent = !calculation ? 'Enter height and weight to see your calculated BMI.'
            : calculation.supported ? `Calculated BMI: ${calculation.value.toFixed(2)} kg/m². Rounded to ${calculation.encoded} for this model.`
                : 'The calculated BMI is outside this model’s supported 12–98 kg/m² range. Please check your measurements.';
        form.querySelector('[data-existing-care]').hidden = diagnosis() !== 'yes';
        form.querySelector('[data-diagnosed-guidance]').hidden = diagnosis() !== 'yes';
        form.querySelector('[data-unknown-guidance]').hidden = diagnosis() !== 'unknown';
        steps[0].querySelector('[data-continue]').disabled = diagnosis() === 'yes';
    };
    const validateQuestions = (selected) => {
        update();
        selected.forEach(question => markQuestion(question, errorFor(question)));
        renderSummary(true);
        return errors.size === 0;
    };
    form.querySelectorAll('[data-step-controls]').forEach(element => { element.hidden = false; });
    form.querySelectorAll('[data-continue]').forEach(button => button.addEventListener('click', () => {
        if (validateQuestions([...steps[current].querySelectorAll('[data-question]')])) show(current + 1);
    }));
    form.querySelectorAll('[data-back]').forEach(button => button.addEventListener('click', () => { summary.hidden = true; show(current - 1); }));
    form.addEventListener('click', event => {
        const link = event.target.closest('[data-error-target]');
        if (!link) return;
        const question = questions.find(question => question.dataset.question === link.dataset.errorTarget);
        if (!question) return;
        event.preventDefault();
        show(steps.indexOf(question.closest('[data-assessment-step]')), false);
        question.querySelector('input, select')?.focus();
    });
    form.addEventListener('focusin', event => {
        const question = event.target.closest('[data-question]');
        const context = question?.closest('[data-assessment-step]')?.querySelector('[data-context-text]');
        if (context) context.textContent = question.dataset.guidance;
    });
    form.addEventListener('input', event => {
        update();
        const question = event.target.closest('[data-question]');
        if (question && errors.has(question.dataset.question)) {
            markQuestion(question, errorFor(question));
            renderSummary();
        }
    });
    form.addEventListener('change', update);
    // Runs before the shared submit lock: Enter advances sections, never bypasses review.
    document.addEventListener('submit', event => {
        if (event.target !== form) return;
        if (current !== steps.length - 1) {
            event.preventDefault(); event.stopImmediatePropagation();
            if (validateQuestions([...steps[current].querySelectorAll('[data-question]')])) show(current + 1);
            return;
        }
        if (!validateQuestions(questions)) {
            event.preventDefault(); event.stopImmediatePropagation();
            const first = errors.values().next().value.question;
            show(steps.indexOf(first.closest('[data-assessment-step]')), false);
            summary.focus();
        }
    }, true);
    let initial = 0;
    const requested = steps.findIndex(step => step.dataset.assessmentStep === form.dataset.startSection);
    if (requested > 0 && diagnosisAllowsAssessment(diagnosis())) initial = requested;
    questions.filter(question => question.classList.contains('assessment-question-invalid')).forEach(question => {
        errors.set(question.dataset.question, { question, message: question.querySelector('[data-input-error]').textContent });
    });
    if (errors.size) initial = steps.indexOf(errors.values().next().value.question.closest('[data-assessment-step]'));
    show(initial, false);
    update();
    if (errors.size) renderSummary(true);
}

window.addEventListener('pageshow', () => {
    document.querySelectorAll('form[data-submitting="true"]').forEach(submittedForm => {
        delete submittedForm.dataset.submitting;
        submittedForm.removeAttribute('aria-busy');
        submittedForm.querySelectorAll('[data-previous-label]').forEach(button => {
            button.disabled = false;
            if (button instanceof HTMLInputElement) button.value = button.dataset.previousLabel;
            else button.textContent = button.dataset.previousLabel;
            button.removeAttribute('aria-label');
            button.classList.remove('button-loading');
        });
    });
});
