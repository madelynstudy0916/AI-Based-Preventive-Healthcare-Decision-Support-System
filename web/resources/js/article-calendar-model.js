const dateFromIso = value => {
    const [year, month, day] = value.split('-').map(Number);
    return new Date(Date.UTC(year, month - 1, day));
};

export const isoDate = date => [
    date.getUTCFullYear(),
    String(date.getUTCMonth() + 1).padStart(2, '0'),
    String(date.getUTCDate()).padStart(2, '0'),
].join('-');

export const monthGridDates = value => {
    const anchor = dateFromIso(value);
    const year = anchor.getUTCFullYear();
    const month = anchor.getUTCMonth();
    const first = new Date(Date.UTC(year, month, 1));
    const offset = (first.getUTCDay() + 6) % 7;
    const totalDays = new Date(Date.UTC(year, month + 1, 0)).getUTCDate();
    const totalCells = Math.ceil((offset + totalDays) / 7) * 7;
    const firstCell = new Date(Date.UTC(year, month, 1 - offset));

    return Array.from({ length: totalCells }, (_, index) => new Date(Date.UTC(
        firstCell.getUTCFullYear(),
        firstCell.getUTCMonth(),
        firstCell.getUTCDate() + index,
    )));
};

export const monthQueryAnchors = value => {
    const anchor = dateFromIso(value);
    const year = anchor.getUTCFullYear();
    const month = anchor.getUTCMonth();

    return [-1, 0, 1].map(offset => isoDate(new Date(Date.UTC(year, month + offset, 1))));
};

export const weekDates = value => {
    const anchor = dateFromIso(value);
    const offset = (anchor.getUTCDay() + 6) % 7;
    const monday = new Date(Date.UTC(
        anchor.getUTCFullYear(),
        anchor.getUTCMonth(),
        anchor.getUTCDate() - offset,
    ));

    return Array.from({ length: 7 }, (_, index) => new Date(Date.UTC(
        monday.getUTCFullYear(),
        monday.getUTCMonth(),
        monday.getUTCDate() + index,
    )));
};

export const malaysiaDate = (now = new Date()) => {
    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Kuala_Lumpur',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).formatToParts(now);
    const values = Object.fromEntries(parts.map(part => [part.type, part.value]));

    return `${values.year}-${values.month}-${values.day}`;
};

export const eventMinutesInMalaysia = event => {
    const dateTime = new Date(event.dateTime);
    if (Number.isNaN(dateTime.getTime())) throw new RangeError('Calendar event has an invalid date and time.');

    const parts = new Intl.DateTimeFormat('en-GB', {
        timeZone: 'Asia/Kuala_Lumpur',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    }).formatToParts(dateTime);
    const values = Object.fromEntries(parts.map(part => [part.type, part.value]));

    return Number(values.hour) * 60 + Number(values.minute);
};

export const groupNearbyEvents = (events, distanceMinutes = 30) => {
    const sorted = events
        .map(event => ({ event, minute: eventMinutesInMalaysia(event) }))
        .sort((left, right) => left.minute - right.minute);
    const groups = [];

    sorted.forEach(item => {
        const lastGroup = groups.at(-1);
        if (lastGroup && item.minute - lastGroup.minute <= distanceMinutes) {
            lastGroup.events.push(item.event);
            return;
        }

        groups.push({ minute: item.minute, events: [item.event] });
    });

    return groups.map(({ minute, events: groupedEvents }) => ({ minute, events: groupedEvents }));
};
