<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The work order emailed to the Fabrication or Installation Head: the project, the stage's
 * activity and dates, and the link to the project files, with the work order PDF and the
 * Project Manager's instructions file attached (App\Services\WorkOrders).
 */
class WorkOrderMail extends Mailable
{
    use Queueable;

    /**
     * @param  array<string, mixed>  $order
     * @param  list<array{path: string, name: string}>  $files  stored files to attach
     */
    public function __construct(public array $order, public array $files = []) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Work order {$this->order['code']} · {$this->order['phase']} · {$this->order['title']}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.work-order', with: ['order' => $this->order]);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return array_map(fn (array $f) => Attachment::fromStorage($f['path'])->as($f['name']), $this->files);
    }
}
