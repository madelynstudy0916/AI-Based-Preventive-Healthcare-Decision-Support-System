export function initialiseArticleActivity(reader) {
    const url = reader.dataset.readingActivityUrl;
    const panels = [...reader.querySelectorAll('[data-reader-panel]')];
    if (!url || !panels.length) return;
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    if (!csrf) return;
    let token;
    let completed = false;
    let active = false;
    let failed = false;
    let starting = false;
    let queue = Promise.resolve();
    let visited = new Set();
    let finalSent = false;
    const finalPanel = panels.at(-1);
    const key = panel => panel.id.replace('article-panel-', '');
    const send = (event, section) => {
        queue = queue.then(async () => {
            if (completed || failed) return;
            const controller = new AbortController();
            const timeout = window.setTimeout(() => controller.abort(), 10000);
            try {
                const response = await fetch(url, {
                    method: 'POST', credentials: 'same-origin', keepalive: event === 'pause', signal: controller.signal,
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify({ event, ...(token ? { token } : {}), ...(section ? { section } : {}) }),
                });
                if (response.status === 409) {
                    token = undefined;
                    active = false;
                    visited.clear();
                    finalSent = false;
                    return;
                }
                if (!response.ok) throw new Error('Reading activity unavailable');
                const data = await response.json();
                if (data.token) token = data.token;
                if (data.completed) {
                    completed = true;
                    document.dispatchEvent(new CustomEvent('carepulse:article-read'));
                }
            } catch {
                // Reading, video, PDF, rating and feedback remain independent.
                failed = true;
            } finally { window.clearTimeout(timeout); }
        });
        return queue;
    };
    const contentVisible = panel => {
        if (panel.hidden || !panel.getClientRects().length) return false;
        const bounds = panel.getBoundingClientRect();
        const header = document.querySelector('.cp-header')?.getBoundingClientRect().bottom || 0;
        const tabs = reader.querySelector('[data-reader-tabs]');
        const top = Math.max(header, tabs && !tabs.hidden ? tabs.getBoundingClientRect().bottom : 0);
        return bounds.bottom > top + 2 && bounds.top < window.innerHeight - 2;
    };
    const scan = async () => {
        if (completed || failed || starting) return;
        const unobstructed = !document.querySelector('dialog[open], .cp-checklist-panel:not([hidden])');
        const visible = !document.hidden && document.hasFocus() && unobstructed ? panels.filter(contentVisible) : [];
        if (!visible.length) {
            if (token && active) { active = false; void send('pause'); }
            return;
        }
        if (!token) {
            starting = true;
            await send('start');
            starting = false;
            if (!token || completed || failed) return;
            active = true;
        } else if (!active) {
            active = true;
            void send('resume');
        }
        for (const panel of visible) {
            if (!visited.has(key(panel))) {
                visited.add(key(panel));
                void send('visit', key(panel));
            }
        }
        const end = finalPanel.querySelector('[data-reading-end]')?.getBoundingClientRect();
        const top = document.querySelector('.cp-header')?.getBoundingClientRect().bottom || 0;
        if (!finalSent && visible.includes(finalPanel) && end && end.top >= top && end.bottom <= window.innerHeight) {
            finalSent = true;
            void send('final', key(finalPanel));
        }
    };
    const timer = window.setInterval(async () => {
        await scan();
        if (token && active && !document.hidden && document.hasFocus() && panels.some(contentVisible)) void send('pulse');
    }, 5000);
    const observer = new IntersectionObserver(() => void scan(), { threshold: [0, 0.01, 1] });
    panels.forEach(panel => {
        observer.observe(panel);
        const end = panel.querySelector('[data-reading-end]');
        if (end) observer.observe(end);
    });
    const mutations = new MutationObserver(() => void scan());
    panels.forEach(panel => mutations.observe(panel, { attributes: true, attributeFilter: ['hidden'] }));
    const reactivate = () => {
        // Ask the server again after returning, including a later calendar week.
        // A failed request also starts fresh so unsaved visits are never assumed.
        if (completed || failed) {
            completed = false;
            token = undefined;
            active = false;
            visited.clear();
            finalSent = false;
        }
        failed = false;
        void scan();
    };
    document.addEventListener('visibilitychange', () => { if (document.hidden) void scan(); else reactivate(); });
    window.addEventListener('blur', () => { if (active && token) { active = false; void send('pause'); } });
    window.addEventListener('focus', reactivate);
    window.addEventListener('pagehide', () => { window.clearInterval(timer); if (token && active) void send('pause'); });
    window.addEventListener('pageshow', event => { if (event.persisted) window.location.reload(); });
    void scan();
}
