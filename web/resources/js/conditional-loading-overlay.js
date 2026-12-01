// From Uiverse.io by SmookyDev - [https://uiverse.io/SmookyDev/shaggy-donkey-90](https://uiverse.io/SmookyDev/shaggy-donkey-90)
// MIT License, Copyright (c) SmookyDev (SMOOKY DEV)

const DISPLAY_DELAY = 300;
const RECOVERY_DELAY = 30000;

export const createConditionalLoadingOverlay = (documentRef, windowRef) => {
    const overlay = documentRef.querySelector('[data-loading-overlay-root]');
    const message = overlay?.querySelector('[data-loading-message]');
    const recovery = overlay?.querySelector('[data-loading-recovery]');
    const dismiss = overlay?.querySelector('[data-loading-dismiss]');
    let activeOperation = null;

    const clear = () => {
        if (!activeOperation) return;

        const operation = activeOperation;
        activeOperation = null;
        windowRef.clearTimeout(operation.displayTimer);
        windowRef.clearTimeout(operation.recoveryTimer);
        overlay.hidden = true;
        recovery.hidden = true;
        dismiss.hidden = true;
    };

    const begin = (statusMessage = 'Please wait…') => {
        if (!(overlay && message && recovery && dismiss)) return () => {};

        clear();
        const operation = { displayTimer: null, recoveryTimer: null };
        activeOperation = operation;
        overlay.hidden = true;
        recovery.hidden = true;
        dismiss.hidden = true;
        message.textContent = statusMessage;

        operation.displayTimer = windowRef.setTimeout(() => {
            if (activeOperation !== operation) return;

            overlay.hidden = false;
            operation.recoveryTimer = windowRef.setTimeout(() => {
                if (activeOperation !== operation) return;
                recovery.hidden = false;
                dismiss.hidden = false;
            }, RECOVERY_DELAY);
        }, DISPLAY_DELAY);

        return () => {
            if (activeOperation === operation) clear();
        };
    };

    dismiss?.addEventListener('click', clear);
    documentRef.addEventListener('carepulse:loading:start', (event) => {
        event.detail.finish = begin(event.detail.message);
    });
    windowRef.addEventListener('pagehide', clear);
    windowRef.addEventListener('pageshow', clear);

    return { begin, clear };
};

let loadingOverlay;

export const initializeConditionalLoadingOverlay = (documentRef, windowRef) => {
    loadingOverlay = createConditionalLoadingOverlay(documentRef, windowRef);
    return loadingOverlay;
};

export const beginConditionalLoading = (statusMessage) => loadingOverlay?.begin(statusMessage) ?? (() => {});
