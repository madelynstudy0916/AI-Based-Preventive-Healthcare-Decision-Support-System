export function initialiseUserChecklist(root) {
    const toggle = root.querySelector('[data-checklist-toggle]');
    const panel = root.querySelector('.cp-checklist-panel');
    const close = root.querySelector('[data-checklist-close]');
    const content = root.querySelector('[data-checklist-content]');
    const message = root.querySelector('[data-checklist-message]');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    let snapshot = JSON.parse(root.querySelector('[data-checklist-initial]').textContent);
    let pending;
    const node = (tag, className, text) => {
        const element = document.createElement(tag);
        if (className) element.className = className;
        if (text !== undefined) element.textContent = text;
        return element;
    };
    const render = state => {
        const samePeriod = snapshot?.period_key === state.period_key;
        const previous = new Map(snapshot?.groups.flatMap(group => group.items.map(item => [item.id, item.completed])) || []);
        const fragment = document.createDocumentFragment();
        for (const group of state.groups) {
            const section = node('section', 'cp-checklist-group');
            section.setAttribute('aria-labelledby', `checklist-${group.id}-heading`);
            const heading = node('h3', '', group.title);
            heading.id = `checklist-${group.id}-heading`;
            section.append(heading, node('p', 'cp-checklist-dates', group.dates), node('p', 'cp-checklist-progress', group.summary));
            const list = node('ul');
            for (const item of group.items) {
                const row = node('li');
                row.dataset.checklistItem = item.id;
                row.dataset.completed = String(item.completed);
                const indicator = node('span', 'cp-checklist-indicator');
                indicator.setAttribute('aria-hidden', 'true');
                indicator.append(node('span'));
                const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
                svg.setAttribute('viewBox', '0 0 24 24');
                const path = document.createElementNS(svg.namespaceURI, 'path');
                path.setAttribute('d', 'M4 12L10 18L20 6');
                svg.append(path);
                indicator.append(svg);
                const copy = node('div');
                copy.append(node('strong', '', item.title), node('span', 'sr-only', item.completed ? 'Completed.' : 'Not completed.'), node('p', 'cp-checklist-item-status', item.status));
                if (!item.completed) {
                    const link = node('a', '', item.action);
                    link.href = item.url;
                    copy.append(link);
                }
                row.append(indicator, copy);
                if (!panel.hidden && samePeriod && previous.get(item.id) === false && item.completed && !reducedMotion.matches) {
                    row.classList.add('cp-checklist-new-completion');
                    window.setTimeout(() => row.classList.remove('cp-checklist-new-completion'), 650);
                }
                list.append(row);
            }
            section.append(list);
            fragment.append(section);
        }
        const hadFocus = content.contains(document.activeElement);
        content.replaceChildren(fragment);
        snapshot = state;
        if (hadFocus) close.focus({ preventScroll: true });
    };
    const refresh = () => {
        if (pending) return pending;
        message.hidden = false;
        message.textContent = 'Updating your checklist…';
        panel.setAttribute('aria-busy', 'true');
        pending = (async () => {
            const controller = new AbortController();
            const timer = window.setTimeout(() => controller.abort(), 10000);
            try {
                const response = await fetch(root.dataset.checklistUrl, { credentials: 'same-origin', headers: { Accept: 'application/json' }, signal: controller.signal, cache: 'no-store' });
                if (!response.ok) throw new Error('Checklist unavailable');
                const state = await response.json();
                if (!Array.isArray(state.groups) || !state.period_key) throw new Error('Invalid checklist');
                render(state);
                message.hidden = true;
            } catch {
                message.textContent = snapshot ? 'Unable to refresh. Showing your last known checklist; open it again to retry.' : 'Your checklist is temporarily unavailable. Open it again to retry.';
            } finally {
                window.clearTimeout(timer);
                panel.removeAttribute('aria-busy');
                pending = null;
            }
        })();
        return pending;
    };
    const closePanel = (restoreFocus = false) => {
        panel.hidden = true;
        toggle.setAttribute('aria-expanded', 'false');
        toggle.setAttribute('aria-label', 'Open your checklist');
        if (restoreFocus) toggle.focus({ preventScroll: true });
    };
    toggle.addEventListener('click', () => {
        if (!panel.hidden) { closePanel(); return; }
        panel.hidden = false;
        root.style.setProperty('--cp-checklist-lift', '0px');
        toggle.setAttribute('aria-expanded', 'true');
        toggle.setAttribute('aria-label', 'Close your checklist');
        close.focus({ preventScroll: true });
        void refresh();
    });
    close.addEventListener('click', () => closePanel(true));
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !panel.hidden) {
            const within = panel.contains(document.activeElement);
            closePanel(within);
        }
    });
    document.addEventListener('pointerdown', event => {
        if (!panel.hidden && !panel.contains(event.target) && !toggle.contains(event.target)) {
            const restore = panel.contains(document.activeElement) && !event.target.closest('button,a,input,select,textarea,[tabindex]');
            closePanel(restore);
        }
    });
    root.querySelector('[data-checklist-top]').addEventListener('click', () => window.scrollTo({ top: 0, behavior: reducedMotion.matches ? 'instant' : 'smooth' }));
    document.addEventListener('visibilitychange', () => { if (!document.hidden) void refresh(); });
    window.addEventListener('focus', refresh);
    window.addEventListener('pageshow', event => { if (event.persisted) void refresh(); });
    document.addEventListener('carepulse:records-updated', refresh);
    document.addEventListener('carepulse:article-read', refresh);

    let positionFrame;
    const position = () => {
        positionFrame = null;
        const viewport = window.visualViewport;
        const keyboard = viewport ? Math.max(0, window.innerHeight - viewport.height - viewport.offsetTop) : 0;
        let lift = keyboard;
        if (panel.hidden) {
            const rect = root.getBoundingClientRect();
            const baseBottom = window.innerHeight - keyboard - 16;
            const height = root.querySelector('.cp-checklist-controls').offsetHeight;
            const fields = [...document.querySelectorAll('main form input:not([type="hidden"]), main form select, main form textarea, main form button')]
                .map(control => control.getBoundingClientRect())
                .filter(bounds => bounds.width && bounds.right > rect.left - 8 && bounds.left < rect.right + 8 && bounds.bottom > 0 && bounds.top < window.innerHeight);
            // Recheck after moving so avoiding one field cannot cover its neighbour.
            for (let pass = 0; pass < fields.length; pass++) {
                const bottom = baseBottom - (lift - keyboard);
                const overlaps = fields.filter(bounds => bounds.bottom > bottom - height - 8 && bounds.top < bottom + 8);
                if (!overlaps.length) break;
                const next = Math.max(lift, ...overlaps.map(bounds => keyboard + baseBottom - bounds.top + 8));
                if (next === lift) break;
                lift = next;
            }
        }
        root.style.setProperty('--cp-checklist-lift', `${Math.min(lift, Math.max(0, window.innerHeight - 230))}px`);
    };
    const schedulePosition = () => { if (!positionFrame) positionFrame = requestAnimationFrame(position); };
    window.addEventListener('resize', schedulePosition);
    window.addEventListener('scroll', schedulePosition, { passive: true });
    document.addEventListener('focusin', schedulePosition);
    window.visualViewport?.addEventListener('resize', schedulePosition);
    position();
}

document.querySelectorAll('[data-user-checklist]').forEach(initialiseUserChecklist);
