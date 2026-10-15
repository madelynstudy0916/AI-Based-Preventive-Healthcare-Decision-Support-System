<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AssessmentReadyMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $reportUrl,
        public readonly bool $includesAlert,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your CarePulse assessment report is ready');
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.assessment-ready',
            text: 'emails.assessment-ready-text',
        );
    }
}
