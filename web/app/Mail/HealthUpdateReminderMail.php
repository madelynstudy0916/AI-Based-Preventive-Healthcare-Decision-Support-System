<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class HealthUpdateReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $recordEntryUrl,
        public readonly ?string $preferenceUrl = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'A reminder to update your health information');
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.health-update-reminder',
            text: 'emails.health-update-reminder-text',
        );
    }
}
