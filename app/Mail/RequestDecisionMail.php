<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The customer's email when their service request is approved or rejected
 * (ProjectManager\ServiceRequestController). Approved: the new project's details, where
 * to book the consultation and what comes after. Rejected: our team's remarks and where
 * to send a new request. Customer emails carry no links back to the website, so the
 * button fields only record the page it points to. Uses the branded layout (mail.layout).
 */
class RequestDecisionMail extends Mailable
{
    use Queueable;

    /**
     * @param  list<array{0: string, 1: string}>  $rows  label, value
     */
    public function __construct(
        public bool $approved,
        public string $firstName,
        public string $requestCode,
        public array $rows,
        public string $buttonText,
        public string $buttonUrl,
        public ?string $remarks = null,
    ) {}

    public function heading(): string
    {
        return $this->approved ? 'Your request has been approved' : "We can't take this request";
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: ($this->approved ? 'Your request has been approved' : 'Your request was not approved')." · {$this->requestCode}",
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.request-decision');
    }
}
