<?php

namespace App\Http\Controllers;

use App\Models\ChatAttachment;
use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Models\User;
use App\Services\ChatCallInbox;
use App\Services\ChatService;
use App\Services\OnlineTimeTracker;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Chat → the chats: the list, starting a direct chat or a group, renaming a group and who's in it.
 * Only a chat's participants see it (anyone else gets a 404). Who may chat with whom: ChatService::contacts.
 * The messages are ChatMessageController's. Access comes from Roles → Chat: the routes need read-chat (Use Chat);
 * a direct chat also create-chat (Start Chats), and making, renaming and adding to groups group-chat (Create Groups).
 * Leaving a group needs only Use Chat.
 */
class ChatController extends Controller
{
    public function __construct(private readonly ChatService $chat)
    {
    }

    /** People the user may start a chat with: [{ id, name, email, department, online }] */
    public function contacts(Request $request, OnlineTimeTracker $tracker): JsonResponse
    {
        $people = $this->chat->contacts($request->user())
            ->with('department:id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'department_id']);
        $online = $tracker->onlineAmong($people->pluck('id')->all());

        return response()->json($people->map(fn (User $u) => [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'department' => $u->department?->name,
            'online' => in_array($u->id, $online, true),
        ])->values());
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->chat->conversationsFor($request->user()));
    }

    /** The sidebar's badge: { total, conversations }, and call_cursor: whether there's news about calls (ChatCallInbox) */
    public function unread(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json($this->chat->unread($user) + ['call_cursor' => app(ChatCallInbox::class)->latest((int) $user->id)]);
    }

    /**
     * { user_ids: [one id] } opens the direct chat with that person (made the first time);
     * { user_ids: [...], name } makes a group.
     */
    public function store(Request $request): JsonResponse
    {
        $actor = $request->user();
        $data = $request->validate([
            'user_ids' => ['required', 'array', 'min:1', 'max:100'],
            'user_ids.*' => ['integer', 'distinct', $this->contactRule($actor)],
            'name' => ['nullable', 'string', 'max:100'],
        ]);
        $userIds = array_values(array_diff(array_map('intval', $data['user_ids']), [$actor->id]));
        $name = trim((string) ($data['name'] ?? ''));

        if (count($userIds) === 1 && $name === '') {
            abort_unless($actor->hasPermission('create-chat'), 403, "You don't have access to start chats.");
            $conversation = $this->openDirect($actor, $userIds[0]);

            return response()->json($this->chat->conversationFor($conversation, $actor), $conversation->wasRecentlyCreated ? 201 : 200);
        }

        abort_unless($actor->hasPermission('group-chat'), 403, "You don't have access to create groups.");
        abort_if($userIds === [], 422, 'Pick at least one other person.');

        $conversation = DB::transaction(function () use ($actor, $userIds, $name) {
            $conversation = Conversation::query()->create([
                'type' => Conversation::GROUP,
                'name' => $name !== '' ? $name : null,
                'organization_id' => $actor->organization_id,
                'created_by' => $actor->id,
            ]);
            $conversation->participants()->attach([$actor->id, ...$userIds]);
            $this->chat->systemMessage($conversation, $actor, "{$actor->name} created the group");

            return $conversation;
        });

        return response()->json($this->chat->conversationFor($conversation, $actor), 201);
    }

    public function show(Request $request, Conversation $conversation): JsonResponse
    {
        $this->ensureParticipant($request->user(), $conversation);

        return response()->json($this->chat->conversationFor($conversation, $request->user()));
    }

    /** Rename a group (any member with Create Groups) */
    public function update(Request $request, Conversation $conversation): JsonResponse
    {
        $actor = $request->user();
        $this->ensureGroup($actor, $conversation);
        $this->ensureCanManageGroups($actor);
        $name = trim($request->validate(['name' => ['required', 'string', 'max:100']])['name']);

        if ($name !== $conversation->name) {
            $conversation->update(['name' => $name]);
            $this->chat->systemMessage($conversation, $actor, "{$actor->name} renamed the group to \"{$name}\"");
        }

        return response()->json($this->chat->conversationFor($conversation, $actor));
    }

