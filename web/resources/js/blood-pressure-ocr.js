const panel = document.querySelector('[data-bp-ocr]');

if (panel instanceof HTMLElement) {
    const fileInput = panel.querySelector('[data-bp-ocr-file]');
    const scanButton = panel.querySelector('[data-bp-ocr-scan]');
    const status = panel.querySelector('[data-bp-ocr-status]');
    const review = panel.querySelector('[data-bp-ocr-review]');
    const systolicReview = panel.querySelector('[data-bp-ocr-systolic]');
    const diastolicReview = panel.querySelector('[data-bp-ocr-diastolic]');
    const pulseMessage = panel.querySelector('[data-bp-ocr-pulse]');
    const pulseLink = panel.querySelector('[data-bp-ocr-pulse-link]');
    const useButton = panel.querySelector('[data-bp-ocr-use]');
    const retryButton = panel.querySelector('[data-bp-ocr-retry]');
    const cancelButton = panel.querySelector('[data-bp-ocr-cancel]');
    const allowedTypes = new Set(['image/jpeg', 'image/png', 'image/webp']);
    const maxBytes = 2 * 1024 * 1024;

    const setStatus = (message) => {
        if (status instanceof HTMLElement) status.textContent = message;
    };

    scanButton?.addEventListener('click', async () => {
        const file = fileInput instanceof HTMLInputElement ? fileInput.files?.[0] : null;
        if (!file) {
            setStatus('Choose a JPEG, PNG or WEBP monitor photo first.');
            fileInput?.focus();
            return;
        }
        if ((file.type && !allowedTypes.has(file.type)) || file.size > maxBytes) {
            setStatus(file.size > maxBytes
                ? 'The image must be 2 MB or smaller. You can still enter the values manually.'
                : 'Choose a JPEG, PNG or WEBP monitor photo. You can still enter the values manually.');
            return;
        }

        const originalLabel = scanButton.textContent;
        scanButton.disabled = true;
        scanButton.textContent = 'Processing image…';
        panel.setAttribute('aria-busy', 'true');
        review.hidden = true;
        setStatus('Processing image. Your photo is used for this scan and is not stored by CarePulse.');

        try {
            const formData = new FormData();
            formData.append('image', file, file.name);
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
            const response = await fetch(panel.dataset.ocrUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
                },
                body: formData,
                credentials: 'same-origin',
            });
            const result = await response.json().catch(() => null);

            if (!response.ok || result?.success !== true || result?.needs_review !== true
                || !Number.isInteger(result.systolic) || result.systolic < 0 || result.systolic > 400
                || !Number.isInteger(result.diastolic) || result.diastolic < 0 || result.diastolic > 400
                || !(result.pulse === null || (Number.isInteger(result.pulse) && result.pulse >= 0 && result.pulse <= 400))) {
                const fallback = response.status === 503
                    ? 'Image scanning is temporarily unavailable. You can still enter the blood pressure values manually.'
                    : 'We couldn’t clearly read the monitor display. Try another photo or enter the values manually.';
                setStatus(typeof result?.message === 'string' ? result.message : fallback);
                return;
            }

            systolicReview.value = String(result.systolic);
            diastolicReview.value = String(result.diastolic);
            pulseMessage.textContent = result.pulse === null
                ? 'No pulse value detected by scan.'
                : `Detected pulse: ${result.pulse} bpm. Pulse will not be saved as a separate heart-rate record.`;
            if (pulseLink instanceof HTMLAnchorElement) {
                pulseLink.hidden = result.pulse === null;
                if (result.pulse !== null) {
                    const pulseUrl = new URL(pulseLink.href, window.location.origin);
                    pulseUrl.searchParams.set('pulse', String(result.pulse));
                    pulseUrl.hash = 'add-update';
                    pulseLink.href = pulseUrl.toString();
                }
            }
            review.hidden = false;
            setStatus('Detected readings are ready for review. Nothing has been saved.');
            review.focus();
        } catch {
            setStatus('Image scanning is temporarily unavailable. You can still enter the blood pressure values manually.');
        } finally {
            panel.removeAttribute('aria-busy');
            scanButton.disabled = false;
            scanButton.textContent = originalLabel;
        }
    });

    useButton?.addEventListener('click', () => {
        const systolic = Number(systolicReview?.value);
        const diastolic = Number(diastolicReview?.value);
        const systolicField = document.getElementById('value_primary');
        const diastolicField = document.getElementById('value_secondary');
        if (!Number.isInteger(systolic) || systolic < 0 || systolic > 400
            || !Number.isInteger(diastolic) || diastolic < 0 || diastolic > 400
            || !(systolicField instanceof HTMLInputElement)
            || !(diastolicField instanceof HTMLInputElement)) {
            setStatus('Enter valid numeric systolic and diastolic values, or continue with manual entry.');
            return;
        }

        systolicField.value = String(systolic);
        diastolicField.value = String(diastolic);
        review.hidden = true;
        setStatus('Readings copied to the blood pressure form. Review the date and time, then save to record them. Nothing has been saved yet.');
        systolicField.focus();
    });

    retryButton?.addEventListener('click', () => {
        review.hidden = true;
        if (fileInput instanceof HTMLInputElement) {
            fileInput.value = '';
            fileInput.focus();
        }
        setStatus('Choose another clear photo to try again. Manual entry is still available.');
    });

    cancelButton?.addEventListener('click', () => {
        review.hidden = true;
        setStatus('Scan cancelled. You can enter the blood pressure values manually.');
    });
}
