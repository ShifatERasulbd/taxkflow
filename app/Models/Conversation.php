<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A chat: `direct` between two people (one per pair: direct_key), or a named `group`. Only its participants
 * see it (scopeFor). See ChatController.
 */
class Conversation extends Model
{
    public const DIRECT = 'direct';

    public const GROUP = 'group';

    protected $fillable = ['type', 'name', 'direct_key', 'organization_id', 'created_by', 'last_message_at'];

    protected $casts = [
        'last_message_at' => 'datetime',
    ];

    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'conversation_participants')
            ->withPivot('last_read_message_id')
            ->withTimestamps();
    }

    public function participantRows(): HasMany
    {
        return $this->hasMany(ConversationParticipant::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class);
    }

    /** The chats the user takes part in */
    public function scopeFor(Builder $query, User $user): Builder
    {
        return $query->whereHas('participantRows', fn (Builder $q) => $q->where('user_id', $user->id));
    }

    public function isGroup(): bool
    {
        return $this->type === self::GROUP;
    }

    public function hasParticipant(User $user): bool
    {
        return $this->participantRows()->where('user_id', $user->id)->exists();
    }

    public static function directKey(int $a, int $b): string
    {
        return min($a, $b).':'.max($a, $b);
    }
}