    /** Add people to a group (any member with Create Groups, from their own contacts) */
    public function addParticipants(Request $request, Conversation $conversation): JsonResponse
    {
        $actor = $request->user();
        $this->ensureGroup($actor, $conversation);
        $this->ensureCanManageGroups($actor);
        $data = $request->validate([
            'user_ids' => ['required', 'array', 'min:1', 'max:100'],
            'user_ids.*' => ['integer', 'distinct', $this->contactRule($actor)],
        ]);

        $existing = $conversation->participantRows()->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        $added = User::query()->whereKey(array_diff(array_map('intval', $data['user_ids']), $existing))->orderBy('name')->get(['id', 'name']);

        if ($added->isNotEmpty()) {
            DB::transaction(function () use ($conversation, $actor, $added) {
                $conversation->participants()->attach($added->pluck('id')->all());
                $this->chat->systemMessage($conversation, $actor, "{$actor->name} added {$added->pluck('name')->implode(', ')}");
            });
        }

        return response()->json($this->chat->conversationFor($conversation, $actor));
    }

    /** Leave a group (anyone), or take someone out of it (the one who made it, or a super admin) */
    public function removeParticipant(Request $request, Conversation $conversation, User $user): JsonResponse
    {
        $actor = $request->user();
        $this->ensureGroup($actor, $conversation);
        $leaving = $user->is($actor);

        abort_unless(
            $leaving || $actor->isSuperAdmin() || (int) $conversation->created_by === (int) $actor->id,
            403,
            'Only the person who made this group can take people out of it.'
        );
        abort_unless($conversation->hasParticipant($user), 404);

        DB::transaction(function () use ($conversation, $actor, $user, $leaving) {
            $conversation->participants()->detach($user->id);

            if (! $conversation->participantRows()->exists()) {
                // Nobody left: the chat goes, and its files with it
                $paths = ChatAttachment::query()
                    ->whereIn('chat_message_id', ChatMessage::withTrashed()->where('conversation_id', $conversation->id)->select('id'))
                    ->get(['disk', 'path']);
                $conversation->delete();
                DB::afterCommit(fn () => $paths->each(fn (ChatAttachment $a) => Storage::disk($a->disk)->delete($a->path)));

                return;
            }

            $this->chat->systemMessage($conversation, $actor, $leaving ? "{$actor->name} left the group" : "{$actor->name} removed {$user->name}");
        });

        return $leaving
            ? response()->json(['message' => 'You left the group.'])
            : response()->json($this->chat->conversationFor($conversation, $actor));
    }

    /** The one direct chat of the pair, made the first time (two tabs at once still make only one) */
    private function openDirect(User $actor, int $otherId): Conversation
    {
        return DB::transaction(function () use ($actor, $otherId) {
            $conversation = Conversation::query()->createOrFirst(
                ['direct_key' => Conversation::directKey($actor->id, $otherId)],
                ['type' => Conversation::DIRECT, 'organization_id' => $actor->organization_id, 'created_by' => $actor->id],
            );

            if ($conversation->wasRecentlyCreated) {
                $conversation->participants()->attach([$actor->id, $otherId]);
            }

            return $conversation;
        });
    }

    private function contactRule(User $actor): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($actor): void {
            if ((int) $value !== (int) $actor->id && ! $this->chat->isContact($actor, (int) $value)) {
                $fail('You can only chat with people of your own company who have access to Chat.');
            }
        };
    }

    /** Someone else's chat is a 404, so ids can't be probed */
    public static function ensureParticipant(User $user, Conversation $conversation): void
    {
        abort_unless($conversation->hasParticipant($user), 404);
    }

    private function ensureCanManageGroups(User $user): void
    {
        abort_unless($user->hasPermission('group-chat'), 403, "You don't have access to change groups.");
    }

    private function ensureGroup(User $user, Conversation $conversation): void
    {
        self::ensureParticipant($user, $conversation);
        abort_unless($conversation->isGroup(), 422, 'This is a direct chat. Start a group to talk with more people.');
    }
}
