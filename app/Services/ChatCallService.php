<?php

namespace App\Services;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Who is in each ongoing call. Kept in the cache by room name: { conversation_id, mode, rev, people: { id: joined } }.
 * A call starts in a direct chat; people added to it join only the call, never the chat. The sound and pictures go
 * straight between the browsers (resources/js/hooks/useChatCall.js); the server only passes on their signals.
 */
class ChatCallService
{
    /** Everyone sends to everyone else, so each person more costs every browser an upload */
    public const MAX_PEOPLE = 6;

    private const HOURS = 12;

    /** @param  array<int>  $userIds  everyone, the caller included */
    public function start(int $conversationId, string $mode, array $userIds): string
    {
        $room = 'taxkflow-chat-'.$conversationId.'-'.bin2hex(random_bytes(8));
        $this->put($room, [
            'conversation_id' => $conversationId,
            'mode' => $mode,
            'rev' => 1,
            'people' => array_fill_keys(array_map('intval', $userIds), false),
        ]);

        return $room;
    }

    /** The call, or null once it ended or when the user isn't in it */
    public function find(string $room, int $conversationId, int $userId): ?array
    {
        $call = Cache::get($this->key($room));

        return is_array($call) && $call['conversation_id'] === $conversationId && isset($call['people'][$userId]) ? $call : null;
    }

    /** @param  array<int>  $userIds */
    public function add(string $room, array $userIds): ?array
    {
        return $this->change($room, function (array $call) use ($userIds) {
            $call['people'] += array_fill_keys(array_map('intval', $userIds), false);
            abort_if(count($call['people']) > self::MAX_PEOPLE, 422, 'A call can have up to '.self::MAX_PEOPLE.' people.');

            return $call;
        });
    }

    public function join(string $room, int $userId): ?array
    {
        return $this->change($room, function (array $call) use ($userId) {
            if (isset($call['people'][$userId])) {
                $call['people'][$userId] = true;
            }

            return $call;
        });
    }

    /** Hanging up or declining. The call is over once fewer than two people are left. */
    public function leave(string $room, int $userId): ?array
    {
        return $this->change($room, function (array $call) use ($userId) {
            unset($call['people'][$userId]);

            return $call;
        });
    }

    public function isOver(array $call): bool
    {
        return count($call['people']) < 2;
    }

    /** For the browsers: { rev, list: [{ id, name, joined }] }; a higher rev is newer */
    public function people(array $call): array
    {
        $names = User::query()->whereKey(array_keys($call['people']))->pluck('name', 'id');

        return [
            'rev' => $call['rev'],
            'list' => collect($call['people'])
                ->map(fn (bool $joined, int $id) => ['id' => $id, 'name' => $names[$id] ?? 'Someone', 'joined' => $joined])
                ->values()
                ->all(),
        ];
    }

    /** One change at a time: people join and leave at the same moment */
    private function change(string $room, Closure $change): ?array
    {
        return Cache::lock($this->key($room).':lock', 10)->block(5, function () use ($room, $change) {
            $call = Cache::get($this->key($room));
            if (! is_array($call)) {
                return null;
            }

            $call = $change($call);
            $call['rev']++;
            $this->isOver($call) ? Cache::forget($this->key($room)) : $this->put($room, $call);

            return $call;
        });
    }

    private function put(string $room, array $call): void
    {
        Cache::put($this->key($room), $call, now()->addHours(self::HOURS));
    }

    private function key(string $room): string
    {
        return 'chat-call:'.$room;
    }
}
