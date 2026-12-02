import '../css/article-editor.css';

export function httpUrl(value) {
    try { const url = new URL(value); return ['http:', 'https:'].includes(url.protocol) ? url : null; } catch { return null; }
}

export function referenceIssues(rows) {
    const populated = rows.filter(row => row.url.trim() || row.label.trim());
    const issues = [];
    if (populated.length < 1 || populated.length > 10) issues.push('Add between one and ten reference URLs.');
    const seen = new Set();
    populated.forEach(row => {
        const url = httpUrl(row.url.trim());
        if (!url || row.url.length > 2048 || row.label.length > 180) issues.push('Complete each reference with a valid HTTP/HTTPS URL and a label of up to 180 characters.');
        if (url) {
            url.hash = '';
            if (seen.has(url.href)) issues.push('Remove duplicate reference URLs.');
            seen.add(url.href);
        }
    });
    return [...new Set(issues)];
}

function youtubeVideoId(value) {
    const url = httpUrl(value);
    if (!url) return null;
    let id = '';
    if (url.hostname === 'youtu.be') id = url.pathname.replace(/^\/+|\/+$/g, '');
    if (['youtube.com', 'www.youtube.com', 'm.youtube.com'].includes(url.hostname)) {
        const path = url.pathname.replace(/^\/+|\/+$/g, '');
        id = path === 'watch' ? url.searchParams.get('v') : /^(?:embed|shorts)\/([\w-]{11})$/.exec(path)?.[1];
    }
    return /^[\w-]{11}$/.test(id ?? '') ? id : null;
}

function youtubeUrl(value) {
    return youtubeVideoId(value) !== null;
}

export function errorSection(field) {
    if (/^(title|summary|body|takeaways|practical_example)(\.|$)/.test(field)) return 0;
    if (/^(preference_categories|article_preferences)(\.|$)/.test(field)) return 1;
    if (/^(references|youtube_urls|youtube_titles)(\.|$)/.test(field)) return 2;
    if (field === 'scheduled_at') return 3;
    return 3;
}

const form = document.querySelector('[data-article-editor]');
if (form) setupEditor(form);

