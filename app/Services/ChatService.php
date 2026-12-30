<?php

namespace App\Services;

use App\Models\ChatAttachment;
use App\Models\ChatMessage;
use App\Models\ChatMessageReaction;
use App\Models\Conversation;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Chat: who may chat with whom, the chat list with unread counts, and the JSON the Chat page reads.
 *
 * A company's people chat with their own company's people; people outside every company with each other;
 * a super admin with anyone. Only people who can use Chat (Roles → Chat → Use Chat) can be picked.
 * Someone a super admin starts a chat with can answer in it.
 */
class ChatService
{
    public function __construct(private readonly OnlineTimeTracker $tracker)
    {
    }

    /** The people the user may start a chat with or add to a group: of their company, and able to use Chat */
    public function contacts(User $user): Builder
    {
        return User::query()
            ->whereKeyNot($user->id)
            ->when(! $user->isSuperAdmin(), fn (Builder $q) => $user->organization_id
                ? $q->where('organization_id', $user->organization_id)
                : $q->whereNull('organization_id'))
            ->where(fn (Builder $q) => $this->canUseChat($q));
    }

    /** Holds read-chat through a role or directly, or is a super admin (who has every permission) */
    private function canUseChat(Builder $users): Builder
    {
        return $users
            ->whereHas('roles', fn (Builder $role) => $role->where(fn (Builder $r) => $r
                ->where('slug', Role::SUPER_ADMIN)
                ->orWhereHas('permissions', fn (Builder $p) => $p->where('slug', 'read-chat'))))
            ->orWhereHas('directPermissions', fn (Builder $p) => $p->where('slug', 'read-chat'));
    }

    public function isContact(User $user, int $otherId): bool
    {
        return $this->contacts($user)->whereKey($otherId)->exists();
    }

    /** The user's chats, the latest activity first, each with its last message and unread count */
    public function conversationsFor(User $user): Collection
    {
        $conversations = $this->withListColumns(Conversation::query(), $user)
            ->orderByRaw('coalesce(conversations.last_message_at, conversations.created_at) desc')
            ->get();

        return $this->presentMany($conversations, $user);
    }

    /** One chat as the list shows it */
    public function conversationFor(Conversation $conversation, User $user): array
    {
        $row = $this->withListColumns(Conversation::query()->whereKey($conversation->id), $user)->firstOrFail();

        return $this->presentMany(collect([$row]), $user)->first();
    }

    /** { total: unread messages, conversations: chats with any, last_incoming_id: the newest message someone else wrote (read or not), 0 = none } */
    public function unread(User $user): array
    {
        $counts = $this->withListColumns(Conversation::query(), $user)->get()->pluck('unread_count')->map(fn ($n) => (int) $n);

        return [
            'total' => $counts->sum(),
            'conversations' => $counts->filter()->count(),
            // The page plays its sound when this goes up
            'last_incoming_id' => (int) ChatMessage::query()
                ->whereIn('conversation_id', DB::table('conversation_participants')->select('conversation_id')->where('user_id', $user->id))
                ->where('kind', ChatMessage::TEXT)
                ->where('user_id', '!=', $user->id)
                ->max('id'),
        ];
    }

    /**
     * A message as the Chat page reads it. `attachments`: [{ id, name, mime, size, is_image, width, height, url,
     * download_url }]; `reactions`: [{ emoji, count, mine, users }]; `reply_to`: a short quote of the message it
     * answers. A deleted message keeps none of them.
     */
    public function presentMessage(ChatMessage $message, User $viewer): array
    {
        $message->loadMissing(ChatMessage::presentRelations());
        $deleted = $message->trashed();

        return [
            'id' => $message->id,
            'conversation_id' => $message->conversation_id,
            'kind' => $message->kind,
            'body' => $deleted ? null : $message->body,
            'deleted' => $deleted,
            'edited' => $message->edited_at !== null && ! $deleted,
            'sender' => $message->sender ? ['id' => $message->sender->id, 'name' => $message->sender->name] : null,
            'mine' => $message->user_id !== null && (int) $message->user_id === (int) $viewer->id,
            'reply_to' => $deleted ? null : $this->presentQuote($message->replyTo),
            'attachments' => $deleted ? [] : $message->attachments->map(fn (ChatAttachment $a) => $this->presentAttachment($a))->values()->all(),
            'reactions' => $deleted ? [] : $this->presentReactions($message->reactions, $viewer),
            'created_at' => $message->created_at?->toIso8601String(),
            'updated_at' => $message->updated_at?->toIso8601String(),
        ];
    }

    public function presentAttachment(ChatAttachment $attachment): array
    {
        return [
            'id' => $attachment->id,
            'name' => $attachment->original_name,
            'mime' => $attachment->mime,
            'size' => $attachment->size,
            'is_image' => $attachment->isImage(),
            'width' => $attachment->width,
            'height' => $attachment->height,
            // Only the chat's participants get the file (ChatAttachmentController)
            'url' => "/api/chat/attachments/{$attachment->id}",
            'download_url' => "/api/chat/attachments/{$attachment->id}?download=1",
        ];
    }

