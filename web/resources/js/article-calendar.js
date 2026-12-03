import '../css/article-calendar.css';
import {
    eventMinutesInMalaysia,
    groupNearbyEvents,
    isoDate,
    malaysiaDate,
    monthGridDates,
    monthQueryAnchors,
    weekDates,
} from './article-calendar-model.js';

const root = document.querySelector('[data-article-calendar]');

if (root instanceof HTMLElement) {
    const monthView = root.querySelector('[data-month-view]');
    const grid = root.querySelector('[data-calendar-grid]');
    const weekdays = root.querySelector('[data-calendar-weekdays]');
    const weekView = root.querySelector('[data-week-view]');
    const weekScroller = root.querySelector('[data-week-scroller]');
    const weekHeader = root.querySelector('[data-week-header]');
    const weekTimeline = root.querySelector('[data-week-timeline]');
    const weekDays = root.querySelector('[data-week-days]');
    const currentTimeLine = root.querySelector('[data-current-time]');
    const currentTimeLabel = root.querySelector('[data-current-time-label]');
    const agenda = root.querySelector('[data-calendar-agenda]');
    const heading = root.querySelector('[data-calendar-heading]');
    const loading = root.querySelector('[data-calendar-loading]');
    const empty = root.querySelector('[data-calendar-empty]');
    const error = root.querySelector('[data-calendar-error]');
    const todayButton = root.querySelector('[data-calendar-today]');
    const previousButton = root.querySelector('[data-calendar-previous]');
    const nextButton = root.querySelector('[data-calendar-next]');
    const viewButtons = [...root.querySelectorAll('[data-calendar-view]')];
    const statusButtons = [...root.querySelectorAll('[data-calendar-status]')];
    const dialog = root.querySelector('[data-event-dialog]');
    const dialogClose = root.querySelector('[data-event-close]');
    const dialogTitle = root.querySelector('[data-event-title]');
    const dialogSummary = root.querySelector('[data-event-summary]');
    const dialogListView = root.querySelector('[data-event-list-view]');
    const dialogList = root.querySelector('[data-event-list]');
    const dailyView = root.querySelector('[data-daily-view]');
    const dailyCounts = root.querySelector('[data-daily-counts]');
    const dailyPublishedSection = root.querySelector('[data-daily-published-section]');
    const dailyScheduledSection = root.querySelector('[data-daily-scheduled-section]');
    const dailyPublishedCount = root.querySelector('[data-daily-published-count]');
    const dailyScheduledCount = root.querySelector('[data-daily-scheduled-count]');
    const dailyPublishedList = root.querySelector('[data-daily-published-list]');
    const dailyScheduledList = root.querySelector('[data-daily-scheduled-list]');
    const dailyEmpty = root.querySelector('[data-daily-empty]');
    const dialogDetails = root.querySelector('[data-event-detail-view]');
    const dialogStatus = root.querySelector('[data-event-status]');
    const dialogDate = root.querySelector('[data-event-date]');
    const dialogTime = root.querySelector('[data-event-time]');
    const dialogCategories = root.querySelector('[data-event-categories]');
    const dialogCategoriesRow = root.querySelector('[data-event-categories-row]');
    const dialogActions = root.querySelector('[data-event-actions]');
    const dialogView = root.querySelector('[data-event-view]');
    const dialogEdit = root.querySelector('[data-event-edit]');
    const weekdayLabels = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
    const shortWeekdayLabels = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    const timeFormatter = new Intl.DateTimeFormat(undefined, {
        hour: 'numeric',
        minute: '2-digit',
        hourCycle: 'h12',
        timeZone: 'Asia/Kuala_Lumpur',
    });
    const dateFormatter = new Intl.DateTimeFormat(undefined, {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        timeZone: 'UTC',
    });
    const fullDateFormatter = new Intl.DateTimeFormat(undefined, {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    });

    let anchor = root.dataset.today || malaysiaDate();
    let view = 'month';
    let status = 'all';
    let events = [];
    let focusReturn = null;
    let activeRequest = null;
    let hasLoaded = false;
    let renderedView = null;
    let selectedDate = null;
    let dailyFilter = 'all';
    let dialogMode = null;

    const dateFromIso = value => {
        const [year, month, day] = value.split('-').map(Number);
        return new Date(Date.UTC(year, month - 1, day));
    };
    const appendText = (parent, tag, className, text) => {
        const element = document.createElement(tag);
        if (className) element.className = className;
        if (text !== undefined) element.textContent = text;
        parent.append(element);
        return element;
    };
    const formatDate = date => fullDateFormatter.format(date);
    const formatMonthHeading = value => new Intl.DateTimeFormat(undefined, {
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(dateFromIso(value));
    const formatWeekHeading = dates => {
        const first = dates[0];
        const last = dates[dates.length - 1];
        const left = dateFormatter.format(first);
        const right = dateFormatter.format(last);

        return first.getUTCMonth() === last.getUTCMonth() && first.getUTCFullYear() === last.getUTCFullYear()
            ? `${new Intl.DateTimeFormat(undefined, { month: 'long', timeZone: 'UTC' }).format(first)} ${first.getUTCDate()}–${last.getUTCDate()}, ${last.getUTCFullYear()}`
            : `${left} – ${right}`;
    };
    const getEventMap = () => {
        const map = new Map();
        events.forEach(event => {
            const dayEvents = map.get(event.date) || [];
            dayEvents.push(event);
            map.set(event.date, dayEvents);
        });
        map.forEach(dayEvents => dayEvents.sort((left, right) => (
            eventMinutesInMalaysia(left) - eventMinutesInMalaysia(right)
        )));
        return map;
    };
    const updateHeading = dates => {
        heading.textContent = view === 'month' ? formatMonthHeading(anchor) : formatWeekHeading(dates);
        previousButton.setAttribute('aria-label', `Previous ${view}`);
        nextButton.setAttribute('aria-label', `Next ${view}`);
    };
    const updateEmptyMessage = () => {
        empty.textContent = status === 'published'
            ? 'No published articles in this date range.'
            : status === 'scheduled'
                ? 'No scheduled articles in this date range.'
                : 'No published or scheduled articles in this date range.';
        empty.hidden = !hasLoaded || events.length > 0;
    };
    const eventStatusText = event => event.status === 'published' ? 'Published' : 'Scheduled';
    const eventAccessibleLabel = event => (
        `${event.title}, ${eventStatusText(event)}, ${event.dateLabel} at ${event.time} Malaysia time. View details`
    );
    const showDialog = trigger => {
        if (!dialog.open) {
            focusReturn = trigger instanceof HTMLElement
                ? trigger
                : document.activeElement instanceof HTMLElement
                    ? document.activeElement
                    : null;
            if (typeof dialog.showModal === 'function') dialog.showModal();
            else dialog.setAttribute('open', '');
            dialogClose.focus({ preventScroll: true });
        }
    };
    const showEventDetails = (event, trigger = null) => {
        dialogTitle.textContent = event.title;
        dialogSummary.textContent = 'This article has one publication timestamp.';
        dialogStatus.textContent = eventStatusText(event);
        dialogStatus.className = `apc-event-status is-${event.status}`;
        dialogDate.textContent = event.dateLabel;
        dialogTime.textContent = `${event.time} MYT (Asia/Kuala_Lumpur)`;
        const categories = Array.isArray(event.categories) ? event.categories.filter(Boolean) : [];
        dialogCategoriesRow.hidden = categories.length === 0;
        dialogCategories.textContent = categories.join(', ');
        dialogListView.hidden = true;
        dialogDetails.hidden = false;
        dialogActions.hidden = false;
        dialogView.hidden = !event.manageUrl;
        if (event.manageUrl) dialogView.href = event.manageUrl;
        dialogEdit.href = event.editUrl;
        dialogMode = 'detail';
        dailyView.hidden = true;
        showDialog(trigger);
    };
    const makeEventButton = (event, className = 'apc-event') => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = `${className} is-${event.status}`;
        button.setAttribute('aria-label', eventAccessibleLabel(event));
        button.addEventListener('click', () => showEventDetails(event, button));
        const time = appendText(button, 'time', 'apc-event-time', event.time.toLowerCase());
        time.dateTime = event.dateTime;
        appendText(button, 'span', 'apc-event-title', event.title);
        const statusDot = document.createElement('span');
        statusDot.className = 'apc-status-dot';
        statusDot.setAttribute('aria-hidden', 'true');
        button.append(statusDot);
        appendText(button, 'span', 'apc-sr-only', eventStatusText(event));
        return button;
    };
    const showEventList = (date, dayEvents, trigger) => {
        dialogTitle.textContent = formatDate(dateFromIso(date));
        dialogSummary.textContent = `Choose one of these ${dayEvents.length} article${dayEvents.length === 1 ? '' : 's'} to view its details.`;
        dialogList.replaceChildren();
        dayEvents.forEach(event => {
            const item = document.createElement('li');
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'apc-event-list-item';
            button.setAttribute('aria-label', eventAccessibleLabel(event));
            const meta = document.createElement('span');
            meta.className = 'apc-event-list-meta';
            const time = appendText(meta, 'time', '', event.time.toLowerCase());
            time.dateTime = event.dateTime;
            appendText(meta, 'span', `apc-event-status is-${event.status}`, eventStatusText(event));
            appendText(button, 'span', 'apc-event-list-title', event.title);
            button.prepend(meta);
            button.addEventListener('click', () => showEventDetails(event));
            item.append(button);
            dialogList.append(item);
        });
        dialogListView.hidden = false;
        dailyView.hidden = true;
        dialogDetails.hidden = true;
        dialogActions.hidden = true;
        dialogMode = 'week-list';
        showDialog(trigger);
    };
    const renderDailyEvent = event => {
        const item = document.createElement('li');
        item.className = `apc-daily-article is-${event.status}`;
        const meta = appendText(item, 'div', 'apc-daily-article-meta');
        appendText(meta, 'span', `apc-event-status is-${event.status}`, eventStatusText(event));
        const time = appendText(meta, 'time', '', event.time);
        time.dateTime = event.dateTime;
        const link = appendText(item, 'a', 'apc-daily-article-link', event.title);
        link.href = event.manageUrl;
        link.setAttribute('aria-label', `Manage ${event.title}`);
        appendText(link, 'span', 'apc-daily-article-arrow', '↗').setAttribute('aria-hidden', 'true');
        return item;
    };
    const showDailyDetails = (date, requestedFilter = status, trigger = null) => {
        selectedDate = date;
        dailyFilter = requestedFilter;
        root.querySelectorAll('.apc-month-day.is-selected, .apc-agenda-day.is-selected').forEach(cell => cell.classList.remove('is-selected'));
        root.querySelector(`.apc-month-day[data-date="${date}"], .apc-agenda-day[data-date="${date}"]`)?.classList.add('is-selected');
        const dayEvents = getEventMap().get(date) || [];
        const published = dayEvents.filter(event => event.status === 'published');
        const scheduled = dayEvents.filter(event => event.status === 'scheduled');
        dialogTitle.textContent = formatDate(dateFromIso(date));
        dialogSummary.textContent = 'Publication activity for this date. Times are shown in Malaysia time (Asia/Kuala_Lumpur).';
        dailyCounts.replaceChildren();
        appendText(dailyCounts, 'span', 'is-published', `${published.length} Published`);
        appendText(dailyCounts, 'span', 'is-scheduled', `${scheduled.length} Scheduled`);
        dailyPublishedCount.textContent = `(${published.length})`;
        dailyScheduledCount.textContent = `(${scheduled.length})`;
        dailyPublishedList.replaceChildren(...published.map(renderDailyEvent));
        dailyScheduledList.replaceChildren(...scheduled.map(renderDailyEvent));
        dailyPublishedSection.hidden = requestedFilter === 'scheduled';
        dailyScheduledSection.hidden = requestedFilter === 'published';
        dailyEmpty.hidden = dayEvents.length > 0;
        dialogListView.hidden = true;
        dailyView.hidden = false;
        dialogDetails.hidden = true;
        dialogActions.hidden = true;
        dialogMode = 'daily';
        showDialog(trigger);
    };
    const renderMonthWeekdays = () => {
        weekdays.replaceChildren();
        shortWeekdayLabels.forEach(label => {
            const headingCell = appendText(weekdays, 'span', '', label);
            headingCell.setAttribute('role', 'columnheader');
        });
    };
    const renderMonth = dates => {
        grid.replaceChildren();
        grid.style.gridTemplateRows = `repeat(${dates.length / 7}, minmax(0, 1fr))`;
        const today = malaysiaDate();
        const eventMap = getEventMap();
        const dayEntries = [];

        dates.forEach(date => {
            const iso = isoDate(date);
            const cell = document.createElement('li');
            cell.className = 'apc-month-day';
            cell.dataset.date = iso;
            if (date.getUTCMonth() !== dateFromIso(anchor).getUTCMonth()) cell.classList.add('is-outside-month');
            if (iso === today) cell.classList.add('is-today');

            const dateButton = appendText(cell, 'button', 'apc-calendar-date-button', String(date.getUTCDate()));
            dateButton.type = 'button';
            dateButton.setAttribute('aria-label', `Show publication details for ${formatDate(date)}`);
            dateButton.addEventListener('click', () => showDailyDetails(iso, status, dateButton));
            if (iso === selectedDate) cell.classList.add('is-selected');
            grid.append(cell);
            dayEntries.push({ cell, date, events: eventMap.get(iso) || [] });
        });

        dayEntries.forEach(({ cell, date, events: dayEvents }) => {
            const counts = dayEvents.reduce((result, event) => {
                result[event.status] = (result[event.status] || 0) + 1;
                return result;
            }, {});
            const indicators = appendText(cell, 'div', 'apc-day-counts');
            ['published', 'scheduled'].forEach(type => {
                if (!counts[type]) return;
                const count = appendText(indicators, 'button', `apc-day-count is-${type}`, `${counts[type]} ${type === 'published' ? 'Published' : 'Scheduled'}`);
                count.type = 'button';
                count.setAttribute('aria-label', `Show ${counts[type]} ${type} article${counts[type] === 1 ? '' : 's'} for ${formatDate(date)}`);
                count.addEventListener('click', event => {
                    event.stopPropagation();
                    showDailyDetails(isoDate(date), type, count);
                });
            });
        });
    };
    const renderAgenda = dates => {
        agenda.replaceChildren();
        const eventMap = getEventMap();
        const entries = dates.map(date => ({ date, events: eventMap.get(isoDate(date)) || [] }))
            .filter(entry => view === 'month' || entry.events.length > 0);

        entries.forEach(({ date, events: dayEvents }) => {
            const item = document.createElement('li');
            item.className = 'apc-agenda-day';
            item.dataset.date = isoDate(date);
            const dateButton = appendText(item, 'button', 'apc-agenda-date', formatDate(date));
            dateButton.type = 'button';
            dateButton.addEventListener('click', () => showDailyDetails(isoDate(date), status, dateButton));
            if (view === 'month') {
                const counts = dayEvents.reduce((result, event) => {
                    result[event.status] = (result[event.status] || 0) + 1;
                    return result;
                }, {});
                const indicators = appendText(item, 'div', 'apc-day-counts apc-agenda-counts');
                ['published', 'scheduled'].forEach(type => {
                    if (!counts[type]) return;
                    const count = appendText(indicators, 'button', `apc-day-count is-${type}`, `${counts[type]} ${type === 'published' ? 'Published' : 'Scheduled'}`);
                    count.type = 'button';
                    count.addEventListener('click', event => {
                        event.stopPropagation();
                        showDailyDetails(isoDate(date), type, count);
                    });
                });
            } else {
                const list = document.createElement('ul');
                list.className = 'apc-agenda-events';
                dayEvents.forEach(event => {
                    const eventItem = document.createElement('li');
                    eventItem.append(makeEventButton(event, 'apc-event apc-agenda-event'));
                    list.append(eventItem);
                });
                item.append(list);
            }
            if (isoDate(date) === selectedDate) item.classList.add('is-selected');
            agenda.append(item);
        });

        agenda.hidden = entries.length === 0;
    };
    const eventGroupDescription = group => {
        const counts = group.events.reduce((result, event) => {
            result[event.status] = (result[event.status] || 0) + 1;
            return result;
        }, {});
        return Object.entries(counts)
            .map(([type, count]) => `${count} ${type}`)
            .join(', ');
    };
    const renderWeek = (dates, savedScroll = null) => {
        weekHeader.replaceChildren();
        weekTimeline.replaceChildren();
        const headerGutter = document.createElement('span');
        headerGutter.className = 'apc-week-header-gutter';
        headerGutter.setAttribute('aria-hidden', 'true');
        weekHeader.append(headerGutter);
        const eventMap = getEventMap();
        const today = malaysiaDate();
        const positionedDays = [];
        let timelineHeight = 24 * 60;

        dates.forEach((date, index) => {
            const iso = isoDate(date);
            const header = document.createElement('div');
            header.className = 'apc-week-day-heading';
            if (iso === today) header.classList.add('is-today');
            appendText(header, 'span', 'apc-weekday-name', shortWeekdayLabels[index]);
            appendText(header, 'time', 'apc-weekday-number', String(date.getUTCDate())).dateTime = iso;
            header.setAttribute('aria-label', formatDate(date));
            weekHeader.append(header);

            const groups = groupNearbyEvents(eventMap.get(iso) || []);
            let nextFreeTop = 0;
            groups.forEach(group => {
                group.top = Math.max(group.minute, nextFreeTop);
                nextFreeTop = group.top + 34;
            });
            timelineHeight = Math.max(timelineHeight, nextFreeTop);
            positionedDays.push({ date, iso, groups });
        });

        const gutter = document.createElement('div');
        gutter.className = 'apc-time-labels';
        gutter.style.height = `${timelineHeight}px`;
        for (let hour = 0; hour < 24; hour++) {
            const label = appendText(gutter, 'span', 'apc-time-label', hour === 0
                ? '12 am'
                : hour < 12
                    ? `${hour} am`
                    : hour === 12
                        ? '12 pm'
                        : `${hour - 12} pm`);
            label.style.top = `${hour * 60}px`;
        }
        weekTimeline.append(gutter);

        const columns = document.createElement('div');
        columns.className = 'apc-week-day-columns';
        columns.style.height = `${timelineHeight}px`;
        positionedDays.forEach(({ date, iso, groups }) => {
            const column = document.createElement('div');
            column.className = 'apc-week-day-column';
            column.style.height = `${timelineHeight}px`;
            column.setAttribute('role', 'group');
            column.setAttribute('aria-label', formatDate(date));
            if (iso === today) column.classList.add('is-today');

            groups.forEach(group => {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = `apc-week-event is-${group.events.length === 1 ? group.events[0].status : 'mixed'}`;
                button.style.top = `${group.top}px`;
                button.setAttribute('aria-label', group.events.length === 1
                    ? eventAccessibleLabel(group.events[0])
                    : `${group.events.length} articles around ${group.events[0].time}, ${eventGroupDescription(group)}. Choose an article to view details`);
                const time = appendText(button, 'time', 'apc-week-event-time', group.events[0].time.toLowerCase());
                time.dateTime = group.events[0].dateTime;
                appendText(button, 'span', 'apc-week-event-title', group.events.length === 1
                    ? group.events[0].title
                    : `${group.events.length} articles`);
                appendText(button, 'span', 'apc-week-event-status', group.events.length === 1
                    ? eventStatusText(group.events[0])
                    : eventGroupDescription(group));
                button.addEventListener('click', () => {
                    if (group.events.length === 1) showEventDetails(group.events[0], button);
                    else showEventList(iso, group.events, button);
                });
                column.append(button);
            });
            columns.append(column);
        });
        weekDays.append(columns);
        weekTimeline.append(weekDays);
        weekTimeline.append(currentTimeLine);

        currentTimeLine.hidden = true;
        const todayIndex = dates.findIndex(date => isoDate(date) === today);
        if (todayIndex >= 0) {
            const minute = eventMinutesInMalaysia({ dateTime: new Date().toISOString() });
            currentTimeLine.style.top = `${minute}px`;
            currentTimeLine.hidden = false;
            const now = new Date();
            currentTimeLabel.textContent = `Current time ${timeFormatter.format(now).toLowerCase()}`;
        }

        if (savedScroll !== null) weekScroller.scrollTop = savedScroll;
        else if (renderedView !== 'week') weekScroller.scrollTop = 8 * 60;
    };
    const render = (savedWeekScroll = null) => {
        const dates = view === 'month' ? monthGridDates(anchor) : weekDates(anchor);
        updateHeading(dates);
        updateEmptyMessage();
        const compact = window.matchMedia('(max-width: 760px)').matches;
        monthView.hidden = compact || view !== 'month';
        weekView.hidden = compact || view !== 'week';
        weekdays.hidden = view !== 'month' || compact;
        agenda.hidden = true;

        if (compact) {
            renderAgenda(dates);
        } else if (view === 'month') {
            renderMonthWeekdays();
            renderMonth(dates);
        } else {
            renderWeek(dates, savedWeekScroll);
        }
        renderedView = view;
    };
    const fetchMonth = async (date, signal) => {
        const url = new URL(root.dataset.eventsUrl, window.location.origin);
        url.searchParams.set('date', date);
        url.searchParams.set('view', 'month');
        url.searchParams.set('status', status);
        const response = await fetch(url, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
            signal,
        });
        const payload = await response.json();
        if (!response.ok) throw new Error(payload.message || 'Unable to load article events.');
        return Array.isArray(payload.events) ? payload.events : [];
    };
    const loadEvents = async (quiet = false) => {
        const savedWeekScroll = renderedView === 'week' ? weekScroller.scrollTop : null;
        if (activeRequest) activeRequest.abort();
        const request = new AbortController();
        activeRequest = request;
        if (!quiet) loading.hidden = false;
        error.hidden = true;

        try {
            const batches = view === 'month'
                ? await Promise.all(monthQueryAnchors(anchor).map(date => fetchMonth(date, request.signal)))
                : [await (async () => {
                    const url = new URL(root.dataset.eventsUrl, window.location.origin);
                    url.searchParams.set('date', anchor);
                    url.searchParams.set('view', 'week');
                    url.searchParams.set('status', status);
                    const response = await fetch(url, {
                        credentials: 'same-origin',
                        headers: { Accept: 'application/json' },
                        signal: request.signal,
                    });
                    const payload = await response.json();
                    if (!response.ok) throw new Error(payload.message || 'Unable to load article events.');
                    return Array.isArray(payload.events) ? payload.events : [];
                })()];
            if (activeRequest !== request) return;
            events = [...new Map(batches.flat().map(event => [event.key, event])).values()];
            hasLoaded = true;
            render(savedWeekScroll);
            if (dialog.open && dialogMode === 'daily' && selectedDate) showDailyDetails(selectedDate, dailyFilter);
        } catch (reason) {
            if (request.signal.aborted || activeRequest !== request) return;
            console.error('Article publication calendar could not load events.', reason);
            error.hidden = false;
        } finally {
            if (activeRequest === request) loading.hidden = true;
        }
    };
    const shiftAnchor = amount => {
        const date = dateFromIso(anchor);
        if (view === 'month') {
            date.setUTCDate(1);
            date.setUTCMonth(date.getUTCMonth() + amount);
        } else {
            date.setUTCDate(date.getUTCDate() + amount * 7);
        }
        anchor = isoDate(date);
        loadEvents();
    };

    renderMonthWeekdays();
    render();
    previousButton.addEventListener('click', () => shiftAnchor(-1));
    nextButton.addEventListener('click', () => shiftAnchor(1));
    todayButton.addEventListener('click', () => {
        anchor = malaysiaDate();
        loadEvents();
    });
    viewButtons.forEach(button => button.addEventListener('click', () => {
        view = button.dataset.calendarView;
        viewButtons.forEach(option => {
            const selected = option === button;
            option.setAttribute('aria-pressed', String(selected));
            option.classList.toggle('is-current', selected);
        });
        loadEvents();
    }));
    statusButtons.forEach(button => button.addEventListener('click', () => {
        status = button.dataset.calendarStatus;
        if (dialog.open && dialogMode === 'daily') dailyFilter = status;
        statusButtons.forEach(option => {
            const selected = option === button;
            option.setAttribute('aria-pressed', String(selected));
            option.classList.toggle('is-current', selected);
        });
        loadEvents();
    }));
    dialog.addEventListener('click', event => {
        if (event.target === dialog) dialog.close();
    });
    dialogClose.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        dialogListView.hidden = true;
        dailyView.hidden = true;
        dialogDetails.hidden = false;
        dialogActions.hidden = false;
        dialogMode = null;
        if (focusReturn instanceof HTMLElement && focusReturn.isConnected) focusReturn.focus({ preventScroll: true });
        else heading.focus({ preventScroll: true });
        focusReturn = null;
    });
    window.addEventListener('resize', () => {
        const savedWeekScroll = renderedView === 'week' ? weekScroller.scrollTop : null;
        render(savedWeekScroll);
    });
    window.setInterval(() => {
        if (document.visibilityState === 'visible') loadEvents(true);
    }, 60_000);

    loadEvents();
}
