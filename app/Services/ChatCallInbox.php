<?php

namespace App\Services;

use App\Events\ChatCallWaiting;
use Illuminate\Support\Facades\Cache;

/**
 * What each user's browser still has to hear about calls: `started` (rings) and `signal` (ChatCallController).
 * Kept in the cache for a short while and fetched with ordinary requests (resources/js/hooks/useCallEvents.js), so
 * calls also work where no websocket server runs, as on shared hosting. With Reverb running, it tells the browsers to
 * fetch at once. The events are numbered per user; every tab remembers the last number it got.
 */
class ChatCallInbox
{
    /** Longer than a background tab may take between two requests */
    private const SECONDS = 180;

    private const MOST = 200;

    public function __construct(private readonly RealtimeServer $realtime)
    {
    }

    /** @param  array<int>  $userIds */
    public function push(array $userIds, string $type, array $data): void
    {
        if ($userIds === []) {
            return;
        }
        foreach ($userIds as $userId) {
            Cache::add($this->counter($userId), 0);
            $number = (int) Cache::increment($this->counter($userId));
            Cache::put($this->key($userId, $number), ['id' => $number, 'type' => $type, 'data' => $data], self::SECONDS);
        }
        $this->realtime->send(new ChatCallWaiting(array_values($userIds)));
    }

    /** The number of the user's newest event */
    public function latest(int $userId): int
    {
        return (int) Cache::get($this->counter($userId), 0);
    }

    /** { cursor, events }: the events after number `$after`, the oldest first */
    public function after(int $userId, int $after): array
    {
        $latest = $this->latest($userId);
        // The cache was emptied: the numbers began again
        $from = max($after > $latest ? 0 : $after, $latest - self::MOST);
        if ($from >= $latest) {
            return ['cursor' => $latest, 'events' => []];
        }

        $keys = array_map(fn (int $number) => $this->key($userId, $number), range($from + 1, $latest));
        $events = Cache::many($keys);
        if (in_array(null, $events, true)) {
            // Too old, or numbered a moment ago and still being written
            usleep(150_000);
            $events = Cache::many($keys);
        }

        return ['cursor' => $latest, 'events' => array_values(array_filter($events))];
    }

    private function counter(int $userId): string
    {
        return "chat-call-inbox:{$userId}";
    }

    private function key(int $userId, int $number): string
    {
        return "chat-call-inbox:{$userId}:{$number}";
    }
}
