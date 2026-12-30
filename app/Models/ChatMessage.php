<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One chat message. kind "system": a group event written by the app ("Shifat added Tanvie").
 * Deleting keeps the row (soft delete), so the others see "This message was deleted".
 */
class ChatMessage extends Model
{
    use SoftDeletes;

    public const TEXT = 'text';

    public const SYSTEM = 'system';

    public const MAX_LENGTH = 5000;

    protected $fillable = ['conversation_id', 'user_id', 'kind', 'reply_to_id', 'body', 'edited_at'];

    protected $casts = [
        'edited_at' => 'datetime',
    ];

    /** What every message in a list needs, so presenting them asks no more queries (ChatService::presentMessage) */
    public static function presentRelations(): array
    {
        return [
            'sender:id,name',
            'attachments',
            'reactions.user:id,name',
            'replyTo' => fn ($q) => $q->withTrashed()->with(['sender:id,name', 'attachments:id,chat_message_id,mime,original_name']),
        ];
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ChatAttachment::class)->orderBy('id');
    }

    public function reactions(): HasMany
    {
        return $this->hasMany(ChatMessageReaction::class)->orderBy('id');
    }

    /** The earlier message this one answers */
    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_id');
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }
}