function setupEditor(form) {
    const root = form.closest('.cp-article-editor');
    root.classList.add('ae-enhanced');
    const find = selector => form.querySelector(selector);
    const all = selector => [...form.querySelectorAll(selector)];
    const sections = all('[data-editor-section]');
    const groups = all('[data-preference-group]');
    const scheduleDialog = find('[data-schedule-confirmation]');
    const scheduleDialogMessage = find('[data-schedule-confirmation-message]');
    const scheduleDialogTitle = find('[data-schedule-confirmation-title-value]');
    const scheduleDialogDate = find('[data-schedule-confirmation-date]');
    const scheduleDialogTime = find('[data-schedule-confirmation-time]');
    const scheduleConfirmButton = find('[data-schedule-confirm-submit]');
    const scheduleCancelButton = find('[data-schedule-confirm-cancel]');
    let scheduleConfirmed = false;
    let pendingScheduleSubmitter = null;
    let scheduleReturnFocus = null;
    const rowsContainer = find('[data-reference-rows]');
    const rows = () => [...rowsContainer.children];
    const nav = all('[data-go-section]');
    let errors = JSON.parse(form.dataset.errors || '[]');
    let active = 0;
    let submitting = false;
    const field = name => form.elements.namedItem(name);
    const snapshot = () => JSON.stringify([...new FormData(form).entries()]);
    const initialSnapshot = snapshot();
    let dirty = false;
    const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const focus = element => {
        element?.focus({ preventScroll: true });
        element?.scrollIntoView({ block: 'center', behavior: reducedMotion() ? 'instant' : 'smooth' });
    };

    function referenceValues() {
        return rows().map(row => ({ url: row.querySelector('[data-reference-url]').value, label: row.querySelector('[data-reference-label]').value }));
    }

    function readiness() {
        const content = [];
        for (const name of ['title', 'summary', 'body']) {
            const input = field(name);
            if (!input.value.trim()) content.push(`Complete the ${name === 'body' ? 'article content' : name}.`);
        }
        if (sections[0].querySelector(':invalid')) content.push('Check the content field lengths.');
        const category = [];
        const selected = groups.filter(group => group.querySelector('legend input').checked);
        if (!selected.length) category.push('Select at least one category.');
        selected.forEach(group => {
            const options = [...group.querySelectorAll('[data-group-options] input')];
            const count = options.filter(input => input.checked).length;
            if (count < 1 || count >= options.length) category.push(`${group.querySelector('legend span').textContent}: choose at least one option and leave at least one unselected.`);
        });
        const references = referenceIssues(referenceValues());
        all('input[name="youtube_urls[]"]').forEach(input => {
            const entry = input.closest('[data-youtube-entry]');
            const titleInput = entry?.querySelector('[data-youtube-title]');
            if (input.value.trim() && (!youtubeUrl(input.value.trim()) || input.value.length > 2048)) references.push('Check the YouTube video link.');
            else if (input.value.trim() && !titleInput?.value.trim()) references.push('Enter a title for each video link.');
        });
        return [content, category, [...new Set(references)]];
    }

    function updateStatus() {
        const issues = readiness();
        nav.forEach((button, index) => {
            const hasErrors = errors.some(key => errorSection(key) === index);
            const ready = index === 3 ? issues.every(list => !list.length) : !issues[index].length;
            button.classList.toggle('ae-has-errors', hasErrors);
            button.querySelector('small').textContent = hasErrors ? 'Errors — review section' : ready ? '✓ Ready' : 'Incomplete';
            find('[data-section-menu]').options[index].textContent = `${index + 1} — ${sections[index].querySelector('h2').textContent.replace(/^\d+ — /, '')}${hasErrors ? ' (errors)' : ready ? ' (ready)' : ''}`;
        });
        const complete = issues.filter(list => !list.length).length;
        find('#article-progress').value = complete;
        find('[data-progress-label]').textContent = `${complete} of 3 requirements complete`;
        if (active === 3) renderPreview(issues.flat());
    }

    function showSection(index, moveFocus = true) {
        active = Math.max(0, Math.min(3, Number(index)));
        sections.forEach((section, number) => { section.hidden = number !== active; });
        nav.forEach((button, number) => {
            if (number === active) button.setAttribute('aria-current', 'step');
            else button.removeAttribute('aria-current');
        });
        find('[data-section-menu]').value = String(active);
        find('[data-section-indicator]').textContent = `Section ${active + 1} of 4`;
        find('[data-previous]').disabled = active === 0;
        find('[data-next]').hidden = active === 3;
        updateStatus();
        if (moveFocus) focus(sections[active].querySelector('h2'));
    }

    groups.forEach(group => {
        const main = group.querySelector('legend input');
        const panel = group.querySelector('[data-group-options]');
        const options = [...panel.querySelectorAll('input')];
        const updateGroup = () => {
            panel.hidden = !main.checked;
            main.setAttribute('aria-expanded', String(main.checked));
            const count = options.filter(input => input.checked).length;
            group.querySelector('[data-selection-count]').textContent = `${count} of ${options.length} selected (maximum ${options.length - 1})`;
            const max = count >= options.length - 1;
            options.forEach(input => {
                input.disabled = !main.checked;
                input.setAttribute('aria-disabled', String(main.checked && max && !input.checked));
            });
            group.querySelector('[data-selection-limit]').textContent = max ? 'Leave at least one option unselected. Deselect a chosen option to select another.' : '';
        };
        main.addEventListener('change', () => {
            if (!main.checked) options.forEach(input => { input.checked = false; });
            updateGroup();
        });
        options.forEach(input => input.addEventListener('change', () => {
            if (input.checked && options.filter(option => option.checked).length >= options.length) {
                input.checked = false;
                group.querySelector('[data-selection-limit]').textContent = 'This option cannot be selected: leave at least one option unselected. Deselect a chosen option first.';
                // Keep all chips keyboard reachable; selected ones remain available for deselection.
                group.querySelector('[data-selection-count]').textContent = `${options.length - 1} of ${options.length} selected (maximum ${options.length - 1})`;
            } else updateGroup();
        }));
        updateGroup();
    });

    all('[data-youtube-entry]').forEach(entry => {
        const urlInput = entry.querySelector('[data-youtube-url]');
        const titleInput = entry.querySelector('[data-youtube-title]');
        const status = entry.querySelector('[data-youtube-title-status]');
        const thumbnailPreview = entry.querySelector('[data-youtube-thumbnail-preview]');
        const thumbnail = thumbnailPreview.querySelector('img');
        const removeButton = entry.querySelector('[data-remove-video]');
        let lookupTimer;
        let lookupSequence = 0;

        function updateThumbnail() {
            const videoId = youtubeVideoId(urlInput.value.trim());
            thumbnailPreview.hidden = true;
            thumbnail.removeAttribute('src');
            if (!videoId) return;

            const thumbnailUrl = `https://i.ytimg.com/vi/${videoId}/hqdefault.jpg`;
            thumbnail.onload = () => {
                if (thumbnail.src === thumbnailUrl) thumbnailPreview.hidden = false;
            };
            thumbnail.onerror = () => {
                if (thumbnail.src === thumbnailUrl) thumbnailPreview.hidden = true;
            };
            thumbnail.src = thumbnailUrl;
        }

        async function lookupTitle(sequence) {
            const url = urlInput.value.trim();
            if (!url || titleInput.value.trim()) return;
            if (!youtubeUrl(url)) {
                status.textContent = 'Enter a valid YouTube link to look up its title.';
                return;
            }

            status.textContent = 'Looking up video title…';
            try {
                const response = await fetch(form.dataset.youtubeTitleEndpoint, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    },
                    body: JSON.stringify({ url }),
                });
                const result = await response.json();
                if (sequence !== lookupSequence || urlInput.value.trim() !== url) return;
                if (response.ok && typeof result.title === 'string' && result.title.trim()) {
                    titleInput.value = result.title.trim();
                    titleInput.dispatchEvent(new Event('change', { bubbles: true }));
                    status.textContent = 'Title loaded from YouTube. You can edit it.';
                } else {
                    status.textContent = 'We could not retrieve the title. Please enter it here.';
                }
            } catch {
                if (sequence === lookupSequence) status.textContent = 'We could not retrieve the title. Please enter it here.';
            }
        }

        urlInput.addEventListener('input', () => {
            lookupSequence++;
            window.clearTimeout(lookupTimer);
            titleInput.value = '';
            status.textContent = '';
            removeButton.hidden = !urlInput.value.trim();
            updateThumbnail();
            const sequence = lookupSequence;
            if (urlInput.value.trim()) lookupTimer = window.setTimeout(() => lookupTitle(sequence), 500);
        });
        titleInput.addEventListener('input', () => {
            status.textContent = titleInput.value.trim() ? 'Manual title will be saved.' : '';
            removeButton.hidden = !urlInput.value.trim() && !titleInput.value.trim();
        });
        removeButton.addEventListener('click', () => {
            urlInput.value = '';
            titleInput.value = '';
            urlInput.dispatchEvent(new Event('input', { bubbles: true }));
            status.textContent = 'Video removed.';
            titleInput.focus();
        });

        updateThumbnail();
        if (urlInput.value.trim() && !titleInput.value.trim()) {
            const sequence = lookupSequence;
            lookupTimer = window.setTimeout(() => lookupTitle(sequence), 0);
        }
    });

    function renumberReferences() {
        rows().forEach((row, index) => {
            row.querySelector('[data-reference-title]').textContent = `Reference ${index + 1}`;
            for (const key of ['url', 'label']) {
                const input = row.querySelector(`[data-reference-${key}]`);
                input.name = `references[${index}][${key}]`;
                input.id = `reference-${key}-${index}`;
                row.querySelector(`[data-reference-${key}-label]`).htmlFor = input.id;
            }
            const remove = row.querySelector('[data-remove-reference]');
            remove.hidden = index === 0;
            remove.setAttribute('aria-label', `Remove reference ${index + 1}`);
        });
        find('[data-reference-count]').textContent = `${rows().length} of 10 references`;
        find('[data-add-reference]').disabled = rows().length >= 10;
    }
    find('[data-add-reference]').addEventListener('click', () => {
        if (rows().length >= 10) return;
        const row = rows()[0].cloneNode(true);
        row.querySelectorAll('input').forEach(input => { input.value = ''; input.removeAttribute('aria-invalid'); input.removeAttribute('aria-describedby'); });
        row.querySelector('[data-reference-url]').setAttribute('aria-describedby', 'references-help');
        row.querySelectorAll('[data-error-for]').forEach(error => error.remove());
        rowsContainer.append(row);
        renumberReferences();
        find('[data-reference-announcement]').textContent = `Reference ${rows().length} added.`;
        focus(row.querySelector('input'));
        changed();
    });
    rowsContainer.addEventListener('click', event => {
        const button = event.target.closest('[data-remove-reference]');
        if (!button || rows().length <= 1) return;
        const row = button.closest('[data-reference-row]');
        const index = rows().indexOf(row);
        if (index === 0) return;
        row.remove();
        // Index-based server messages become stale after removal; keep the summary until resubmission.
        rows().forEach(item => item.querySelectorAll('[data-error-for]').forEach(error => error.remove()));
        rows().forEach(item => item.querySelectorAll('input').forEach(input => { input.removeAttribute('aria-invalid'); input.removeAttribute('aria-describedby'); }));
        renumberReferences();
        focus(rows()[Math.min(index, rows().length - 1)].querySelector('input'));
        find('[data-reference-announcement]').textContent = `Reference removed. ${rows().length} ${rows().length === 1 ? 'reference remains' : 'references remain'}.`;
        changed();
    });

    function append(parent, tag, text) { const node = document.createElement(tag); node.textContent = text; parent.append(node); return node; }
    function renderPreview(issues) {
        const readinessNode = find('[data-readiness]');
        readinessNode.replaceChildren();
        append(readinessNode, 'strong', issues.length ? 'Before publishing' : 'Ready for publication checks');
        if (issues.length) { const list = append(readinessNode, 'ul', ''); issues.forEach(issue => append(list, 'li', issue)); }
        else append(readinessNode, 'p', 'Required fields are complete. The server validates your entries when you publish.');
        const preview = find('[data-preview]');
        preview.replaceChildren();
        append(preview, 'h3', field('title').value || 'Untitled draft');
        append(preview, 'p', field('summary').value);
        append(preview, 'p', field('body').value);
        const takeaways = all('input[name="takeaways[]"]').map(input => input.value).filter(value => value.trim());
        if (takeaways.length) { append(preview, 'h4', 'Key takeaways'); const list = append(preview, 'ul', ''); takeaways.forEach(value => append(list, 'li', value)); }
        if (field('practical_example').value.trim()) { append(preview, 'h4', 'Practical everyday example'); append(preview, 'p', field('practical_example').value); }
        groups.filter(group => group.querySelector('legend input').checked).forEach(group => {
            const labels = [...group.querySelectorAll('[data-group-options] input:checked')].map(input => input.nextElementSibling.textContent);
            append(preview, 'h4', group.querySelector('legend span').textContent);
            append(preview, 'p', labels.join(', ') || 'No options selected');
        });
        const links = referenceValues().filter(row => row.url.trim() || row.label.trim());
        if (links.length) { append(preview, 'h4', 'References'); const list = append(preview, 'ol', ''); links.forEach(row => addLink(list, row.url, row.label)); }
        const videos = all('input[name="youtube_urls[]"]');
        const videoTitles = all('input[name="youtube_titles[]"]');
        const availableVideos = videos.map((input, index) => ({ input, title: videoTitles[index]?.value.trim() || '' })).filter(video => video.input.value.trim());
        if (availableVideos.length) { append(preview, 'h4', 'Optional videos'); const list = append(preview, 'ul', ''); availableVideos.forEach(video => addLink(list, video.input.value, video.title)); }
    }
    function addLink(list, value, label) {
        const li = append(list, 'li', '');
        if (httpUrl(value.trim())) { const link = append(li, 'a', `${label || value} (opens in a new tab)`); link.href = value.trim(); link.target = '_blank'; link.rel = 'noopener noreferrer'; }
        else append(li, 'span', `${label || value || 'Incomplete reference'} — add a valid URL`);
    }
    function errorTarget(key) {
        const exactName = key.replace(/\.([^.]+)/g, '[$1]');
        const exact = all('input,textarea').find(input => input.name === exactName || input.name === `${exactName}[]`);
        if (exact && !exact.disabled) return exact;
        if (key === 'scheduled_at') return find('[name="scheduled_at"]');
        if (key.startsWith('article_preferences.')) return document.getElementById(`category-${key.split('.')[1]}`);
        if (key.startsWith('preference_categories')) return groups[0].querySelector('legend input');
        if (key.startsWith('references.')) return rows()[Number(key.split('.')[1])]?.querySelector('[data-reference-url]') || rows()[0].querySelector('input');
        if (key.startsWith('youtube_urls')) return find('input[name="youtube_urls[]"]');
        if (key.startsWith('youtube_titles')) return find('input[name="youtube_titles[]"]');
        return sections[errorSection(key)].querySelector('input:not(:disabled), textarea, h2');
    }
    errors.forEach(key => { const target = errorTarget(key); target?.setAttribute('aria-invalid', 'true'); });
    all('[data-error-link]').forEach(link => link.addEventListener('click', event => {
        event.preventDefault(); showSection(errorSection(link.dataset.errorLink), false); focus(errorTarget(link.dataset.errorLink));
    }));
    nav.forEach(button => button.addEventListener('click', () => showSection(button.dataset.goSection)));
    find('[data-section-menu]').addEventListener('change', event => showSection(event.target.value));
    find('[data-previous]').addEventListener('click', () => showSection(active - 1));
    find('[data-next]').addEventListener('click', () => showSection(active + 1));
    function changed() { dirty = snapshot() !== initialSnapshot; updateStatus(); }
    form.addEventListener('input', changed);
    form.addEventListener('change', changed);
    window.addEventListener('beforeunload', event => { if (dirty && !submitting) { event.preventDefault(); event.returnValue = ''; } });
    form.addEventListener('submit', event => {
        if (scheduleConfirmed) {
            scheduleConfirmed = false;
            return;
        }

        const submitter = event.submitter;
        if (!(submitter instanceof HTMLButtonElement) || !submitter.matches('[data-schedule]')) return;

        event.preventDefault();
        if (scheduleDialog instanceof HTMLDialogElement && scheduleDialog.open) return;

        pendingScheduleSubmitter = submitter;
        scheduleReturnFocus = submitter;

        const title = field('title').value.trim() || 'Untitled article';
        const value = find('[name="scheduled_at"]')?.value || '';
        const [date, time] = value.split('T');
        const [year, month, day] = (date || '').split('-').map(Number);
        const parsedDate = new Date(Date.UTC(year, month - 1, day));
        const validDate = Number.isInteger(year) && Number.isInteger(month) && Number.isInteger(day)
            && month >= 1 && month <= 12 && day >= 1 && day <= 31
            && parsedDate.getUTCDate() === day;
        const dateLabel = validDate
            ? new Intl.DateTimeFormat(undefined, { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' })
                .format(parsedDate)
            : 'the selected date';
        const [hour, minute] = (time || '').split(':').map(Number);
        const validTime = Number.isInteger(hour) && hour >= 0 && hour <= 23
            && Number.isInteger(minute) && minute >= 0 && minute <= 59;
        const timeLabel = validTime
            ? new Intl.DateTimeFormat('en-MY', { hour: 'numeric', minute: '2-digit', hourCycle: 'h12', timeZone: 'UTC' })
                .format(new Date(Date.UTC(2020, 0, 1, hour, minute)))
            : 'the selected time';
        const action = submitter.textContent.trim();
        const message = 'Review these details before scheduling the article.';

        if (scheduleDialogMessage) scheduleDialogMessage.textContent = message;
        if (scheduleDialogTitle) scheduleDialogTitle.textContent = title;
        if (scheduleDialogDate) scheduleDialogDate.textContent = dateLabel;
        if (scheduleDialogTime) scheduleDialogTime.textContent = `${timeLabel} MYT (Asia/Kuala_Lumpur)`;
        if (scheduleConfirmButton) scheduleConfirmButton.textContent = action;

        if (!(scheduleDialog instanceof HTMLDialogElement) || typeof scheduleDialog.showModal !== 'function') {
            pendingScheduleSubmitter = null;
            if (window.confirm(`${message} ${title} — ${dateLabel} at ${timeLabel} Malaysia time?`)) {
                scheduleConfirmed = true;
                form.requestSubmit(submitter);
            } else {
                scheduleReturnFocus?.focus({ preventScroll: true });
                scheduleReturnFocus = null;
            }
            return;
        }

        scheduleDialog.showModal();
        scheduleCancelButton?.focus({ preventScroll: true });
    });
    scheduleCancelButton?.addEventListener('click', () => scheduleDialog?.close('cancel'));
    scheduleConfirmButton?.addEventListener('click', () => {
        if (!(pendingScheduleSubmitter instanceof HTMLButtonElement) || !pendingScheduleSubmitter.isConnected) return;
        const submitter = pendingScheduleSubmitter;
        pendingScheduleSubmitter = null;
        scheduleConfirmed = true;
        scheduleDialog?.close('confirm');
        form.requestSubmit(submitter);
    });
    scheduleDialog?.addEventListener('close', () => {
        if (scheduleDialog.returnValue !== 'confirm') {
            pendingScheduleSubmitter = null;
            scheduleReturnFocus?.focus({ preventScroll: true });
        }
        scheduleReturnFocus = null;
    });
    form.addEventListener('keydown', event => {
        if (event.key !== 'Enter' || !event.target.matches('input')) return;
        event.preventDefault();
        if (event.target.type !== 'checkbox') form.requestSubmit(find('[data-save-draft]'));
    });
    form.addEventListener('submit', event => {
        if (event.defaultPrevented) return;
        if (submitting) { event.preventDefault(); return; }
        submitting = true;
        const intentValue = event.submitter?.value || 'draft';
        const publishing = intentValue === 'publish';
        const scheduling = intentValue === 'schedule';
        // Retain the chosen action before disabling submit controls.
        if (!form.querySelector('input[type="hidden"][name="intent"]')) {
            const intent = document.createElement('input'); intent.type = 'hidden'; intent.name = 'intent'; intent.value = intentValue; form.append(intent);
        }
        all('button[type="submit"]').forEach(button => { button.disabled = true; });
        const status = find('[data-save-status]');
        status.hidden = false;
        status.textContent = scheduling ? 'Saving article schedule…' : publishing ? 'Saving article…' : 'Saving draft…';
        form.setAttribute('aria-busy', 'true');
    });
    window.addEventListener('pageshow', event => {
        if (!event.persisted) return;
        submitting = false;
        form.querySelector('input[name="intent"]')?.remove();
        all('button[type="submit"]').forEach(button => { button.disabled = false; });
        find('[data-save-status]').hidden = true;
        form.removeAttribute('aria-busy');
    });
    renumberReferences();
    showSection(errors.length ? errorSection(errors[0]) : 0, false);
    if (errors.length) requestAnimationFrame(() => focus(errorTarget(errors[0])));
}
