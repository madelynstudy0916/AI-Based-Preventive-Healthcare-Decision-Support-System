const dashboard = document.querySelector('[data-admin-dashboard]');

if (dashboard) {
    const form = dashboard.querySelector('[data-period-form]');
    const status = dashboard.querySelector('[data-period-status]');
    const chart = dashboard.querySelector('[data-registration-chart]');
    const number = new Intl.NumberFormat('en-MY');
    const motion = window.matchMedia('(prefers-reduced-motion: reduce)');
    let pending;

    // Native disclosures retain keyboard support and work without JavaScript.
    dashboard.querySelectorAll('[data-content-category]').forEach((category) => {
        const summary = category.querySelector('summary');
        let animation;
        let expanding = category.open;
        const finish = () => {
            animation?.cancel();
            animation = null;
            category.open = expanding;
            category.removeAttribute('data-expanding');
        };
        summary.addEventListener('click', (event) => {
            if (motion.matches || !category.animate) return;
            event.preventDefault();
            const start = category.getBoundingClientRect().height;
            expanding = animation ? !expanding : !category.open;
            animation?.cancel();
            category.open = true;
            category.dataset.expanding = String(expanding);
            const end = expanding ? category.getBoundingClientRect().height
                : summary.getBoundingClientRect().height + 2;
            animation = category.animate({ height: [`${start}px`, `${end}px`] }, {
                duration: 250, easing: 'cubic-bezier(.2, .7, .3, 1)',
            });
            animation.onfinish = finish;
        });
        motion.addEventListener('change', () => { if (motion.matches && animation) finish(); });
    });

    dashboard.querySelectorAll('[data-empty-selection-toggle]').forEach((toggle) => {
        const selectionList = document.getElementById(toggle.getAttribute('aria-controls'));
        const label = toggle.querySelector('[data-empty-selection-label]');
        const emptySelections = selectionList?.querySelectorAll('[data-selection-count="0"]') ?? [];

        toggle.addEventListener('click', () => {
            const show = toggle.getAttribute('aria-expanded') !== 'true';
            emptySelections.forEach((selection) => { selection.hidden = !show; });
            toggle.setAttribute('aria-expanded', String(show));
            label.textContent = show ? toggle.dataset.hideLabel : toggle.dataset.showLabel;
        });
    });

    // Register before the shared submission lock; the GET form still works without JS.
    document.addEventListener('submit', async (event) => {
        if (event.target !== form) return;
        event.preventDefault();
        const period = event.submitter?.value;
        if (!['today', '7d', '30d'].includes(period)) return;
        pending?.abort();
        const request = new AbortController();
        pending = request;
        const timeout = window.setTimeout(() => request.abort(), 10000);
        const reportButton = dashboard.querySelector('[data-report-button]');
        if (reportButton) reportButton.disabled = true;
        const url = new URL(dashboard.dataset.endpoint, window.location.origin);
        url.searchParams.set('period', period);
        dashboard.querySelectorAll('[data-async-region]').forEach((region) => region.setAttribute('aria-busy', 'true'));
        status.textContent = 'Updating activity…';
        status.classList.remove('admin-load-error');

        try {
            const response = await fetch(url, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin', signal: request.signal,
            });
            if (!response.ok || !response.headers.get('content-type')?.includes('application/json')) throw new Error('Update unavailable');
            const data = await response.json();
            if (pending !== request) return;
            chart.innerHTML = data.chart;
            dashboard.querySelector('[data-period-range]').textContent = data.range;
            dashboard.querySelector('[data-period-registrations]').textContent = number.format(data.registrations);
            const assessments = dashboard.querySelector('[data-period-assessments]');
            assessments.textContent = number.format(data.assessments);
            if (!motion.matches && assessments.animate) {
                assessments.animate([{ opacity: .4, transform: 'translateY(3px)' }, { opacity: 1, transform: 'translateY(0)' }], { duration: 220 });
            }
            form.querySelectorAll('button').forEach((button) => button.setAttribute('aria-pressed', String(button.value === data.period)));
            const reportPeriod = dashboard.querySelector('[data-report-period]');
            if (reportPeriod) reportPeriod.value = data.period;
            const currentUrl = new URL(window.location.href);
            currentUrl.searchParams.set('period', data.period);
            window.history.replaceState(window.history.state, '', currentUrl);
            status.textContent = `Showing ${event.submitter.textContent.trim().toLowerCase()}: ${number.format(data.registrations)} registrations and ${number.format(data.assessments)} completed assessments.`;
        } catch {
            if (pending !== request) return;
            status.textContent = 'Unable to update activity. Displayed data is unchanged. Please try again.';
            status.classList.add('admin-load-error');
        } finally {
            window.clearTimeout(timeout);
            if (pending === request) {
                dashboard.querySelectorAll('[data-async-region]').forEach((region) => region.removeAttribute('aria-busy'));
                if (reportButton) reportButton.disabled = false;
                pending = null;
            }
        }
    }, true);

    const reportForm = dashboard.querySelector('[data-report-form]');
    const reportButton = reportForm?.querySelector('[data-report-button]');
    const reportPeriod = reportForm?.querySelector('[data-report-period]');
    if (reportForm && reportButton && reportPeriod) {
        document.addEventListener('submit', async (event) => {
            if (event.target !== reportForm) return;
            event.preventDefault();
            const period = reportPeriod.value;
            if (!['today', '7d', '30d'].includes(period)) {
                status.textContent = 'Choose a reporting period before generating the report.';
                status.classList.add('admin-load-error');
                return;
            }

            reportButton.disabled = true;
            reportButton.setAttribute('aria-busy', 'true');
            status.textContent = 'Generating the selected-period PDF report…';
            status.classList.remove('admin-load-error');
            const loadingEvent = new CustomEvent('carepulse:loading:start', {
                detail: { message: 'Preparing your report…', finish: () => {} },
            });
            document.dispatchEvent(loadingEvent);
            const finishLoading = loadingEvent.detail.finish;
            const controller = new AbortController();
            const timeout = window.setTimeout(() => controller.abort(), 60000);
            try {
                const url = new URL(reportForm.action, window.location.origin);
                url.searchParams.set('period', period);
                const response = await fetch(url, {
                    headers: { Accept: 'application/pdf' },
                    credentials: 'same-origin',
                    signal: controller.signal,
                });
                if (!response.ok || !response.headers.get('content-type')?.includes('application/pdf')) {
                    throw new Error('Report unavailable');
                }
                const blob = await response.blob();
                const objectUrl = URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = objectUrl;
                link.download = `carepulse-admin-report-${period}.pdf`;
                document.body.append(link);
                link.click();
                link.remove();
                window.setTimeout(() => URL.revokeObjectURL(objectUrl), 1000);
                status.textContent = 'Your PDF report is ready and uses the selected reporting period.';
            } catch (error) {
                status.textContent = controller.signal.aborted || error instanceof TypeError
                    ? 'We could not confirm whether the report finished generating. Check your downloads before trying again; the request was not automatically retried.'
                    : 'Unable to generate the report. Your dashboard data is unchanged. Please try again.';
                status.classList.add('admin-load-error');
            } finally {
                window.clearTimeout(timeout);
                finishLoading();
                reportButton.disabled = false;
                reportButton.removeAttribute('aria-busy');
            }
        });
    }

    const hideTooltip = () => dashboard.querySelectorAll('[data-chart-tooltip]').forEach((tooltip) => { tooltip.hidden = true; });
    const showTooltip = (event) => {
        const target = event.target.closest?.('[data-tooltip]');
        if (!target) return;
        const plot = target.closest('[data-chart-plot]');
        const tooltip = plot.querySelector('[data-chart-tooltip]');
        tooltip.textContent = target.dataset.tooltip;
        tooltip.hidden = false;
        const bounds = plot.getBoundingClientRect();
        const bar = target.getBoundingClientRect();
        const left = (event.clientX || bar.x + bar.width / 2) - bounds.left;
        tooltip.style.left = `${Math.max(0, Math.min(bounds.width - tooltip.offsetWidth, left - tooltip.offsetWidth / 2))}px`;
        tooltip.style.top = `${Math.max(0, bar.top - bounds.top)}px`;
    };
    dashboard.addEventListener('pointerover', showTooltip);
    dashboard.addEventListener('focusin', showTooltip);
    dashboard.addEventListener('pointerout', hideTooltip);
    dashboard.addEventListener('focusout', hideTooltip);
    dashboard.addEventListener('keydown', (event) => { if (event.key === 'Escape') hideTooltip(); });
}
