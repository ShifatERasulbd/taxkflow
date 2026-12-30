<?php

namespace App\Jobs;

use App\Jobs\Concerns\DeliversMail;
use App\Mail\AccountUpdated;
use App\Models\User;
use App\Services\AccountUpdatedEmail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Emails one person what changed on their account (queued by AccountUpdatedEmail). Never give it a password: jobs are stored. */
class EmailAccountUpdated implements ShouldQueue
{
    use DeliversMail, Queueable;

    /** Never run twice, so nobody gets the same mail twice; the second try is in deliver() */
    public int $tries = 1;

    /** @param array<string, string> $changes label => "old → new" */
    public function __construct(
        public readonly int $userId,
        public readonly array $changes,
        public readonly ?int $changedById,
        public readonly string $signInUrl,
    ) {}

    public function handle(AccountUpdatedEmail $accounts): void
    {
        $user = User::find($this->userId);
        if (! $user?->email) {
            return;
        }

        $mail = new AccountUpdated($user, $this->changes, $accounts->details($user), User::find($this->changedById), $this->signInUrl);
        $this->deliver($mail, $user, ['mail' => 'account updated']);
    }
}
