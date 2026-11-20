<?php

return [
    // Deliberately inactive. No routes, commands or schedules invoke this service.
    'routine_delivery_enabled' => false,

    // Keep off until the legacy health-update daily-limit bridge is reviewed and implemented.
    'routine_email_enabled' => false,
];
