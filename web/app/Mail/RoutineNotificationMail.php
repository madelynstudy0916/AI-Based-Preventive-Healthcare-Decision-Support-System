<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class RoutineNotificationMail extends Mailable
{
    public function __construct(
        public readonly string $notificationUrl,
        public readonly string $subjectText = 'An update from CarePulse',
        public readonly string $headingText = 'An update from CarePulse',
        public readonly string $bodyText = 'You have an update in CarePulse. Sign in to review your notifications.',
        public readonly string $buttonText = 'Open CarePulse',
        public readonly ?string $preferenceUrl = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectText);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.routine-notification', text: 'emails.routine-notification-text');
    }
}
