const guides = {
    home: [
        {
            target: 'home-navigation',
            title: 'Find your way around',
            description: 'Use the Dashboard, My Health, Assessments, Guidance and Reports menus to reach the different areas of CarePulse.',
        },
        {
            target: 'home-shortcuts',
            title: 'Choose a next step',
            description: (target) => target?.dataset.guideState === 'empty'
                ? 'With no saved health record, Home offers Start your first assessment. Open detailed dashboard to see your overview and available actions.'
                : 'Use Add a health update to record a measurement, or Open detailed dashboard to review your overview and available actions.',
        },
    ],
    dashboard: [
        {
            target: 'dashboard-assessment',
            title: 'Your health overview',
            description: (target) => target?.dataset.guideState === 'empty'
                ? 'No saved assessment is available yet. Start one when you are ready; this guide will not create or submit it.'
                : 'Review your latest saved assessment here, or start another when you are ready. Its classification supports awareness, not diagnosis.',
        },
        {
            target: 'dashboard-quick-actions',
            title: 'Choose a next action',
            description: 'Use Quick actions to revisit assessment history, review or create a report, or open My Health. These options are available without a saved assessment.',
        },
    ],
    'my-health': [
        {
            target: 'health-update',
            title: 'Record a health update',
            description: 'Use + Add Health Update to enter measurements you already have. Check each value and unit before saving.',
        },
        {
            target: 'health-records',
            title: 'Review your records',
            description: (target) => target?.dataset.guideState === 'empty'
                ? 'No measurements have been saved yet. Your calendar will show check-in days when you record them.'
                : 'Use Health Calendar to choose an earlier date and review the measurements recorded for it.',
        },
    ],
    assessment: [
        {
            target: 'assessment-questionnaire',
            title: 'Start with the questionnaire',
            description: 'Follow the on-screen prompts and answer using information you know. You can pause rather than guess; this guide will not enter or submit answers.',
        },
        {
            target: null,
            title: 'Review before generating',
            description: 'After completing the sections, choose Review Answers. Check the entries on the review page and edit a section if needed before you generate an assessment.',
        },
    ],
    results: [
        {
            target: 'assessment-result-summary',
            title: 'Understand your result',
            description: 'This page shows the model’s saved classification and output. It supports health awareness; it is not a medical diagnosis or a forecast of future disease.',
        },
        {
            target: 'assessment-explanation',
            title: 'Explore the explanation',
            description: 'Review the supporting information and limitations before moving on. Model explanations describe its output; they are not medical causes or individual treatment advice.',
        },
        {
            target: 'assessment-recommendations',
            title: 'Explore personalised recommendations',
            description: 'Use View Personalised Recommendations to open suggestions based on this saved assessment and your preferences.',
        },
    ],
    recommendations: [{
        target: 'recommendation-cards',
        title: 'Explore your recommendations',
        description: (target) => {
            if (target?.dataset.guideState === 'no-result') {
                return 'Recommendations use a saved assessment and your preferences. No result is saved yet; you can start an assessment when you are ready, without completing it for this guide.';
            }
            if (target?.dataset.guideState === 'no-matches') {
                return 'There are no matching recommendations for this saved result and preference snapshot yet.';
            }
            return 'Read the suggested actions on each card. Open “Why this was suggested” to see the reason provided for that recommendation.';
        },
    }],
    education: [
        {
            target: 'education-library',
            title: 'Browse the article library',
            description: (target) => target?.dataset.guideState === 'empty'
                ? 'There are no published articles to browse yet. Published health education articles will appear here when available.'
                : 'All Published Articles lists the full library. Article cards use Nutrition, Activity and General Education labels; there is no separate category filter on this page.',
        },
        {
            target: 'education-article',
            title: 'Open an article',
            description: (target) => target?.dataset.guideState === 'empty'
                ? 'No article is available to open yet. When articles are published, open a title or Read Article to view it.'
                : 'Open an article title or Read Article to view its content. Recommended Education above is separate from the full article library.',
        },
    ],
    reminders: [{
        target: 'reminder-settings',
        title: 'Manage your reminders',
        description: 'Adjust Health-update reminders, the reminder interval, and daily activity reminder options here. Choose Save preferences to keep changes; the guide will not change them.',
    }],
    'daily-checklist': [{
        target: 'daily-checklist-toggle',
        title: 'Open your daily checklist',
        description: 'Use the bottom-right button on signed-in member pages. CarePulse computes today’s glucose, blood pressure, weight and heart-rate ticks from saved records—no manual ticking; the panel also tracks a weekly assessment and article visit.',
        missingDescription: 'The checklist is available on signed-in member pages and does not require saved records. If its bottom-right button is absent, this page may not include the member checklist; this guide will not change checklist data.',
    }],
};

