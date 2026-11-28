<?php

namespace App\Support;

// Application-generated presentation only; never accept an action URL from a request.
final readonly class NotificationContent
{
    public function __construct(
        public string $title,
        public string $message,
        public string $actionUrl,
        public ?string $subject = null,
        public ?string $actionLabel = null,
        public ?string $preferenceUrl = null,
    ) {}
}
