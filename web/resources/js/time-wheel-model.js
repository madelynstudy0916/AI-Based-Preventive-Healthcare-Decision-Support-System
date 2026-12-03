// Work only with local wall-clock strings: dates and time zones belong to the form.
export const modulo = (value, length) => ((value % length) + length) % length;
export const padTime = value => String(value).padStart(2, '0');

export function parseTimeValue(value) {
    const match = /^(?:(\d{4,}-\d{2}-\d{2})T)?([01]\d|2[0-3]):([0-5]\d)(:[0-5]\d(?:\.\d+)?)?$/.exec(value);
    return match ? { date: match[1] || '', hour: Number(match[2]), minute: Number(match[3]), seconds: match[4] || '' } : null;
}

export function minuteValues(step, existingMinute) {
    const interval = Number.isInteger(step) && step > 0 && step <= 60 ? step : 1;
    const values = Array.from({ length: Math.ceil(60 / interval) }, (_, index) => index * interval);
    if (Number.isInteger(existingMinute) && existingMinute >= 0 && existingMinute < 60 && !values.includes(existingMinute)) {
        values.push(existingMinute);
    }
    return values.sort((a, b) => a - b);
}

export const hour24 = (hour12, period) => (hour12 % 12) + period * 12;
export const displayTime = ({ hour, minute, seconds = '' }) => `${hour % 12 || 12}:${padTime(minute)}${seconds} ${hour < 12 ? 'AM' : 'PM'}`;

export function replaceTime(value, selection, date = '') {
    const original = parseTimeValue(value);
    const prefix = original?.date || date;
    return `${prefix ? `${prefix}T` : ''}${padTime(selection.hour)}:${padTime(selection.minute)}${original?.seconds || ''}`;
}

// Position is measured in options; velocity is measured in options per second.
export function momentumTarget(position, velocity, length, loop, reducedMotion = false) {
    const target = Math.round(position + (reducedMotion ? 0 : velocity * 0.18));
    return loop ? target : Math.max(0, Math.min(length - 1, target));
}
