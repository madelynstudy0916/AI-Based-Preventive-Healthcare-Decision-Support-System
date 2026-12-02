import { BLOOD_PRESSURE_LIMITS } from './blood-pressure-policy.js';

const panel = document.querySelector('[data-bp-ocr]');
const systolicField = document.getElementById('value_primary');
const diastolicField = document.getElementById('value_secondary');
const pulseField = document.getElementById('bp_ocr_pulse');
const isBloodPressureForm = systolicField instanceof HTMLInputElement
    && diastolicField instanceof HTMLInputElement
    && systolicField.form === diastolicField.form
    && systolicField.form?.querySelector('[name="measurement_type"]')?.value === 'blood_pressure';
const readingFields = [systolicField, diastolicField, pulseField].filter(field => field instanceof HTMLInputElement);

export const classifyPulse = (pulseText) => {
    const text = String(pulseText ?? '').trim();
    if (text === '') return { level: 'neutral', label: 'Pulse unavailable', outsideRange: false };
    const pulse = Number(text);
    if (!/^\d+$/.test(text) || !Number.isSafeInteger(pulse) || pulse <= 0) {
        return { level: 'neutral', label: 'Pulse unavailable', outsideRange: false };
    }
    if (pulse < 60) return { level: 'caution', label: 'Caution: low pulse', outsideRange: true };
    if (pulse <= 100) return { level: 'normal', label: 'Normal resting pulse range', outsideRange: false };
    return { level: 'warning', label: 'Warning: elevated pulse', outsideRange: true };
};

export const canSubmitPulseReview = ({ pulseText, reviewedSignature, currentSignature, acknowledged }) =>
    !classifyPulse(pulseText).outsideRange
    || (acknowledged === true && reviewedSignature === currentSignature);

