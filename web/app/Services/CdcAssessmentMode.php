<?php

namespace App\Services;

class CdcAssessmentMode
{
    public function usesLifestyle(): bool
    {
        return app()->environment(['local', 'testing'])
            && config('cdc_assessment.driver') === 'lifestyle_rf';
    }
}
