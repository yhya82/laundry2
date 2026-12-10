<?php

namespace App\Events;

use App\Models\Notification;
use App\Models\User;
use App\Support\NotificationPresenter;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class NotificationCreated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public int $userId;

    public int $notificationId;

    public string $title;

    public string $body;

    /** @var array{kind: string, url: ?string, open: ?string} */
    public array $details;

    public function __construct(Notification $notification)
    {
        $this->userId = $notification->user_id;
        $this->notificationId = $notification->id;
        $this->title = $notification->title;
        $this->body = $notification->body;
        // Kind (bell icon) and link, worked out for the person it's sent to.
        $this->details = NotificationPresenter::details(collect([$notification]), User::find($this->userId))[$notification->id];
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel('notifications.'.$this->userId)];
    }

    public function broadcastAs(): string
    {
        return 'notification.created';
    }

    public function broadcastWith(): array
    {
        return [
            'id' => $this->notificationId,
            'title' => $this->title,
            'body' => $this->body,
            'kind' => $this->details['kind'],
            'url' => $this->details['url'],
        ];
    }
}
