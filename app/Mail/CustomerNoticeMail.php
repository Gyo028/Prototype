<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * A short email to the customer in the branded layout (mail.layout): a coloured badge,
 * a heading, one paragraph, the project's details and where to find it after signing in
 * (WhereToFind; customer emails carry no links back to the website). Used for the
 * consultation reminder and cancellations (ConsultationDeadlines).
 */
class CustomerNoticeMail extends Mailable
{
    use Queueable;

    public const TONE_SUCCESS = 'success';

    public const TONE_WARNING = 'warning';

    public const TONE_DANGER = 'danger';

    /**
     * @param  string  $intro  follows "Hi {first name}," in the same sentence
     * @param  list<array{0: string, 1: string}>  $rows  label, value
     */
    public function __construct(
        public string $subjectLine,
        public string $tone,
        public string $badge,
        public string $heading,
        public string $firstName,
        public string $intro,
        public array $rows,
        public string $buttonText,
        public string $buttonUrl,
        public string $why,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.customer-notice');
    }
}
