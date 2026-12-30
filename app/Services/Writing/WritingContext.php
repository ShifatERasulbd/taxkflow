<?php

namespace App\Services\Writing;

use Illuminate\Support\Carbon;

/** Who a message is from and for: the open chat's people, so the text greets and signs off properly */
final class WritingContext
{
    /**
     * @param  bool  $group  a group chat (greets "team", asks "everyone")
     * @param  ?string  $recipient  the other person's first name in a direct chat
     * @param  string  $sender  the writer's full name, for the sign-off
     * @param  ?string  $department  the writer's department ("I am Anik from the Design team")
     * @param  list<string>  $people  the first names of the chat's other members, to spot them in a topic
     * @param  ?string  $groupName  a group chat's name
     */
    public function __construct(
        public readonly bool $group,
        public readonly ?string $recipient,
        public readonly string $sender,
        public readonly ?string $department = null,
        public readonly array $people = [],
        public readonly ?Carbon $now = null,
        public readonly ?string $groupName = null,
    ) {
    }

    /** "Anik Rahman" → "Anik"; an account named for its role ("Super Admin") keeps its whole name */
    public function senderFirst(): string
    {
        if (preg_match('/^(?:super\s*)?(?:admin|administrator)$/iu', trim($this->sender))) {
            return $this->sender;
        }

        return preg_split('/\s+/u', trim($this->sender))[0] ?: $this->sender;
    }

    public function now(): Carbon
    {
        return $this->now?->copy() ?? Carbon::now();
    }
}
