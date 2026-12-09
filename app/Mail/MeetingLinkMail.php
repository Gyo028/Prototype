<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Adviser revision G3: the online consultation link emailed to the customer. */
class MeetingLinkMail extends Mailable
{
    use Queueable;

    /** @param  array<string, string|bool>  $meeting  'changed': the link replaces one sent before */
    public function __construct(public array $meeting) {}

    public function envelope(): Envelope
    {
        $what = empty($this->meeting['changed']) ? 'Your online consultation link' : 'Your new online consultation link';

        return new Envelope(subject: "{$what} · {$this->meeting['project']}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.meeting-link', with: ['meeting' => $this->meeting]);
    }
}