    /** The answered message, shortened: { id, sender, sender_id, body, deleted, attachment: { image, name, count } } */
    private function presentQuote(?ChatMessage $quoted): ?array
    {
        if (! $quoted) {
            return null;
        }

        $deleted = $quoted->trashed();
        $first = $deleted ? null : $quoted->attachments->first();

        return [
            'id' => $quoted->id,
            'sender' => $quoted->sender?->name ?? 'Deleted user',
            'sender_id' => $quoted->user_id,
            'body' => $deleted ? null : Str::limit((string) $quoted->body, 160),
            'deleted' => $deleted,
            'attachment' => $first ? [
                'image' => $first->isImage(),
                'name' => $first->original_name,
                'count' => $quoted->attachments->count(),
            ] : null,
        ];
    }

    /** One entry per emoji, in the order they were first used */
    private function presentReactions(Collection $reactions, User $viewer): array
    {
        return $reactions->groupBy('emoji')->map(fn (Collection $group, string $emoji) => [
            'emoji' => $emoji,
            'count' => $group->count(),
            'mine' => $group->contains(fn (ChatMessageReaction $r) => (int) $r->user_id === (int) $viewer->id),
            'users' => $group->map(fn (ChatMessageReaction $r) => $r->user?->name ?? 'Deleted user')->values()->all(),
        ])->values()->all();
    }

    /** A system line in a group ("Shifat added Tanvie"); it moves the chat up the list like any message */
    public function systemMessage(Conversation $conversation, User $actor, string $body): ChatMessage
    {
        $message = $conversation->messages()->create(['user_id' => $actor->id, 'kind' => ChatMessage::SYSTEM, 'body' => $body]);
        $conversation->forceFill(['last_message_at' => $message->created_at])->save();
        $this->markRead($conversation, $actor, $message->id);

        return $message;
    }

    /** The user has read up to $messageId (never moves back) */
    public function markRead(Conversation $conversation, User $user, int $messageId): void
    {
        $conversation->participantRows()
            ->where('user_id', $user->id)
            ->where(fn ($q) => $q->whereNull('last_read_message_id')->orWhere('last_read_message_id', '<', $messageId))
            ->update(['last_read_message_id' => $messageId, 'updated_at' => now()]);
    }

    /** [{ id, name, email, online, last_read_message_id }] of a chat's people */
    public function participants(Conversation $conversation, ?array $online = null): array
    {
        $conversation->loadMissing('participants:id,name,email');
        $online ??= $this->tracker->onlineAmong($conversation->participants->pluck('id')->all());

        return $conversation->participants->map(fn (User $u) => [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'online' => in_array($u->id, $online, true),
            'last_read_message_id' => $u->pivot?->last_read_message_id !== null ? (int) $u->pivot->last_read_message_id : null,
        ])->values()->all();
    }

    /** The user's own participant row, the chat's last message id and their unread count */
    private function withListColumns(Builder $query, User $user): Builder
    {
        return $query
            ->join('conversation_participants as mine', fn ($join) => $join
                ->on('mine.conversation_id', '=', 'conversations.id')
                ->where('mine.user_id', '=', $user->id))
            ->select('conversations.*')
            ->selectSub(
                DB::table('chat_messages')->select('id')->whereColumn('chat_messages.conversation_id', 'conversations.id')->orderByDesc('id')->limit(1),
                'last_message_id'
            )
            ->selectSub(
                DB::table('chat_messages')
                    ->selectRaw('count(*)')
                    ->whereColumn('chat_messages.conversation_id', 'conversations.id')
                    ->whereRaw('chat_messages.id > coalesce(mine.last_read_message_id, 0)')
                    ->whereNull('chat_messages.deleted_at')
                    ->where(fn ($q) => $q->whereNull('chat_messages.user_id')->orWhere('chat_messages.user_id', '!=', $user->id)),
                'unread_count'
            )
            ->with('participants:id,name,email');
    }

    private function presentMany(Collection $conversations, User $user): Collection
    {
        $online = $this->tracker->onlineAmong(
            $conversations->flatMap(fn (Conversation $c) => $c->participants->pluck('id'))->unique()->values()->all()
        );
        $lastMessages = ChatMessage::withTrashed()
            ->with(ChatMessage::presentRelations())
            ->whereIn('id', $conversations->pluck('last_message_id')->filter()->all())
            ->get()
            ->keyBy('id');

        return $conversations->map(function (Conversation $c) use ($user, $online, $lastMessages) {
            $others = $c->participants->reject(fn (User $u) => $u->id === $user->id)->values();
            $other = $c->isGroup() ? null : $others->first();
            $last = $c->last_message_id ? $lastMessages->get($c->last_message_id) : null;

            return [
                'id' => $c->id,
                'type' => $c->type,
                'name' => $c->isGroup()
                    ? ($c->name ?: ($others->pluck('name')->take(3)->implode(', ') ?: 'Group'))
                    : ($other?->name ?? 'Deleted user'),
                'custom_name' => $c->name,
                'created_by' => $c->created_by,
                'other' => $other ? [
                    'id' => $other->id,
                    'name' => $other->name,
                    'email' => $other->email,
                    'online' => in_array($other->id, $online, true),
                ] : null,
                'participants' => $this->participants($c, $online),
                'last_message' => $last ? $this->presentMessage($last, $user) : null,
                'unread_count' => (int) ($c->unread_count ?? 0),
                'last_message_at' => ($c->last_message_at ?? $c->created_at)?->toIso8601String(),
            ];
        })->values();
    }
}
