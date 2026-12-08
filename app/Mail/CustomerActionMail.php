<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * An email to a staff member about something a customer did (booked, paid,
 * signed, approved…), built by App\Services\StaffNotifier.
 *
 * Plain values only (no models), so the queued email shows the details as they
 * were when the customer acted. Queued after the database transaction commits,
 * so nothing is sent for an action that was rolled back.
 */
class CustomerActionMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * @param  string  $subjectLine  e.g. "Payment sent · Andrea's Debut"
     * @param  string  $kicker  small gold line above the heading, e.g. "Action needed · Payment"
     * @param  string  $heading  e.g. "Andrea sent a payment"
     * @param  string  $intro  one or two sentences, after "Hi {name},"
     * @param  list<array{0: string, 1: string}>  $rows  label/value pairs
     * @param  string|null  $quote  the customer's own words (a reason or comments), shown as a quote
     * @param  string|null  $quoteLabel  e.g. "Their reason"
     * @param  string  $button  e.g. "Review the payment"
     * @param  string  $url  the staff page to open
     * @param  string  $recipientName  first name, for "Hi Maria,"
     * @param  string  $why  footer line: why this person got the email
     */
    public function __construct(
        public string $subjectLine,
        public string $kicker,
        public string $heading,
        public string $intro,
        public array $rows,
        public ?string $quote,
        public ?string $quoteLabel,
        public string $button,
        public string $url,
        public string $recipientName,
        public string $why,
    ) {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.customer-action',
            text: 'mail.customer-action-text',
        );
    }
}
