// Move the real cards (never copies) so DOM, keyboard and visual order agree.
export function initializeLifestyleCards(grid) {
    if (grid.hasAttribute('data-review-cards-ready')) return;
    grid.setAttribute('data-review-cards-ready', '');
    const cards = [...grid.querySelectorAll('.lifestyle-review-card')];
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const twoColumns = window.matchMedia('(min-width: 1200px)');
    let selected = null;
    let animations = [];
    let restoreLayout = null;
    let revision = 0;

    function stopMotion() {
        animations.forEach(animation => animation.cancel());
        animations = [];
        restoreLayout?.();
        restoreLayout = null;
    }

    function ensureExplanationVisible() {
        const control = selected?.querySelector('summary');
        if (!control) return;
        const evidence = selected.querySelector('.lifestyle-evidence > div > p');
        const evidenceBox = evidence.getBoundingClientRect();
        // Leave the viewport alone when the explanation already starts in view.
        if (evidenceBox.bottom < 88 || evidenceBox.top > window.innerHeight - 24) {
            evidence.scrollIntoView({ block: 'nearest', behavior: reducedMotion.matches ? 'instant' : 'smooth' });
        }
    }

    function arrange(next, animate = true) {
        const currentRevision = ++revision;
        const focused = grid.contains(document.activeElement) ? document.activeElement : null;
        // Capture current animated positions before cancelling an interrupted transition.
        const before = cards.map(card => card.getBoundingClientRect());
        const beforeHeight = grid.getBoundingClientRect().height;
        stopMotion();
        selected = next;
        const order = [...cards];
        if (selected && twoColumns.matches) {
            const index = cards.indexOf(selected);
            const rowMate = cards[index % 2 === 0 ? index + 1 : index - 1];
            order.splice(index, 1);
            order.splice(order.indexOf(rowMate) + 1, 0, selected);
        }
        order.forEach(card => grid.append(card));
        cards.forEach(card => {
            const open = card === selected;
            card.classList.toggle('is-expanded', open);
            card.querySelector('details').open = open;
            card.querySelector('summary').setAttribute('aria-expanded', String(open));
            card.querySelector('[data-review-toggle-label]').textContent = open ? 'Hide explanation' : 'Why this is shown';
        });
        focused?.focus({ preventScroll: true });

        if (!animate || reducedMotion.matches || typeof grid.animate !== 'function') return;
        const bounds = grid.getBoundingClientRect();
        const after = cards.map(card => card.getBoundingClientRect());
        const previousStyles = cards.map(card => card.getAttribute('style'));
        const gridStyle = grid.getAttribute('style');
        restoreLayout = () => {
            cards.forEach((card, index) => {
                if (previousStyles[index] === null) card.removeAttribute('style');
                else card.setAttribute('style', previousStyles[index]);
            });
            if (gridStyle === null) grid.removeAttribute('style');
            else grid.setAttribute('style', gridStyle);
            delete grid.dataset.reviewAnimating;
        };
        grid.dataset.reviewAnimating = 'true';
        grid.style.height = `${bounds.height}px`;
        const timing = { duration: 300, easing: 'cubic-bezier(.2, .7, .2, 1)', fill: 'both' };
        animations = cards.map((card, index) => {
            card.style.position = 'absolute';
            card.style.left = '0';
            card.style.top = '0';
            card.style.margin = '0';
            card.style.overflow = 'clip';
            card.style.boxSizing = 'border-box';
            card.style.zIndex = card === selected ? '2' : '1';
            // Translate positions and animate actual dimensions; never scale text.
            return card.animate([before[index], after[index]].map(rect => ({
                transform: `translate(${rect.left - bounds.left}px, ${rect.top - bounds.top}px)`,
                width: `${rect.width}px`, height: `${rect.height}px`,
            })), timing);
        });
        animations.push(grid.animate([{ height: `${beforeHeight}px` }, { height: `${bounds.height}px` }], timing));
        if (selected) {
            animations.push(selected.querySelector('.lifestyle-evidence > div').animate([
                { opacity: 0, transform: 'translateY(-6px)' },
                { opacity: 1, transform: 'translateY(0)' },
            ], timing));
        }
        Promise.all(animations.map(animation => animation.finished)).then(() => {
            if (currentRevision !== revision) return;
            stopMotion();
            ensureExplanationVisible();
        }).catch(() => { /* A newer interaction or viewport change owns the layout. */ });
    }

    cards.forEach(card => {
        const control = card.querySelector('summary');
        control.setAttribute('aria-expanded', 'false');
        control.addEventListener('click', event => {
            event.preventDefault();
            arrange(selected === card ? null : card);
            if (reducedMotion.matches) ensureExplanationVisible();
        });
    });
    // Finish before recomputing natural layout when wrapping or zoom changes.
    window.addEventListener('resize', () => arrange(selected, false));
    reducedMotion.addEventListener('change', () => arrange(selected, false));
}

document.querySelectorAll('[data-lifestyle-review-cards]').forEach(initializeLifestyleCards);
