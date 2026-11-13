export const activityDetailsRequired = (anyActivity, code) => anyActivity === 'yes'
    && code !== '' && code !== '88' && code !== 'unknown';

export const dietaryFrequencyRequired = (mode) => mode === 'frequency';

export const unsupportedAnswer = (value, allowUnknown = false) => !allowUnknown && value === 'unknown';
