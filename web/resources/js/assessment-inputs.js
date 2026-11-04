export function calculateBmi(heightCm, weightKg) {
    if (!Number.isFinite(heightCm) || !Number.isFinite(weightKg) || heightCm <= 0 || weightKg <= 0) return null;
    const value = weightKg / ((heightCm / 100) ** 2);
    const floor = Math.floor(value);
    const encoded = value - floor === 0.5 ? (floor % 2 === 0 ? floor : floor + 1) : Math.round(value);
    return { value, encoded, supported: Number.isFinite(value) && value >= 12 && value <= 98 };
}

export function diagnosisAllowsAssessment(value) {
    return value === 'no' || value === 'unknown';
}

export function answerError({ name, value, options, min, max, integer }) {
    if (value === undefined || value === null || value === '') return options ? 'Choose a supported answer.' : 'Enter a value in the stated range.';
    if (options && !options.includes(String(value))) return 'Choose one of the supported answers; do not guess if you are unsure.';
    if (name === 'diagnosed' && !diagnosisAllowsAssessment(value)) return 'Use your existing care and health information for an established diagnosis.';
    if (!options) {
        const number = Number(value);
        if (!Number.isFinite(number) || number < min || number > max || (integer && !Number.isInteger(number))) {
            return integer ? `Enter a whole number from ${min} to ${max}.` : `Enter a number from ${min} to ${max}.`;
        }
    }
    return '';
}

export function progressState(index, sections) {
    const value = Math.max(0, Math.min(index, sections.length));
    return { value, max: sections.length, label: value === 0 ? 'Before you begin' : `Section ${value} of ${sections.length}: ${sections[value - 1]}` };
}
