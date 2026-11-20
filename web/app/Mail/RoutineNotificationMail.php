<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class RoutineNotificationMail extends Mailable
{
    public function __construct(public readonly string $notificationUrl) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'An update from CarePulse');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.routine-notification', text: 'emails.routine-notification-text');
    }
}