if (isBloodPressureForm && pulseField instanceof HTMLInputElement) {
    const form = systolicField.form;
    const checkButton = form.querySelector('[data-bp-check-reading]');
    const review = form.querySelector('[data-bp-reading-review]');
    const checkStatus = form.querySelector('[data-bp-check-status]');
    const pressureReview = form.querySelector('[data-bp-review-pressure]');
    const pulseReview = form.querySelector('[data-bp-review-pulse]');
    const acknowledgement = form.querySelector('[data-bp-pulse-checkbox]');
    const acknowledgementContainer = form.querySelector('[data-bp-pulse-acknowledgement]');
    const submitButton = form.querySelector('button[type="submit"]');
    let checked = false;
    let acknowledged = false;
    let reviewedSignature = '';

    const currentSignature = () => `${systolicField.value}|${diastolicField.value}|${pulseField.value}`;
    const setPulseVisualState = (classification) => {
        pulseReview.classList.remove('bp-pulse-neutral', 'bp-pulse-normal', 'bp-pulse-caution', 'bp-pulse-warning');
        if (classification.level === 'caution') pulseReview.classList.add('bp-pulse-caution');
        else if (classification.level === 'warning') pulseReview.classList.add('bp-pulse-warning');
        else if (classification.level === 'normal') pulseReview.classList.add('bp-pulse-normal');
        else pulseReview.classList.add('bp-pulse-neutral');
    };
    const updateSubmissionRequirement = () => {
        const classification = classifyPulse(pulseField.value);
        const allowed = canSubmitPulseReview({
            pulseText: pulseField.value,
            reviewedSignature,
            currentSignature: currentSignature(),
            acknowledged,
        });
        if (submitButton instanceof HTMLButtonElement) submitButton.disabled = classification.outsideRange && !allowed;
    };

    const invalidateReview = () => {
        checked = false;
        acknowledged = false;
        reviewedSignature = '';
        if (acknowledgement instanceof HTMLInputElement) acknowledgement.checked = false;
        acknowledgementContainer.hidden = true;
        review.hidden = true;
        if (checkStatus) {
            checkStatus.textContent = 'Readings changed. Click Check Reading again to review the current values.';
            checkStatus.hidden = false;
        }
        updateSubmissionRequirement();
    };
    for (const field of readingFields) {
        field.addEventListener('input', invalidateReview);
        field.addEventListener('change', invalidateReview);
    }
    form.addEventListener('reset', invalidateReview);

    checkButton.addEventListener('click', () => {
        checked = true;
        acknowledged = false;
        if (acknowledgement instanceof HTMLInputElement) acknowledgement.checked = false;
        checkStatus.textContent = '';
        checkStatus.hidden = true;
        pressureReview.textContent = '';
        pulseReview.textContent = '';
        pulseReview.className = '';
        acknowledgementContainer.hidden = true;
        review.hidden = false;
        const pressureValid = (field, limits) => field.value.trim() !== ''
            && field.validity.valid
            && Number.isFinite(field.valueAsNumber)
            && field.valueAsNumber >= limits.min
            && field.valueAsNumber <= limits.max;
        const pressuresValid = pressureValid(systolicField, BLOOD_PRESSURE_LIMITS.systolic)
            && pressureValid(diastolicField, BLOOD_PRESSURE_LIMITS.diastolic);
        if (!pressuresValid) {
            pressureReview.textContent = `Enter valid Systolic values from ${BLOOD_PRESSURE_LIMITS.systolic.min} to ${BLOOD_PRESSURE_LIMITS.systolic.max} mmHg and Diastolic values from ${BLOOD_PRESSURE_LIMITS.diastolic.min} to ${BLOOD_PRESSURE_LIMITS.diastolic.max} mmHg in the fields, then click Check Reading again.`;
            reviewedSignature = '';
            checked = false;
            updateSubmissionRequirement();
            return;
        }
        const pulseText = pulseField.value.trim();
        const pulse = Number(pulseText);
        if (pulseText !== '' && (!/^\d+$/.test(pulseText) || !Number.isSafeInteger(pulse) || pulse <= 0)) {
            pulseReview.textContent = 'Enter a positive whole-number pulse in bpm, or leave Pulse blank, then click Check Reading again.';
            return;
        }

        pressureReview.textContent = `Entered blood pressure: SYS ${systolicField.value} / DIA ${diastolicField.value} mmHg. Check both values against your monitor.`;
        if (systolicField.valueAsNumber <= diastolicField.valueAsNumber || diastolicField.valueAsNumber === 0) {
            pressureReview.textContent += ' Verify this transcription carefully; correct any missing or reversed digits.';
        }
        if (pulseText === '') {
            const classification = classifyPulse(pulseText);
            setPulseVisualState(classification);
            pulseReview.textContent = 'Pulse unavailable: no pulse reading is available for comparison. You can still review and save your blood pressure measurement.';
            reviewedSignature = currentSignature();
            updateSubmissionRequirement();
        } else if (pulse < 60) {
            setPulseVisualState(classifyPulse(pulseText));
            pulseReview.textContent = 'Caution: Pulse below the typical adult resting range. Check that the number matches your monitor and consider whether you were resting quietly before measurement. If appropriate, repeat the physical measurement after resting. If a low resting pulse persists, discuss it with a healthcare professional.';
            reviewedSignature = currentSignature();
        } else if (pulse <= 100) {
            setPulseVisualState(classifyPulse(pulseText));
            pulseReview.textContent = 'Normal: Pulse 60–100 bpm is within the typical adult resting range. This comparison applies when the measurement was taken at rest.';
            reviewedSignature = currentSignature();
        } else {
            setPulseVisualState(classifyPulse(pulseText));
            pulseReview.textContent = 'Warning: Pulse above the typical adult resting range. Check that the number matches your monitor and consider whether you were resting quietly before measurement. If appropriate, repeat the physical measurement after resting. If an elevated resting pulse persists, discuss it with a healthcare professional. If this comes with concerning symptoms such as severe chest pain, fainting, severe shortness of breath or confusion, seek urgent medical care.';
            reviewedSignature = currentSignature();
        }
        const classification = classifyPulse(pulseText);
        acknowledgementContainer.hidden = !classification.outsideRange;
        updateSubmissionRequirement();
    });

    if (acknowledgement instanceof HTMLInputElement) {
        acknowledgement.addEventListener('change', () => {
            acknowledged = acknowledgement.checked
                && checked
                && reviewedSignature === currentSignature()
                && classifyPulse(pulseField.value).outsideRange;
            updateSubmissionRequirement();
        });
    }

    form.addEventListener('submit', (event) => {
        const classification = classifyPulse(pulseField.value);
        if (!classification.outsideRange) return;
        const allowed = canSubmitPulseReview({
            pulseText: pulseField.value,
            reviewedSignature,
            currentSignature: currentSignature(),
            acknowledged,
        });
        if (!allowed) {
            event.preventDefault();
            acknowledgementContainer.hidden = false;
            if (acknowledgement instanceof HTMLInputElement) acknowledgement.focus();
            checkStatus.textContent = 'Review the three current values with Check Reading and acknowledge the pulse warning before saving.';
            checkStatus.hidden = false;
        }
    }, true);
}

