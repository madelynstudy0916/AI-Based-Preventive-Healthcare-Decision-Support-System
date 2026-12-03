export function initialiseArticleReader(reader) {
    const navigation = reader.querySelector('[data-reader-tabs]');
    const tabs = [...reader.querySelectorAll('[data-reader-tab]')];
    const panels = tabs.map(tab => reader.querySelector(tab.getAttribute('href')));
    const paper = reader.querySelector('.cp-article-paper');
    if (!navigation || !tabs.length || panels.some(panel => !panel) || !paper) return;

    const header = document.querySelector('.cp-header');
    const measure = () => {
        const position = header ? getComputedStyle(header).position : '';
        const headerHeight = ['fixed', 'sticky'].includes(position) ? Math.max(0, header.getBoundingClientRect().bottom) : 0;
        reader.style.setProperty('--article-header-offset', `${headerHeight}px`);
        reader.style.setProperty('--article-tabs-height', `${navigation.getBoundingClientRect().height}px`);
        return headerHeight;
    };
    const revealTab = tab => {
        const bounds = navigation.getBoundingClientRect();
        const target = tab.getBoundingClientRect();
        if (target.left < bounds.left) navigation.scrollLeft -= bounds.left - target.left;
        else if (target.right > bounds.right) navigation.scrollLeft += target.right - bounds.right;
    };
    let selected = 0;
    const select = (index, interacted = false) => {
        const changed = selected !== index;
        const headerHeight = measure();
        const offset = headerHeight + navigation.getBoundingClientRect().height + 12;
        const wasOutOfView = paper.getBoundingClientRect().top < offset || paper.getBoundingClientRect().top >= window.innerHeight;
        selected = index;
        tabs.forEach((tab, i) => {
            tab.setAttribute('aria-selected', String(i === index));
            tab.tabIndex = i === index ? 0 : -1;
            panels[i].hidden = i !== index;
        });
        if (interacted) {
            tabs[index].focus({ preventScroll: true });
            revealTab(tabs[index]);
            if (changed && wasOutOfView) {
                window.scrollTo({ top: window.scrollY + paper.getBoundingClientRect().top - offset, behavior: 'instant' });
            }
        }
    };

    navigation.setAttribute('role', 'tablist');
    navigation.setAttribute('aria-orientation', 'horizontal');
    tabs.forEach((tab, index) => {
        tab.setAttribute('role', 'tab');
        tab.setAttribute('aria-controls', panels[index].id);
        panels[index].setAttribute('role', 'tabpanel');
        panels[index].setAttribute('aria-labelledby', tab.id);
        panels[index].tabIndex = 0;
        tab.addEventListener('click', event => {
            event.preventDefault();
            select(index, true);
        });
        tab.addEventListener('keydown', event => {
            let next;
            if (event.key === 'ArrowRight') next = (index + 1) % tabs.length;
            if (event.key === 'ArrowLeft') next = (index - 1 + tabs.length) % tabs.length;
            if (event.key === 'Home') next = 0;
            if (event.key === 'End') next = tabs.length - 1;
            if (event.key === ' ') next = index;
            if (next === undefined) return;
            event.preventDefault();
            select(next, true);
        });
    });
    navigation.hidden = false;
    reader.classList.add('cp-article-reader-enhanced');
    select(0);
    const resize = () => { measure(); revealTab(tabs[selected]); };
    window.addEventListener('resize', resize);
    if ('ResizeObserver' in window) {
        const observer = new ResizeObserver(resize);
        if (header) observer.observe(header);
        observer.observe(navigation);
    }
}

document.querySelectorAll('[data-article-reader]').forEach(initialiseArticleReader);
import { initialiseArticleActivity } from './article-reading-activity';

document.querySelectorAll('[data-reading-activity-url]').forEach(initialiseArticleActivity);
