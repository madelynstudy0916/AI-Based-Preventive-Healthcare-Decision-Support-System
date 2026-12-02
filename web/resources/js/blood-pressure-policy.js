// Keep in sync with App\Support\BloodPressureEntryPolicy. These device-derived
// entry limits are application policy, not universal physiological ranges.
export const BLOOD_PRESSURE_LIMITS = Object.freeze({
    systolic: Object.freeze({ min: 60, max: 260 }),
    diastolic: Object.freeze({ min: 40, max: 215 }),
    veryHigh: Object.freeze({ systolic: 180, diastolic: 120 }),
    maxDecimalPlaces: 2,
});

const rangeMessage = (label, limits) =>
    `Enter a ${label} reading between ${limits.min} and ${limits.max} mmHg. Please check your monitor and the value entered.`;

const validateReading = (value, label, limits) => {
    const text = String(value ?? '').trim();
    const numericText = /^[+-]?(?:\d+(?:\.\d*)?|\.\d+)$/;
    if (text === '' || !numericText.test(text)) return rangeMessage(label, limits);

    const fractionalDigits = text.split('.')[1]?.length ?? 0;
    if (fractionalDigits > BLOOD_PRESSURE_LIMITS.maxDecimalPlaces) {
        return `Enter the ${label} reading using no more than two decimal places.`;
    }

    const reading = Number(text);
    if (!Number.isFinite(reading) || reading < limits.min || reading > limits.max) {
        return rangeMessage(label, limits);
    }

    return '';
};

export const validateBloodPressure = (systolic, diastolic) => {
    const systolicError = validateReading(systolic, 'systolic', BLOOD_PRESSURE_LIMITS.systolic);
    const diastolicError = validateReading(diastolic, 'diastolic', BLOOD_PRESSURE_LIMITS.diastolic);
    let finalSystolicError = systolicError;
    let finalDiastolicError = diastolicError;

    if (!systolicError && !diastolicError) {
        const systolicValue = Number(systolic);
        const diastolicValue = Number(diastolic);
        if (systolicValue === diastolicValue) {
            finalDiastolicError = 'Systolic and diastolic readings cannot be the same. Please check your monitor or measure again.';
        } else if (systolicValue < diastolicValue) {
            finalSystolicError = 'Systolic pressure must be higher than diastolic pressure. Please check both readings.';
        }
    }

    return {
        systolicError: finalSystolicError,
        diastolicError: finalDiastolicError,
        valid: !finalSystolicError && !finalDiastolicError,
    };
};

export const isVeryHighBloodPressure = (systolic, diastolic) => {
    const systolicValue = Number(String(systolic ?? '').trim());
    const diastolicValue = Number(String(diastolic ?? '').trim());
    const hasSystolic = String(systolic ?? '').trim() !== '' && Number.isFinite(systolicValue);
    const hasDiastolic = String(diastolic ?? '').trim() !== '' && Number.isFinite(diastolicValue);

    return (hasSystolic && systolicValue > BLOOD_PRESSURE_LIMITS.veryHigh.systolic)
        || (hasDiastolic && diastolicValue > BLOOD_PRESSURE_LIMITS.veryHigh.diastolic);
};
