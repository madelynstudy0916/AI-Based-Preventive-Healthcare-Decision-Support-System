const panel = document.querySelector('[data-bp-ocr]');
const systolicField = document.getElementById('value_primary');
const diastolicField = document.getElementById('value_secondary');
const pulseField = document.getElementById('bp_ocr_pulse');
const isBloodPressureForm = systolicField instanceof HTMLInputElement
    && diastolicField instanceof HTMLInputElement
    && systolicField.form === diastolicField.form
    && systolicField.form?.querySelector('[name="measurement_type"]')?.value === 'blood_pressure';
const readingFields = [systolicField, diastolicField, pulseField].filter(field => field instanceof HTMLInputElement);

if (isBloodPressureForm && pulseField instanceof HTMLInputElement) {
    const form = systolicField.form;
    const checkButton = form.querySelector('[data-bp-check-reading]');
    const review = form.querySelector('[data-bp-reading-review]');
    const checkStatus = form.querySelector('[data-bp-check-status]');
    const pressureReview = form.querySelector('[data-bp-review-pressure]');
    const pulseReview = form.querySelector('[data-bp-review-pulse]');
    let checked = false;

    const invalidateReview = () => {
        if (!checked) return;
        review.hidden = true;
        pressureReview.textContent = '';
        pulseReview.textContent = '';
        checkStatus.textContent = 'Readings changed. Click Check Reading again to review the current values.';
        checkStatus.hidden = false;
    };
    for (const field of readingFields) {
        field.addEventListener('input', invalidateReview);
        field.addEventListener('change', invalidateReview);
    }
    form.addEventListener('reset', invalidateReview);

    checkButton.addEventListener('click', () => {
        checked = true;
        checkStatus.textContent = '';
        checkStatus.hidden = true;
        pressureReview.textContent = '';
        pulseReview.textContent = '';
        review.hidden = false;
        // Compare only values accepted by the existing numeric form controls
        // and server's 0..400 limits. This does not change Save validation.
        const pressuresValid = [systolicField, diastolicField].every(field =>
            field.value.trim() !== '' && field.validity.valid
            && Number.isFinite(field.valueAsNumber) && field.valueAsNumber >= 0 && field.valueAsNumber <= 400);
        if (!pressuresValid) {
            pressureReview.textContent = 'Enter valid Systolic and Diastolic values from 0 to 400 mmHg in the existing fields, then click Check Reading again.';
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
            pulseReview.textContent = 'No pulse reading is available for comparison. You can still review and save your blood pressure measurement.';
        } else if (pulse < 60) {
            pulseReview.textContent = 'Your pulse is below the typical adult resting range. This may be normal for some physically active people or may have other explanations. Check the recognised value and consider whether the measurement was taken at rest.';
        } else if (pulse <= 100) {
            pulseReview.textContent = 'Your pulse is within the typical resting range for most adults. This comparison applies when the measurement was taken at rest.';
        } else {
            pulseReview.textContent = 'Your pulse is above the typical adult resting range. Check that the value was recognised correctly and consider whether you had rested quietly before taking the measurement. If appropriate, take another measurement after resting.';
        }
    });
}

if (panel instanceof HTMLElement && isBloodPressureForm) {
    const fileInput = panel.querySelector('[data-bp-ocr-file]');
    const scanButton = panel.querySelector('[data-bp-ocr-scan]');
    const status = panel.querySelector('[data-bp-ocr-status]');
    const preview = panel.querySelector('[data-bp-ocr-preview]');
    const allowedTypes = new Set(['image/jpeg', 'image/png', 'image/webp']);
    const maxBytes = 2 * 1024 * 1024;
    let previewUrl;
    let activeRequest;
    let revision = 0;

    const setStatus = (message) => { status.textContent = message; };
    const fileError = (file) => {
        if (!file) return 'Choose a JPEG, PNG or WEBP monitor photo first.';
        if (file.size > maxBytes) return 'The image must be 2 MB or smaller. You can still enter the values manually.';
        if (file.type && !allowedTypes.has(file.type)) return 'Choose a JPEG, PNG or WEBP monitor photo. You can still enter the values manually.';
        return null;
    };
    const clearPreview = () => {
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = null;
        preview.removeAttribute('src');
        preview.hidden = true;
    };

    fileInput.addEventListener('change', () => {
        revision += 1;
        activeRequest?.abort();
        clearPreview();
        const file = fileInput.files?.[0];
        const error = fileError(file);
        setStatus(error || 'Photo selected. Click Scan to recognise the readings.');
        if (!error) {
            previewUrl = URL.createObjectURL(file);
            preview.src = previewUrl;
            preview.hidden = false;
        }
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
            setStatus(error);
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
                setStatus(typeof result?.message === 'string' ? result.message : fallback);
                return;
            }

            systolicField.value = String(result.systolic);
            diastolicField.value = String(result.diastolic);
            const hasPulse = isReading(result.pulse);
            if (pulseField instanceof HTMLInputElement) pulseField.value = hasPulse ? String(result.pulse) : '';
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
            activeRequest = null;
            panel.removeAttribute('aria-busy');
            scanButton.disabled = false;
            scanButton.textContent = originalLabel;
        }
    });
}
