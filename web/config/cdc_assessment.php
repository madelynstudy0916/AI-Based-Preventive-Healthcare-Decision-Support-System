<?php

return [
    // Verified local prototype only. CdcAssessmentMode also blocks production.
    'driver' => env('CAREPULSE_CDC_ASSESSMENT', env('APP_ENV', 'production') === 'local' ? 'lifestyle_rf' : 'legacy_lr'),
    'draft_lifetime_seconds' => 1800,
    'bounded_results_directory' => base_path('../ml_experiments/cdc_lifestyle_comparison/results/brfss2015-rf-bounded-v1.0.0'),
];
