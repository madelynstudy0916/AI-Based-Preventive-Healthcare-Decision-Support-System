<?php

return [
    'status' => 'pending_verification',
    'model_name' => null,
    'model_version' => null,
    'dataset_name' => null,
    'dataset_source' => null,
    'dataset_population' => null,
    'sample_size' => null,
    'feature_list' => null,
    'metrics' => null,
    'model_pending_message' => 'Selected model details will be shown here after the model has been finalised and verified.',
    'dataset_pending_message' => 'Final dataset details will be shown here once the selected assessment model is finalised and verified.',
    'features_pending_message' => 'The final input variables will reflect the selected validated prototype model configuration.',
    'evaluation_pending_message' => 'Final held-out evaluation results will be displayed after the selected model is finalised and verified.',
    'limitations' => [
        'Results depend on the accuracy and completeness of the information entered.',
        'Model performance depends on the selected dataset and its coverage.',
        'The population represented in a dataset may differ from an individual user.',
        'Prototype evaluation does not establish clinical validity.',
        'CarePulse is not a diagnostic system and does not replace professional medical advice.',
    ],
];
