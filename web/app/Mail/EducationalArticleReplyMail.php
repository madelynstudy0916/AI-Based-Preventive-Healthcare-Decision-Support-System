<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class EducationalArticleReplyMail extends Mailable
{
    public function __construct(
        public readonly string $replyUrl,
        public readonly string $articleTitle = 'this article',
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'CarePulse replied to your article feedback');
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.article-feedback-reply',
            text: 'emails.article-feedback-reply-text',
        );
    }
}
