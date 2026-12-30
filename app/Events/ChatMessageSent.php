<?php

namespace App\Events;

use App\Models\ChatMessage;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ChatMessageSent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public readonly ChatMessage $message)
    {
    }

    public function broadcastOn(): array
    {
        $this->message->loadMissing('conversation.participants');
        $recipientIds = $this->message->conversation->participants
            ->pluck('id')
            ->reject(fn ($id) => (int) $id === (int) $this->message->user_id)
            ->unique()
            ->values();

        return $recipientIds
            ->map(fn ($id) => new PrivateChannel('App.Models.User.'.(int) $id))
            ->all();
    }

    public function broadcastAs(): string
    {
        return 'chat.message.sent';
    }

    public function broadcastWith(): array
    {
        return [
            'id' => $this->message->id,
            'conversation_id' => $this->message->conversation_id,
            'sender_id' => $this->message->user_id,
        ];
    }
}
