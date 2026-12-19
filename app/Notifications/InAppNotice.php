<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * One in-app notification: a title, a short line, the page it opens and its kind (for the
 * icon). Saved to the notifications table only; emails are sent separately.
 */
class InAppNotice extends Notification
{
    public function __construct(
        public string $title,
        public ?string $body,
        public ?string $url,
        public string $kind,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{title: string, body: string|null, url: string|null, kind: string} */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title,
            'body' => $this->body,
            'url' => $this->url,
            'kind' => $this->kind,
        ];
    }
}
