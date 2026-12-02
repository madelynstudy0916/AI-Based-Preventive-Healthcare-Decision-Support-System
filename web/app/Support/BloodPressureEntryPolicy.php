<?php

namespace App\Support;

/**
 * Device-derived entry policy based on the OMRON HEM-7360-E specification.
 * These are application input limits, not universal physiological or clinical
 * ranges. Review the source device specification before revising them.
 */
final class BloodPressureEntryPolicy
{
    public const MIN_SYSTOLIC = 60;
    public const MAX_SYSTOLIC = 260;
    public const MIN_DIASTOLIC = 40;
    public const MAX_DIASTOLIC = 215;
    public const VERY_HIGH_SYSTOLIC = 180;
    public const VERY_HIGH_DIASTOLIC = 120;

    public static function isVeryHigh(mixed $systolic, mixed $diastolic): bool
    {
        if (! is_numeric($systolic) || ! is_numeric($diastolic)) {
            return false;
        }

        $systolicValue = (float) $systolic;
        $diastolicValue = (float) $diastolic;

        return is_finite($systolicValue)
            && is_finite($diastolicValue)
            && ($systolicValue > self::VERY_HIGH_SYSTOLIC || $diastolicValue > self::VERY_HIGH_DIASTOLIC);
    }
}