const isVisible = (element) => {
    if (!(element instanceof HTMLElement) || element.closest('[hidden]')) return false;
    const style = window.getComputedStyle(element);
    return style.display !== 'none'
        && style.visibility !== 'hidden'
        && element.getClientRects().length > 0;
};

const formValueSnapshot = (form) => JSON.stringify([...form.elements].map((control) => {
    if (!control.name || control.disabled) return null;
    if (control instanceof HTMLInputElement && ['checkbox', 'radio'].includes(control.type)) {
        return [control.name, control.type, control.value, control.checked];
    }
    if (control instanceof HTMLInputElement && control.type === 'file') {
        return [control.name, [...control.files].map((file) => [file.name, file.size, file.lastModified])];
    }
    if (control instanceof HTMLSelectElement && control.multiple) {
        return [control.name, [...control.selectedOptions].map((option) => option.value)];
    }
    if (control instanceof HTMLInputElement || control instanceof HTMLSelectElement || control instanceof HTMLTextAreaElement) {
        return [control.name, control.value];
    }
    return null;
}).filter(Boolean));

document.querySelectorAll('[data-user-guide]').forEach((root) => {
    if (!(root instanceof HTMLElement)) return;

    const page = root.dataset.guidePage;
    const user = root.dataset.guideUser || 'account';
    const trigger = root.querySelector('[data-user-guide-trigger]');
    const panel = root.querySelector('[data-user-guide-panel]');
    const intro = root.querySelector('[data-user-guide-intro]');
    const homeView = root.querySelector('[data-guide-home-view]');
    const listView = root.querySelector('[data-guide-list-view]');
    const noPageMessage = root.querySelector('[data-guide-no-page]');
    const status = root.querySelector('[data-guide-status]');
    const prerequisite = root.querySelector('[data-guide-prerequisite]');
    const overlay = root.querySelector('[data-user-guide-overlay]');

    if (!(trigger instanceof HTMLButtonElement)
        || !(panel instanceof HTMLElement)
        || !(homeView instanceof HTMLElement)
        || !(listView instanceof HTMLElement)
        || !(overlay instanceof HTMLElement)) return;

    const storagePrefix = `carepulse:user-guide:${encodeURIComponent(user)}`;
    const focusableIn = (container) => [...container.querySelectorAll(
        'a[href], button:not(:disabled), [tabindex]:not([tabindex="-1"])',
    )].filter(isVisible);
    let activeTarget = null;
    let activeSteps = [];
    let activeStep = 0;
    let savedInert = [];
    let active = false;
    let restoreFocusTarget = trigger;

    const showStatus = (message) => {
        if (!(status instanceof HTMLElement)) return;
        status.textContent = message;
        status.hidden = !message;
    };

    const openPanel = (focus = true) => {
        panel.hidden = false;
        trigger.setAttribute('aria-expanded', 'true');
        if (intro instanceof HTMLElement) intro.hidden = true;
        if (noPageMessage instanceof HTMLElement) noPageMessage.hidden = Boolean(guides[page]);
        showStatus('');
        if (focus) panel.querySelector('[data-guide-start]')?.focus();
    };

    const closePanel = (restoreFocus = false) => {
        panel.hidden = true;
        trigger.setAttribute('aria-expanded', 'false');
        if (restoreFocus) trigger.focus();
    };

    const setPanelView = (view) => {
        const browsing = view === 'list';
        homeView.hidden = browsing;
        listView.hidden = !browsing;
        if (prerequisite instanceof HTMLElement) prerequisite.hidden = true;
        showStatus('');
    };

    const matchingTargets = (name) => [...document.querySelectorAll('[data-guide-target]')]
        .filter((element) => element.dataset.guideTarget === name && isVisible(element));

    const currentDescription = (step, target) => {
        if (!target && step.missingDescription) return step.missingDescription;
        return typeof step.description === 'function' ? step.description(target) : step.description;
    };

    const findTarget = (step) => matchingTargets(step.target)[0] || null;

    const setRect = (element, left, top, width, height) => {
        element.style.left = `${left}px`;
        element.style.top = `${top}px`;
        element.style.width = `${Math.max(0, width)}px`;
        element.style.height = `${Math.max(0, height)}px`;
    };

    const positionTour = () => {
        if (!active) return;
        const viewportWidth = document.documentElement.clientWidth;
        const viewportHeight = window.innerHeight;
        const card = overlay.querySelector('[data-guide-card]');
        if (!(card instanceof HTMLElement)) return;
        const margin = 12;

        if (activeTarget instanceof HTMLElement && !isVisible(activeTarget)) {
            console.warn(`[CarePulse user guide] Target "${activeSteps[activeStep]?.target}" became unavailable; using an informational step.`);
            activeTarget = null;
        }

        if (!(activeTarget instanceof HTMLElement)) {
            setRect(overlay.querySelector('[data-guide-shade="top"]'), 0, 0, viewportWidth, viewportHeight);
            setRect(overlay.querySelector('[data-guide-shade="left"]'), 0, 0, 0, 0);
            setRect(overlay.querySelector('[data-guide-shade="right"]'), 0, 0, 0, 0);
            setRect(overlay.querySelector('[data-guide-shade="bottom"]'), 0, 0, 0, 0);
            setRect(overlay.querySelector('[data-guide-target-blocker]'), 0, 0, 0, 0);
            setRect(overlay.querySelector('[data-guide-spotlight]'), 0, 0, 0, 0);
            overlay.dataset.guideTargetless = 'true';
            const cardRect = card.getBoundingClientRect();
            card.style.left = `${Math.max(margin, (viewportWidth - cardRect.width) / 2)}px`;
            card.style.top = `${Math.max(margin, (viewportHeight - cardRect.height) / 2)}px`;
            return;
        }

        delete overlay.dataset.guideTargetless;
        const padding = 6;
        const targetRect = activeTarget.getBoundingClientRect();
        const left = Math.max(0, targetRect.left - padding);
        const top = Math.max(0, targetRect.top - padding);
        const right = Math.min(viewportWidth, targetRect.right + padding);
        const bottom = Math.min(viewportHeight, targetRect.bottom + padding);
        const width = Math.max(0, right - left);
        const height = Math.max(0, bottom - top);

        setRect(overlay.querySelector('[data-guide-shade="top"]'), 0, 0, viewportWidth, top);
        setRect(overlay.querySelector('[data-guide-shade="left"]'), 0, top, left, height);
        setRect(overlay.querySelector('[data-guide-shade="right"]'), right, top, viewportWidth - right, height);
        setRect(overlay.querySelector('[data-guide-shade="bottom"]'), 0, bottom, viewportWidth, viewportHeight - bottom);
        setRect(overlay.querySelector('[data-guide-target-blocker]'), left, top, width, height);
        setRect(overlay.querySelector('[data-guide-spotlight]'), left, top, width, height);

        const cardRect = card.getBoundingClientRect();
        const gap = 14;
        const candidates = [
            { left: left, top: bottom + gap },
            { left: left, top: top - cardRect.height - gap },
            { left: right + gap, top: top },
            { left: left - cardRect.width - gap, top: top },
        ];
        const fits = candidates.find((candidate) => (
            candidate.left >= margin
            && candidate.top >= margin
            && candidate.left + cardRect.width <= viewportWidth - margin
            && candidate.top + cardRect.height <= viewportHeight - margin
        ));
        const placement = fits || {
            left: Math.min(Math.max(margin, left), viewportWidth - cardRect.width - margin),
            top: Math.min(Math.max(margin, bottom + gap), viewportHeight - cardRect.height - margin),
        };
        card.style.left = `${Math.max(margin, placement.left)}px`;
        card.style.top = `${Math.max(margin, placement.top)}px`;
    };

    const setBackgroundInert = (inert) => {
        if (inert) {
            const outside = [...document.body.children].filter((element) => element !== root);
            const navigationSiblings = [...root.children].filter((element) => element !== overlay);
            savedInert = [...outside, ...navigationSiblings].map((element) => [element, element.inert]);
            savedInert.forEach(([element]) => { element.inert = true; });
            return;
        }

        savedInert.forEach(([element, wasInert]) => { element.inert = wasInert; });
        savedInert = [];
    };

    const renderStep = (index) => {
        activeStep = index;
        const step = activeSteps[index];
        const target = step.target ? findTarget(step) : null;
        if (step.target && !target) {
            console.warn(`[CarePulse user guide] Target "${step.target}" is unavailable; showing an informational step.`);
        }

        activeTarget = target;
        const heading = overlay.querySelector('[data-guide-step-title]');
        const description = overlay.querySelector('[data-guide-step-description]');
        const progress = overlay.querySelector('[data-guide-progress]');
        const controls = overlay.querySelector('[data-guide-controls]');
        if (!(heading instanceof HTMLElement)
            || !(description instanceof HTMLElement)
            || !(progress instanceof HTMLElement)
            || !(controls instanceof HTMLElement)) {
            closeTour();
            return;
        }

        heading.textContent = step.title;
        description.textContent = currentDescription(step, target);
        progress.textContent = `${index + 1} of ${activeSteps.length}`;
        controls.replaceChildren();

        if (activeSteps.length > 1 && index > 0) {
            const back = document.createElement('button');
            back.type = 'button';
            back.className = 'cp-user-guide-button cp-user-guide-button-secondary secondary';
            back.textContent = 'Back';
            back.addEventListener('click', () => renderStep(activeStep - 1));
            controls.append(back);
        }

        const advance = document.createElement('button');
        advance.type = 'button';
        advance.className = 'cp-user-guide-button';
        advance.textContent = index === activeSteps.length - 1 ? 'Finish' : 'Next';
        advance.addEventListener('click', () => {
            if (activeStep === activeSteps.length - 1) closeTour();
            else renderStep(activeStep + 1);
        });
        controls.append(advance);

        const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (target) {
            const rect = target.getBoundingClientRect();
            const header = root.querySelector('.cp-header');
            const headerBottom = header instanceof HTMLElement ? header.getBoundingClientRect().bottom : 0;
            if (rect.top < headerBottom + 8 || rect.bottom > window.innerHeight - 8) {
                target.scrollIntoView({ block: 'start', behavior: reducedMotion ? 'auto' : 'smooth' });
            }
        }

        window.requestAnimationFrame(() => {
            if (!active) return;
            positionTour();
            heading.focus({ preventScroll: true });
        });
        if (!reducedMotion) window.setTimeout(positionTour, 260);
    };

    const closeTour = () => {
        if (!active) return;
        active = false;
        activeTarget = null;
        document.documentElement.classList.remove('cp-user-guide-active');
        overlay.hidden = true;
        setBackgroundInert(false);
        window.removeEventListener('resize', positionTour);
        window.removeEventListener('scroll', positionTour);
        window.visualViewport?.removeEventListener('resize', positionTour);
        restoreFocusTarget?.focus({ preventScroll: true });
    };

    const startGuide = (guidePage) => {
        let steps = guides[guidePage];
        if (!steps) {
            openPanel(false);
            setPanelView('home');
            if (noPageMessage instanceof HTMLElement) noPageMessage.hidden = false;
            return;
        }
        if (guidePage === 'assessment' && matchingTargets('assessment-questionnaire')
            .some((target) => target.closest('[data-guide-state="review"]'))) {
            steps = [{
                target: 'assessment-questionnaire',
                title: 'Review your answers',
                description: 'Check the answers shown on this page. Use Edit this section to make changes before you choose whether to generate an assessment.',
            }];
        }

        closePanel(false);
        activeSteps = steps;
        activeStep = 0;
        restoreFocusTarget = trigger;
        active = true;
        document.documentElement.classList.add('cp-user-guide-active');
        overlay.hidden = false;
        setBackgroundInert(true);
        window.addEventListener('resize', positionTour);
        window.addEventListener('scroll', positionTour, { passive: true });
        window.visualViewport?.addEventListener('resize', positionTour);
        renderStep(0);
    };

    const protectedForms = new Map(
        [...document.querySelectorAll('[data-guide-protect-unsaved]')]
            .filter((form) => form instanceof HTMLFormElement)
            .map((form) => [form, formValueSnapshot(form)]),
    );

    const hasUnsavedChanges = () => [...protectedForms.entries()]
        .some(([form, original]) => form.isConnected && formValueSnapshot(form) !== original);

    const dismissIntro = () => {
        if (!(intro instanceof HTMLElement)) return;
        intro.hidden = true;
        try {
            window.localStorage.setItem(`${storagePrefix}:intro-dismissed`, 'true');
        } catch {
            showStatus('This browser could not remember your dismissal on this device.');
            openPanel(false);
        }
    };

    if (intro instanceof HTMLElement) {
        try {
            const seen = window.localStorage.getItem(`${storagePrefix}:intro-seen`) === 'true';
            const dismissed = window.localStorage.getItem(`${storagePrefix}:intro-dismissed`) === 'true';
            if (!seen && !dismissed) {
                intro.hidden = false;
                window.localStorage.setItem(`${storagePrefix}:intro-seen`, 'true');
            }
        } catch {
            intro.hidden = false;
        }
    }

    trigger.addEventListener('click', () => {
        if (panel.hidden) {
            setPanelView('home');
            openPanel();
        } else {
            closePanel(true);
        }
    });

    root.querySelector('[data-guide-close-panel]')?.addEventListener('click', () => closePanel(true));
    root.querySelector('[data-guide-dismiss-intro]')?.addEventListener('click', dismissIntro);
    root.querySelector('[data-guide-browse]')?.addEventListener('click', () => {
        setPanelView('list');
        panel.querySelector('[data-guide-topic]')?.focus();
    });
    root.querySelector('[data-guide-back-to-home]')?.addEventListener('click', () => {
        setPanelView('home');
        panel.querySelector('[data-guide-start]')?.focus();
    });
    root.querySelector('[data-guide-start]')?.addEventListener('click', () => {
        startGuide(page);
    });

    root.querySelectorAll('[data-guide-topic]').forEach((button) => {
        button.addEventListener('click', () => {
            const topic = button.dataset.guideTopic;
            if (!topic) return;
            if (button.dataset.guideTopicNeedsResult === 'true') {
                if (prerequisite instanceof HTMLElement) prerequisite.hidden = false;
                prerequisite?.querySelector('[data-guide-prerequisite-title]')?.focus();
                return;
            }
            if (topic === page || topic === 'daily-checklist') {
                startGuide(topic);
                return;
            }

            const destination = button.dataset.guideTopicUrl;
            if (!destination) {
                showStatus('This guide cannot open its page right now.');
                return;
            }
            if (hasUnsavedChanges() && !window.confirm('You have unsaved changes on this page. Leave without saving and open the selected guide?')) {
                return;
            }

            try {
                window.sessionStorage.setItem(`${storagePrefix}:pending`, JSON.stringify({ page: topic }));
            } catch {
                showStatus('Your browser could not save the walkthrough request, so no page was opened.');
                return;
            }
            window.location.assign(destination);
        });
    });

    document.addEventListener('click', (event) => {
        if (panel.hidden || !(event.target instanceof Node)) return;
        if (!panel.contains(event.target) && !trigger.contains(event.target)) closePanel();
    });

    document.addEventListener('keydown', (event) => {
        if (active) {
            if (event.key === 'Escape') {
                event.preventDefault();
                closeTour();
                return;
            }
            if (event.key === 'Tab') {
                const card = overlay.querySelector('[data-guide-card]');
                const focusable = card instanceof HTMLElement ? focusableIn(card) : [];
                if (!focusable.length) {
                    event.preventDefault();
                    return;
                }
                const first = focusable[0];
                const last = focusable.at(-1);
                if (!focusable.includes(document.activeElement)) {
                    event.preventDefault();
                    (event.shiftKey ? last : first).focus();
                    return;
                }
                if (event.shiftKey && (document.activeElement === first || document.activeElement === card)) {
                    event.preventDefault();
                    last.focus();
                } else if (!event.shiftKey && (document.activeElement === last || document.activeElement === card)) {
                    event.preventDefault();
                    first.focus();
                }
            }
            return;
        }

        if (event.key === 'Escape' && !panel.hidden) {
            event.preventDefault();
            closePanel(true);
        } else if (event.key === 'Tab' && !panel.hidden) {
            const focusable = focusableIn(panel);
            const first = focusable[0];
            const last = focusable.at(-1);
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last?.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first?.focus();
            }
        }
    });

    try {
        const pendingKey = `${storagePrefix}:pending`;
        const pending = window.sessionStorage.getItem(pendingKey);
        if (pending) {
            window.sessionStorage.removeItem(pendingKey);
            const request = JSON.parse(pending);
            if (request?.page === page && guides[request.page]) {
                startGuide(request.page);
            }
        }
    } catch {
        try {
            window.sessionStorage.removeItem(`${storagePrefix}:pending`);
        } catch {
            // Storage may be disabled; no walkthrough request can be recovered.
        }
        showStatus('The selected walkthrough could not be restored after navigation.');
    }
});
