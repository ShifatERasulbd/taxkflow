<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One person's emoji on a chat message (one each: picking another replaces it, the same one again takes it off) */
class ChatMessageReaction extends Model
{
    /** The emojis people can react with */
    public const EMOJIS = ['👍', '❤️', '😂', '😮', '😢', '🙏', '🎉', '🔥'];

    protected $fillable = ['chat_message_id', 'user_id', 'emoji'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
