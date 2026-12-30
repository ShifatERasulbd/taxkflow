<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/** Tells the users' browsers to fetch their call events now (ChatCallInbox) */
class ChatCallWaiting implements ShouldBroadcastNow
{
    /** @param  array<int>  $userIds */
    public function __construct(public readonly array $userIds)
    {
    }

    public function broadcastOn(): array
    {
        return array_map(fn (int $id) => new PrivateChannel('App.Models.User.'.$id), $this->userIds);
    }

    public function broadcastAs(): string
    {
        return 'chat.call.waiting';
    }

    public function broadcastWith(): array
    {
        return [];
    }
}