if (panel instanceof HTMLElement && isBloodPressureForm) {
    const fileInput = panel.querySelector('[data-bp-ocr-file]');
    const scanButton = panel.querySelector('[data-bp-ocr-scan]');
    const status = panel.querySelector('[data-bp-ocr-status]');
    const preview = panel.querySelector('[data-bp-ocr-preview]');
    const filename = panel.querySelector('[data-measurement-upload-filename]');
    const removeButton = panel.querySelector('[data-measurement-upload-remove]');
    const allowedTypes = new Set(['image/jpeg', 'image/png', 'image/webp']);
    const maxBytes = 2 * 1024 * 1024;
    let previewUrl;
    let activeRequest;
    let revision = 0;
    let appliedOcrReadings = null;

    const setStatus = (message, isError = false) => {
        status.textContent = message;
        status.setAttribute('role', isError ? 'alert' : 'status');
        status.dataset.state = isError ? 'error' : 'status';
    };
    const fileError = (file) => {
        if (!file) return 'Choose a JPEG, PNG or WEBP monitor photo first.';
        if (file.size === 0 || file.size > maxBytes) return 'Choose an image larger than 0 bytes and no larger than 2 MB. You can still enter the values manually.';
        if (!allowedTypes.has(file.type)) return 'Choose a JPEG, PNG or WEBP monitor photo. You can still enter the values manually.';
        return null;
    };
    const clearPreview = () => {
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = null;
        preview.removeAttribute('src');
        preview.hidden = true;
    };

    const clearAppliedOcrReadings = () => {
        if (!appliedOcrReadings) return;
        readingFields.forEach((field, index) => {
            if (field.value !== appliedOcrReadings[index]) return;
            field.value = '';
            field.dispatchEvent(new Event('input', { bubbles: true }));
            field.dispatchEvent(new Event('change', { bubbles: true }));
        });
        appliedOcrReadings = null;
    };

    const handleFileChange = () => {
        revision += 1;
        activeRequest?.abort();
        clearPreview();
        clearAppliedOcrReadings();
        const file = fileInput.files?.[0];
        filename.textContent = file?.name || 'No image selected';
        removeButton.disabled = !file;
        if (!file) {
            setStatus('Image removed. Manually entered measurements were kept.');
            return;
        }
        const error = fileError(file);
        setStatus(error || 'Photo selected. Click Scan to recognise the readings.', Boolean(error));
        if (!error) {
            previewUrl = URL.createObjectURL(file);
            preview.src = previewUrl;
            preview.hidden = false;
        }
    };

    fileInput.addEventListener('change', handleFileChange);
    fileInput.addEventListener('cancel', () => {
        setStatus('Image selection cancelled. Your current image and entries were kept.');
    });
    removeButton.addEventListener('click', event => {
        event.preventDefault();
        event.stopPropagation();
        fileInput.value = '';
        fileInput.dispatchEvent(new Event('change', { bubbles: true }));
    });
    for (const field of readingFields) {
        field.addEventListener('input', () => { revision += 1; });
        field.addEventListener('change', () => { revision += 1; });
    }
    window.addEventListener('pagehide', () => {
        revision += 1;
        activeRequest?.abort();
        clearPreview();
    });

    scanButton.addEventListener('click', async () => {
        if (activeRequest) return;
        const file = fileInput.files?.[0];
        const error = fileError(file);
        if (error) {
            setStatus(error, true);
            fileInput.focus();
            return;
        }

        const scanRevision = revision;
        const originalValues = readingFields.map(field => field.value);
        const controller = new AbortController();
        activeRequest = controller;
        const timeout = setTimeout(() => controller.abort(), 95000);
        const originalLabel = scanButton.textContent;
        scanButton.disabled = true;
        scanButton.textContent = 'Processing image...';
        panel.setAttribute('aria-busy', 'true');
        setStatus('Processing image. Your photo is used for this scan and is not stored by CarePulse.');

        try {
            const formData = new FormData();
            formData.append('image', file, file.name);
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
            const response = await fetch(panel.dataset.ocrUrl, {
                method: 'POST',
                headers: { Accept: 'application/json', ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}) },
                body: formData,
                credentials: 'same-origin',
                signal: controller.signal,
            });
            const result = await response.json().catch(() => null);
            if (scanRevision !== revision || fileInput.files?.[0] !== file
                || readingFields.some((field, index) => field.value !== originalValues[index])) {
                if (fileInput.files?.[0] === file) setStatus('The form changed during scanning. Your entries were kept. Scan again or enter the values manually.');
                return;
            }

            const isReading = value => Number.isInteger(value) && value >= 0 && value <= 400;
            if (!response.ok || result?.success !== true || result?.needs_review !== true
                || !isReading(result.systolic) || !isReading(result.diastolic)) {
                const fallback = response.status === 503
                    ? 'Image scanning is temporarily unavailable. You can still enter the blood pressure values manually.'
                    : "We couldn't clearly read the monitor display. Try another photo or enter the values manually.";
                setStatus(typeof result?.message === 'string' ? result.message : fallback, true);
                return;
            }

            systolicField.value = String(result.systolic);
            diastolicField.value = String(result.diastolic);
            const hasPulse = isReading(result.pulse);
            if (pulseField instanceof HTMLInputElement) pulseField.value = hasPulse ? String(result.pulse) : '';
            appliedOcrReadings = readingFields.map(field => field.value);
            for (const field of readingFields) {
                field.dispatchEvent(new Event('input', { bubbles: true }));
                field.dispatchEvent(new Event('change', { bubbles: true }));
            }
            setStatus(hasPulse
                ? 'Blood pressure and Pulse readings were recognised. Review and edit the values, then use Save measurement when ready. Nothing has been saved.'
                : 'Blood pressure readings were recognised. Pulse could not be read. Please enter Pulse manually if you want to check it. Review Systolic and Diastolic before saving. Nothing has been saved.');
            systolicField.focus();
        } catch {
            if (fileInput.files?.[0] === file) setStatus('Image scanning is temporarily unavailable. Your entries were kept; you can enter the blood pressure values manually.');
        } finally {
            clearTimeout(timeout);
            if (activeRequest === controller) {
                activeRequest = null;
                panel.removeAttribute('aria-busy');
                scanButton.disabled = false;
                scanButton.textContent = originalLabel;
            }
        }
    });
}
