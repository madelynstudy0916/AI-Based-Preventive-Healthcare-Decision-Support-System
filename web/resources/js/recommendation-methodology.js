const initializeRecommendationRuleLibrary = () => {
    const search = document.querySelector('[data-rule-search]');
    const category = document.querySelector('[data-rule-category]');
    const statusButtons = [...document.querySelectorAll('[data-rule-status-button]')];
    const cards = [...document.querySelectorAll('[data-rule-card]')];
    const empty = document.querySelector('[data-rule-empty]');
    if (!(search instanceof HTMLInputElement)
        || !(category instanceof HTMLSelectElement)
        || !statusButtons.length
        || !cards.length) return;

    const filter = () => {
        const term = search.value.trim().toLocaleLowerCase();
        const selectedCategory = category.value;
        const selectedStatus = document.querySelector('[data-rule-status-button].is-active')?.dataset.ruleStatusButton ?? '';
        let visible = 0;
        cards.forEach((card) => {
            const matches = card.dataset.ruleText?.includes(term)
                && (!selectedCategory || card.dataset.ruleCategoryValue === selectedCategory)
                && (!selectedStatus || card.dataset.ruleStatusValue === selectedStatus);
            card.hidden = !matches;
            if (matches) visible += 1;
        });
        if (empty instanceof HTMLElement) empty.hidden = visible !== 0;
    };

    search.addEventListener('input', filter);
    category.addEventListener('change', filter);
    statusButtons.forEach((button) => button.addEventListener('click', () => {
        statusButtons.forEach((candidate) => {
            const active = candidate === button;
            candidate.classList.toggle('is-active', active);
            candidate.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        filter();
    }));
    filter();
};

initializeRecommendationRuleLibrary();

const initializeMethodologyInputs = () => {
    const range = document.querySelector('[data-activity-range]');
    const number = document.querySelector('[data-activity-number]');
    const shortcuts = [...document.querySelectorAll('[data-activity-shortcut]')];
    if (!(range instanceof HTMLInputElement) || !(number instanceof HTMLInputElement)) return;

    range.addEventListener('input', () => { number.value = range.value; });
    number.addEventListener('input', () => {
        const value = Number(number.value);
        if (Number.isFinite(value)) range.value = String(Math.max(Number(range.min), Math.min(Number(range.max), value)));
    });
    shortcuts.forEach((button) => button.addEventListener('click', () => {
        const value = button.dataset.activityShortcut;
        if (value === undefined) return;
        range.value = value;
        number.value = value;
    }));
};

const initializeMethodologyNavigation = () => {
    const links = [...document.querySelectorAll('.methodology-sidebar nav a[href^="#"]')];
    const sections = links.map((link) => document.querySelector(link.getAttribute('href'))).filter((section) => section instanceof HTMLElement);
    if (!links.length || !sections.length || !('IntersectionObserver' in window)) return;
    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (!entry.isIntersecting) return;
            links.forEach((link) => {
                const active = link.hash === `#${entry.target.id}`;
                link.classList.toggle('is-current', active);
                if (active) link.setAttribute('aria-current', 'location');
                else link.removeAttribute('aria-current');
            });
        });
    }, { rootMargin: '-20% 0px -65% 0px' });
    sections.forEach((section) => observer.observe(section));
};

initializeMethodologyInputs();
initializeMethodologyNavigation();
