const panel = document.querySelector('[data-oximeter-ocr]');
const pulse = document.getElementById('value_primary');
const oxygen = document.getElementById('oxygen_saturation');

if (panel && pulse && oxygen && pulse.form?.querySelector('[name="measurement_type"]')?.value === 'heart_rate') {
    const file = panel.querySelector('[data-oximeter-file]');
    const preview = panel.querySelector('[data-oximeter-preview]');
    const scan = panel.querySelector('[data-oximeter-scan]');
    const status = panel.querySelector('[data-oximeter-status]');
    const filename = panel.querySelector('[data-measurement-upload-filename]');
    const removeButton = panel.querySelector('[data-measurement-upload-remove]');
    let objectUrl, controller, version = 0;
    let appliedOcrValues = null;
    const changed = () => { version += 1; };
    pulse.addEventListener('input', changed);
    pulse.addEventListener('change', changed);
    oxygen.addEventListener('input', changed);
    oxygen.addEventListener('change', changed);
    const setField = (field, value) => {
        field.value = value === null ? '' : String(value);
        field.dispatchEvent(new Event('input', { bubbles: true }));
        field.dispatchEvent(new Event('change', { bubbles: true }));
    };
    const clearPreview = () => {
        if (objectUrl) URL.revokeObjectURL(objectUrl);
        objectUrl = undefined;
        preview.removeAttribute('src');
        preview.hidden = true;
    };
    const setStatus = (message, isError = false) => {
        status.textContent = message;
        status.setAttribute('role', isError ? 'alert' : 'status');
        status.dataset.state = isError ? 'error' : 'status';
    };
    const clearAppliedOcrValues = () => {
        if (!appliedOcrValues) return;
        [pulse, oxygen].forEach((field, index) => {
            if (field.value !== appliedOcrValues[index]) return;
            setField(field, '');
        });
        appliedOcrValues = null;
    };
    const validFile = () => file.files?.[0] && ['image/jpeg', 'image/png', 'image/webp'].includes(file.files[0].type)
        && file.files[0].size > 0 && file.files[0].size <= 2 * 1024 * 1024;
    const handleFileChange = () => {
        changed();
        controller?.abort();
        clearPreview();
        clearAppliedOcrValues();
        const selected = file.files?.[0];
        filename.textContent = selected?.name || 'No image selected';
        removeButton.disabled = !selected;
        if (!selected) {
            setStatus('Image removed. Manually entered measurements were kept.');
            return;
        }
        if (!validFile()) {
            setStatus('Choose a JPEG, PNG or WEBP photo larger than 0 bytes and up to 2 MB. Existing entries were kept.', true);
            return;
        }
        objectUrl = URL.createObjectURL(file.files[0]);
        preview.src = objectUrl;
        preview.hidden = false;
        setStatus('Photo selected. Scan the image to review its readings.');
    };
    file.addEventListener('change', handleFileChange);
    file.addEventListener('cancel', () => {
        setStatus('Image selection cancelled. Your current image and entries were kept.');
    });
    removeButton.addEventListener('click', event => {
        event.preventDefault();
        event.stopPropagation();
        file.value = '';
        file.dispatchEvent(new Event('change', { bubbles: true }));
    });
    pulse.form.addEventListener('reset', () => {
        changed(); controller?.abort(); clearPreview(); status.textContent = '';
    });
    // Invalidate in-flight scans before the existing Save submission proceeds.
    pulse.form.addEventListener('submit', () => { changed(); controller?.abort(); });
    scan.addEventListener('click', async () => {
        if (scan.disabled) return;
        if (!validFile()) {
            setStatus('Choose a JPEG, PNG or WEBP photo larger than 0 bytes and up to 2 MB first.', true);
            return;
        }
        controller = new AbortController();
        const currentController = controller;
        const startVersion = version;
        const startValues = [pulse.value, oxygen.value];
        const timeout = setTimeout(() => currentController.abort(), 100000);
        scan.disabled = true;
        panel.setAttribute('aria-busy', 'true');
        setStatus('Scanning photo. Nothing has been saved.');
        try {
            const body = new FormData();
            body.append('image', file.files[0]);
            const response = await fetch(panel.dataset.ocrUrl, {
                method: 'POST', body, signal: currentController.signal, credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
            });
            const result = await response.json();
            if (version !== startVersion) return;
            if (startValues.some((value, i) => value !== [pulse.value, oxygen.value][i])) {
                setStatus('Your entries changed while scanning and were kept. Scan again when ready.');
                return;
            }
            const reading = (value, max) => Number.isInteger(value) && value >= 1 && value <= max ? value : null;
            const pr = reading(result.pulse_rate, 400), spo2 = reading(result.oxygen_saturation, 100);
            if (!response.ok || result.success !== true || result.needs_review !== true || (pr === null && spo2 === null)) {
                throw new Error('unreadable');
            }
            setField(pulse, pr);
            setField(oxygen, spo2);
            appliedOcrValues = [pulse.value, oxygen.value];
            setStatus(`${pr === null ? 'PR could not be read. Enter Heart rate manually. ' : 'PR filled Heart rate. '}${spo2 === null ? 'SpO₂ could not be read. It remains blank for optional manual review. ' : 'SpO₂ filled the temporary review field. '}Review and edit the values against your device, then use Save measurement. Only Heart Rate will be saved. Nothing has been saved.`);
        } catch {
            if (version === startVersion) {
                setStatus('Could not scan this photo. The image may be unreadable or scanning unavailable. Your entries were kept; you can enter values manually.', true);
            }
        } finally {
            clearTimeout(timeout);
            scan.disabled = false;
            panel.removeAttribute('aria-busy');
        }
    });
    window.addEventListener('pagehide', () => { controller?.abort(); clearPreview(); });
}
