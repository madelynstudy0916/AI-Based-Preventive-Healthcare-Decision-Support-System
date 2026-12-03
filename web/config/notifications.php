<?php

return [
    // Both routine gates remain off until separately approved in deployment config.
    'routine_delivery_enabled' => env('NOTIFICATIONS_ROUTINE_DELIVERY_ENABLED', false),

    'routine_email_enabled' => env('NOTIFICATIONS_ROUTINE_EMAIL_ENABLED', false),

    // Set to an ISO-8601 timestamp when enabling education email to avoid historical replay.
    'education_delivery_not_before' => env('NOTIFICATIONS_EDUCATION_DELIVERY_NOT_BEFORE'),
];
