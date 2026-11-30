const panel = document.querySelector('[data-oximeter-ocr]');
const pulse = document.getElementById('value_primary');
const oxygen = document.getElementById('oxygen_saturation');

if (panel && pulse && oxygen && pulse.form?.querySelector('[name="measurement_type"]')?.value === 'heart_rate') {
    const file = panel.querySelector('[data-oximeter-file]');
    const preview = panel.querySelector('[data-oximeter-preview]');
    const scan = panel.querySelector('[data-oximeter-scan]');
    const status = panel.querySelector('[data-oximeter-status]');
    let objectUrl, controller, version = 0;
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
    const validFile = () => file.files?.[0] && ['image/jpeg', 'image/png', 'image/webp'].includes(file.files[0].type)
        && file.files[0].size > 0 && file.files[0].size <= 2 * 1024 * 1024;
    file.addEventListener('change', () => {
        changed();
        controller?.abort();
        clearPreview();
        status.textContent = '';
        if (!validFile()) {
            status.textContent = 'Choose a JPEG, PNG or WEBP photo up to 2 MB. Existing entries were kept.';
            return;
        }
        objectUrl = URL.createObjectURL(file.files[0]);
        preview.src = objectUrl;
        preview.hidden = false;
    });
    pulse.form.addEventListener('reset', () => {
        changed(); controller?.abort(); clearPreview(); status.textContent = '';
    });
    // Invalidate in-flight scans before the existing Save submission proceeds.
    pulse.form.addEventListener('submit', () => { changed(); controller?.abort(); });
    scan.addEventListener('click', async () => {
        if (scan.disabled) return;
        if (!validFile()) {
            status.textContent = 'Choose a JPEG, PNG or WEBP photo up to 2 MB first.';
            return;
        }
        controller = new AbortController();
        const currentController = controller;
        const startVersion = version;
        const startValues = [pulse.value, oxygen.value];
        const timeout = setTimeout(() => currentController.abort(), 100000);
        scan.disabled = true;
        panel.setAttribute('aria-busy', 'true');
        status.textContent = 'Scanning photo. Nothing has been saved.';
        try {
            const body = new FormData();
            body.append('image', file.files[0]);
            const response = await fetch(panel.dataset.ocrUrl, {
                method: 'POST', body, signal: currentController.signal, credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
            });
            const result = await response.json();
            if (version !== startVersion || startValues.some((value, i) => value !== [pulse.value, oxygen.value][i])) {
                status.textContent = 'Your entries changed while scanning and were kept. Scan again when ready.';
                return;
            }
            const reading = (value, max) => Number.isInteger(value) && value >= 1 && value <= max ? value : null;
            const pr = reading(result.pulse_rate, 400), spo2 = reading(result.oxygen_saturation, 100);
            if (!response.ok || result.success !== true || result.needs_review !== true || (pr === null && spo2 === null)) {
                throw new Error('unreadable');
            }
            setField(pulse, pr);
            setField(oxygen, spo2);
            status.textContent = `${pr === null ? 'PR could not be read. Enter Heart rate manually. ' : 'PR filled Heart rate. '}${spo2 === null ? 'SpO₂ could not be read. It remains blank for optional manual review. ' : 'SpO₂ filled the temporary review field. '}Review and edit the values against your device, then use Save measurement. Only Heart Rate will be saved. Nothing has been saved.`;
        } catch {
            status.textContent = version !== startVersion
                ? 'Scan cancelled. Your entries were kept.'
                : 'Could not scan this photo. The image may be unreadable or scanning unavailable. Your entries were kept; you can enter values manually.';
        } finally {
            clearTimeout(timeout);
            scan.disabled = false;
            panel.removeAttribute('aria-busy');
        }
    });
    window.addEventListener('pagehide', () => { controller?.abort(); clearPreview(); });
}
