<?php

return [
    'lifestyle_results_path' => dirname(base_path()).DIRECTORY_SEPARATOR.'ml_experiments'.DIRECTORY_SEPARATOR.'cdc_lifestyle_comparison'.DIRECTORY_SEPARATOR.'results'.DIRECTORY_SEPARATOR.'brfss2015-lifestyle-v1.0.0'.DIRECTORY_SEPARATOR.'lifestyle_evaluation.json',
    'directory' => dirname(base_path())
        .DIRECTORY_SEPARATOR.'ml_experiments'
        .DIRECTORY_SEPARATOR.'cdc',
    'dataset_path' => dirname(base_path())
        .DIRECTORY_SEPARATOR.'ml_experiments'
        .DIRECTORY_SEPARATOR.'cdc'
        .DIRECTORY_SEPARATOR.'data'
        .DIRECTORY_SEPARATOR.'raw'
        .DIRECTORY_SEPARATOR.'diabetes_binary_health_indicators_BRFSS2015.csv',
    'audit_path' => dirname(base_path())
        .DIRECTORY_SEPARATOR.'ml_experiments'
        .DIRECTORY_SEPARATOR.'cdc'
        .DIRECTORY_SEPARATOR.'results'
        .DIRECTORY_SEPARATOR.'dataset_audit.json',
    'results_path' => dirname(base_path())
        .DIRECTORY_SEPARATOR.'ml_experiments'
        .DIRECTORY_SEPARATOR.'cdc'
        .DIRECTORY_SEPARATOR.'results'
        .DIRECTORY_SEPARATOR.'cdc_evaluation.json',
];
