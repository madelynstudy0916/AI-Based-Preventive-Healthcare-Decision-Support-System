const dialog = document.querySelector('[data-measurement-guide-dialog]');

if (dialog instanceof HTMLDialogElement) {
    const title = dialog.querySelector('[data-measurement-guide-title]');
    const content = dialog.querySelector('[data-measurement-guide-content]');
    const closeButton = dialog.querySelector('[data-measurement-guide-close]');

    document.querySelectorAll('[data-measurement-guide]').forEach((trigger) => {
        trigger.addEventListener('click', () => {
            const template = document.querySelector(`[data-measurement-guide-template="${CSS.escape(trigger.dataset.measurementGuide ?? '')}"]`);
            if (!(template instanceof HTMLTemplateElement) || !(title instanceof HTMLElement) || !(content instanceof HTMLElement)) return;

            title.textContent = trigger.dataset.measurementGuideTitle ?? 'Measurement guide';
            content.replaceChildren(template.content.cloneNode(true));
            if (!dialog.open) dialog.showModal();
            closeButton?.focus();
        });
    });

    closeButton?.addEventListener('click', () => dialog.close());
}
