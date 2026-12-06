<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class InventoryTransferNotification extends Notification
{
    use Queueable;

    public function __construct(
        protected string $title,
        protected string $content,
        protected ?string $link = null,
        protected ?int $modelId = null,
    ) {}

    /**
     * @return array<int, class-string>
     */
    public function via(object $notifiable): array
    {
        return [DatabaseChannel::class];
    }

    /**
     * @return array{title: string, content: string, link: string|null, page: string, model: string, model_id: int|null}
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => $this->title,
            'content' => $this->content,
            'link' => $this->link,
            'page' => 'InventoryTransfer',
            'model' => 'InventoryTransfer',
            'model_id' => $this->modelId,
        ];
    }
}
