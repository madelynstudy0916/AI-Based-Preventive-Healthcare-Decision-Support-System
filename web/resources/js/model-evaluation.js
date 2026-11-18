import { initialiseEvaluationNavigation } from './evaluation-navigation';

// Presentation only: chart geometry reads the already formatted table cells.
const page = document.querySelector('[data-evaluation-page]');

if (page) {
    const sectionNavigation = initialiseEvaluationNavigation(page);
    const element = (tag, className, text) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    };

    const source = page.querySelector('#evaluation-candidate-table');
    const chart = page.querySelector('[data-evaluation-comparison]');
    if (source && chart) {
        const rows = [...source.tBodies[0].rows];
        const groups = chart.querySelector('[data-evaluation-bars]');
        [...source.tHead.rows[0].cells].slice(2).forEach((heading, index) => {
            const group = element('div', 'evaluation-bar-group');
            group.append(element('h3', '', heading.textContent.trim()));
            rows.forEach((row, modelIndex) => {
                const name = row.querySelector('[data-evaluation-model-label]').textContent.trim();
                const value = row.cells[index + 2].textContent.trim();
                const bar = element('div', 'evaluation-bar-row');
                bar.dataset.series = String(modelIndex + 1);
                bar.append(element('span', 'evaluation-bar-name', name));
                const track = element('span', 'evaluation-bar-track');
                track.setAttribute('aria-hidden', 'true');
                const fill = element('span', 'evaluation-bar-fill');
                fill.style.setProperty('--evaluation-value', value);
                track.append(fill);
                bar.append(track, element('strong', 'evaluation-bar-value', value));
                group.append(bar);
            });
            const axis = element('div', 'evaluation-bar-axis');
            axis.setAttribute('aria-hidden', 'true');
            axis.append(element('span', '', '0'), element('span', '', '0.5'), element('span', '', '1'));
            group.append(axis);
            groups.append(group);
        });
        chart.hidden = false;
    }

    page.querySelectorAll('[data-evaluation-matrix]').forEach((matrix) => {
        const cells = [...matrix.querySelectorAll('td')];
        const maximum = Math.max(...cells.map(cell => Number(cell.textContent.trim())));
        // Count normalisation affects shading only; counts and metrics are never rewritten.
        cells.forEach((cell) => {
            const intensity = maximum ? Number(cell.textContent.trim()) / maximum : 0;
            cell.style.setProperty('--evaluation-intensity', `${10 + intensity * 32}%`);
        });
    });

    const search = page.querySelector('[data-evaluation-search]');
    const input = search.querySelector('input');
    const clear = search.querySelector('[data-evaluation-search-clear]');
    const results = search.querySelector('ul');
    const status = search.querySelector('[aria-live]');
    const detailsBeforeSearch = new Map();
    let terms = [];
    let matchPattern;
    let searching = false;

    const normalise = text => text.toLowerCase()
        .replace(/roc[\s–—-]*auc/g, 'auc')
        .replace(/sensitivity/g, 'recall')
        .replace(/\brandom[\s_-]+forest\b/g, 'rf')
        .replace(/\blogistic[\s_-]+regression\b/g, 'lr')
        .replace(/reliability/g, 'calibration')
        .replace(/f1[\s–—-]*score/g, 'f1')
        .replace(/[^\p{L}\p{N}]+/gu, ' ').trim();
    const matches = text => terms.every(term => normalise(text).includes(term));
    const escapePattern = text => text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    const buildPattern = () => new RegExp(terms.map(term => {
        if (term === 'recall') return 'recall|sensitivity';
        if (term === 'auc') return 'ROC[\\s–—-]*AUC|AUC';
        if (term === 'rf') return 'Random[\\s_-]+Forest|\\bRF\\b';
        if (term === 'lr') return 'Logistic[\\s_-]+Regression|\\bLR\\b';
        if (term === 'calibration') return 'calibration|reliability';
        return escapePattern(term);
    }).join('|'), 'giu');

    // Index subsections separately so a result can open the exact technical detail.
    const readEntry = (target) => {
        const copy = target.cloneNode(true);
        copy.querySelectorAll('[data-evaluation-subsection], [data-evaluation-comparison], script, style').forEach(child => child.remove());
        const text = copy.textContent.replace(/\s+/g, ' ').trim();
        const heading = target.querySelector('h2, h3, h4, summary');
        const title = heading?.textContent.trim() || 'Evaluation details';
        const section = target.closest('[data-evaluation-section]');
        const parent = target.parentElement.closest('[data-evaluation-subsection]');
        const context = [...new Set([
            section !== target ? section?.querySelector('h2')?.textContent.trim() : '',
            parent?.querySelector('h2, h3, h4, summary')?.textContent.trim(),
        ].filter(Boolean))].join(' · ');
        return { target, title, text, context };
    };
    const targets = [...page.querySelectorAll('[data-evaluation-section], [data-evaluation-subsection]')];
    targets.forEach((target, index) => {
        if (!target.id) target.id = `evaluation-content-${index}`;
    });

    const removeHighlights = () => {
        page.querySelectorAll('mark[data-evaluation-match]').forEach(mark => {
            const parent = mark.parentNode;
            mark.replaceWith(document.createTextNode(mark.textContent));
            parent.normalize();
        });
    };

    const highlight = (target) => {
        const walker = document.createTreeWalker(target, NodeFilter.SHOW_TEXT, {
            // Chart labels remain untouched; highlight their surrounding text/table equivalents.
            acceptNode: node => node.parentElement.closest('script, style, mark, svg, canvas')
                ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_ACCEPT,
        });
        const nodes = [];
        while (walker.nextNode()) nodes.push(walker.currentNode);
        nodes.forEach(node => {
            const pattern = new RegExp(matchPattern.source, matchPattern.flags);
            const hits = [...node.textContent.matchAll(pattern)];
            if (!hits.length) return;
            const fragment = document.createDocumentFragment();
            let offset = 0;
            hits.forEach(hit => {
                fragment.append(document.createTextNode(node.textContent.slice(offset, hit.index)));
                const mark = element('mark', '', hit[0]);
                mark.dataset.evaluationMatch = '';
                fragment.append(mark);
                offset = hit.index + hit[0].length;
            });
            fragment.append(document.createTextNode(node.textContent.slice(offset)));
            node.replaceWith(fragment);
        });
    };

    const reveal = ({ target }) => {
        removeHighlights();
        for (let ancestor = target; ancestor && ancestor !== page; ancestor = ancestor.parentElement) {
            if (ancestor instanceof HTMLDetailsElement) ancestor.open = true;
        }
        target.querySelectorAll('details').forEach(detail => {
            if (terms.some(term => normalise(detail.textContent).includes(term))) detail.open = true;
        });
        highlight(target);
        const focus = target.matches('details') ? target.querySelector('summary')
            : target.querySelector('h2, h3, h4') || target;
        focus.setAttribute('tabindex', '-1');
        focus.focus({ preventScroll: true });
        if (sectionNavigation) sectionNavigation.openTarget(target, { instant: true, focus: false });
        else target.scrollIntoView({ behavior: 'instant', block: 'start' });
    };

    const update = () => {
        removeHighlights();
        terms = [...new Set(normalise(input.value).split(' ').filter(Boolean))];
        results.replaceChildren();
        clear.disabled = !input.value;
        if (!terms.length) {
            results.hidden = true;
            status.textContent = input.value ? 'Enter a section, model or metric name to search.' : '';
            detailsBeforeSearch.forEach((open, detail) => { detail.open = open; });
            detailsBeforeSearch.clear();
            searching = false;
            return;
        }
        if (!searching) {
            page.querySelectorAll('details').forEach(detail => detailsBeforeSearch.set(detail, detail.open));
            searching = true;
        }
        matchPattern = buildPattern();
        // Read the current text so the existing research inspector remains searchable.
        const found = targets.map(readEntry).filter(entry => matches(`${entry.title} ${entry.text} ${entry.context}`));
        results.hidden = !found.length;
        status.textContent = found.length
            ? `${found.length} matching ${found.length === 1 ? 'section' : 'sections'}. Evaluation content remains available below.`
            : 'No results found. Try a model, metric or section name, such as recall or threshold.';
        found.forEach(entry => {
            const item = element('li');
            const button = element('button', 'secondary evaluation-search-result');
            button.type = 'button';
            button.setAttribute('aria-controls', entry.target.id);
            const firstHit = entry.text.search(matchPattern);
            const start = Math.max(0, firstHit - 45);
            const excerpt = `${start ? '…' : ''}${entry.text.slice(start, start + 180)}${entry.text.length > start + 180 ? '…' : ''}`;
            if (entry.context) button.append(element('span', 'evaluation-search-context', entry.context));
            button.append(element('strong', '', entry.title), element('span', 'evaluation-search-preview', excerpt));
            button.addEventListener('click', () => reveal(entry));
            item.append(button);
            results.append(item);
        });
    };

    const reset = () => {
        input.value = '';
        update();
        input.focus({ preventScroll: true });
    };
    input.addEventListener('input', update);
    input.addEventListener('search', update);
    clear.addEventListener('click', reset);
    search.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            event.preventDefault();
            reset();
            return;
        }
        const buttons = [...results.querySelectorAll('button')];
        if (!buttons.length) return;
        const index = buttons.indexOf(document.activeElement);
        if (event.key === 'ArrowDown' && (event.target === input || index >= 0)) {
            event.preventDefault();
            buttons[Math.min(index + 1, buttons.length - 1)].focus();
        } else if (event.key === 'ArrowUp' && index >= 0) {
            event.preventDefault();
            (index ? buttons[index - 1] : input).focus();
        } else if (event.key === 'Enter' && event.target === input) {
            event.preventDefault();
            buttons[0].click();
        }
    });
    search.hidden = false;

}
