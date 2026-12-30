<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\User;
use App\Services\ChatCallInbox;
use App\Services\ChatCallService;
use App\Services\ChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Chat → audio and video calls. Starting one needs to be in the chat; everything after that needs to be in the call
 * (ChatCallService), as people added to it aren't in the chat.
 */
class ChatCallController extends Controller
{
    public function __construct(private readonly ChatCallService $calls, private readonly ChatCallInbox $inbox)
    {
    }

    /**
     * { cursor, events: [{ id, type: started|signal, data }] }: what came after `after`. A page that just opened has no
     * `after`: it gets the calls still ringing the user, and ice_servers for its connections.
     */
    public function events(Request $request): JsonResponse
    {
        $data = $request->validate(['after' => ['nullable', 'integer', 'min:0']]);
        $userId = (int) $request->user()->id;
        if (isset($data['after'])) {
            return response()->json($this->inbox->after($userId, (int) $data['after']));
        }

        $answer = $this->inbox->after($userId, 0);
        $answer['events'] = array_values(array_filter($answer['events'], function (array $event) use ($userId) {
            $call = $event['type'] === 'started'
                ? $this->calls->find($event['data']['room_name'], $event['data']['conversation_id'], $userId)
                : null;

            return $call !== null && ! $call['people'][$userId];
        }));

        return response()->json($answer + ['ice_servers' => config('chat.ice_servers', [])]);
    }

    /** { room_name, mode, people }: rings the other person */
    public function start(Request $request, Conversation $conversation): JsonResponse
    {
        $actor = $request->user();
        ChatController::ensureParticipant($actor, $conversation);
        $data = $request->validate(['mode' => ['required', 'string', 'in:audio,video']]);
        abort_if($conversation->isGroup(), 422, 'Calls can only be started in direct chats.');

        $userIds = $conversation->participants()->pluck('users.id')->map(fn ($id) => (int) $id)->all();
        $room = $this->calls->start($conversation->id, $data['mode'], $userIds);
        $people = $this->calls->people($this->calls->find($room, $conversation->id, $actor->id));
        $this->ring($actor, $conversation, $room, $data['mode'], $people, array_diff($userIds, [$actor->id]));

        return response()->json(['room_name' => $room, 'mode' => $data['mode'], 'people' => $people]);
    }

    /** { active, joined, people }: for a page that was reloaded during the call */
    public function status(Request $request, Conversation $conversation): JsonResponse
    {
        $data = $request->validate(['room_name' => ['required', 'string', 'max:200']]);
        $userId = (int) $request->user()->id;
        $call = $this->calls->find($data['room_name'], $conversation->id, $userId);

        return response()->json([
            'active' => $call !== null,
            'joined' => $call['people'][$userId] ?? false,
            'people' => $call ? $this->calls->people($call) : null,
        ]);
    }

    /** { user_ids }: adds people the user may chat with to the call, and rings them */
    public function addPeople(Request $request, Conversation $conversation): JsonResponse
    {
        $actor = $request->user();
        $data = $request->validate([
            'room_name' => ['required', 'string', 'max:200'],
            'user_ids' => ['required', 'array', 'min:1', 'max:'.ChatCallService::MAX_PEOPLE],
            'user_ids.*' => ['integer', 'distinct'],
        ]);
        $call = $this->calls->find($data['room_name'], $conversation->id, (int) $actor->id);
        abort_unless($call, 410, 'The call has ended.');
        abort_unless($actor->hasPermission('create-chat'), 403, "You don't have access to add people to calls.");

        $new = array_values(array_diff(array_map('intval', $data['user_ids']), array_keys($call['people'])));
        if ($new !== []) {
            $allowed = app(ChatService::class)->contacts($actor)->whereKey($new)->count();
            abort_unless($allowed === count($new), 422, 'You can only add people you can chat with.');

            $before = array_keys($call['people']);
            $call = $this->calls->add($data['room_name'], $new);
            abort_unless($call, 410, 'The call has ended.');
            $people = $this->calls->people($call);
            $this->ring($actor, $conversation, $data['room_name'], $call['mode'], $people, $new);
            $this->send(array_diff($before, [$actor->id]), $actor, $data['room_name'], 'people', ['people' => $people]);
        }

        return response()->json(['people' => $this->calls->people($call)]);
    }

    /**
     * `join` (the user's page is ready; also after a reload) and `end` (hung up or declined) go to everyone in the
     * call and to the user's other tabs, which stop ringing. The rest sets up the connection with one person, `to`.
     */
    public function signal(Request $request, Conversation $conversation): JsonResponse
    {
        $actor = $request->user();
        $data = $request->validate([
            'room_name' => ['required', 'string', 'max:200'],
            'signal' => ['required', 'string', 'in:join,offer,answer,ice,end'],
            'to' => ['nullable', 'integer', 'required_if:signal,offer,answer,ice'],
            'payload' => ['sometimes', 'array'],
        ]);
        $room = $data['room_name'];
        $signal = $data['signal'];
        $call = $this->calls->find($room, $conversation->id, (int) $actor->id);
        if (! $call) {
            abort_unless($signal === 'end', 410, 'The call has ended.');

            return response()->json(['ok' => true]);
        }

        if (isset($data['to'])) {
            // Nobody to send to if they just left
            if (isset($call['people'][(int) $data['to']])) {
                $this->send([(int) $data['to']], $actor, $room, $signal, $data['payload'] ?? []);
            }

            return response()->json(['ok' => true]);
        }

        $everyone = array_keys($call['people']);
        $call = $signal === 'join' ? $this->calls->join($room, (int) $actor->id) : $this->calls->leave($room, (int) $actor->id);
        if (! $call) {
            abort_unless($signal === 'end', 410, 'The call has ended.');

            return response()->json(['ok' => true]);
        }
        $people = $this->calls->people($call);
        $this->send($everyone, $actor, $room, $signal, ['people' => $people, 'ended' => $this->calls->isOver($call)]);

        return response()->json(['ok' => true, 'people' => $people]);
    }

    private function ring(User $caller, Conversation $conversation, string $room, string $mode, array $people, array $userIds): void
    {
        $this->inbox->push($userIds, 'started', [
            'conversation_id' => $conversation->id,
            'room_name' => $room,
            'mode' => $mode,
            'caller_id' => $caller->id,
            'caller_name' => $caller->name,
            'people' => $people,
        ]);
    }

    private function send(array $userIds, User $sender, string $room, string $signal, array $payload): void
    {
        $this->inbox->push($userIds, 'signal', [
            'room_name' => $room,
            'sender_id' => (int) $sender->id,
            'signal' => $signal,
            'payload' => $payload,
        ]);
    }
}
