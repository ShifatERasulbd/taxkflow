<?php

namespace App\Services;

use App\Jobs\EmailAccountUpdated;
use App\Mail\AccountUpdated;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Emails people their updated access when their account changes: name, email, password, company, department, roles or
 * the pages they can open, whoever changed it (an admin, a super admin or themselves).
 *
 * Take snapshots() of everyone a change may touch before saving it, and call queueChanges() once it is saved, outside
 * any transaction: only those whose account really changed get a mail. sendPassword() is for a new password.
 * A mail problem never undoes the change.
 */
class AccountUpdatedEmail
{
    public function __construct(private readonly MailWorker $worker) {}

    /**
     * Each person's account as label => [key, text]; the key tells whether it changed, so renaming a role or a
     * department isn't a change to the people in it.
     *
     * @param iterable<int|string|null> $userIds
     * @return array<int, array<string, array{0: mixed, 1: string}>>
     */
    public function snapshots(iterable $userIds): array
    {
        return User::query()
            ->with(['organization', 'department:id,name', 'roles.permissions:id,slug', 'directPermissions:id,slug'])
            ->findMany(collect($userIds)->filter()->unique()->values()->all())
            ->mapWithKeys(fn (User $user) => [$user->id => self::describe($user)])
            ->all();
    }

    /** Queues a mail for everyone in $before whose account is different now. */
    public function queueChanges(array $before, User $changedBy, bool $passwordChanged = false): void
    {
        try {
            $queued = false;
            foreach ($this->snapshots(array_keys($before)) as $userId => $now) {
                $changes = self::changes($before[$userId], $now) + ($passwordChanged ? ['Password' => 'Changed'] : []);
                if ($changes !== []) {
                    // The address this request came in on, as the worker has no request to take it from
                    EmailAccountUpdated::dispatch($userId, $changes, $changedBy->id, route('login'))->onQueue(MailWorker::QUEUE);
                    $queued = true;
                }
            }

            if ($queued) {
                $this->worker->start();
            }
        } catch (Throwable $e) {
            Log::warning('Could not queue the updated-account emails.', ['error' => $e->getMessage()]);
        }
    }

    /**
     * The new password someone else gave this person, with whatever else changed. Sent straight away, never queued: a
     * queued mail would keep the plain password in the database. false = it couldn't be sent.
     */
    public function sendPassword(User $user, array $before, string $password, User $changedBy): bool
    {
        try {
            $user = User::query()->findOrFail($user->id);
            $now = $this->snapshots([$user->id])[$user->id];
            $changes = self::changes($before[$user->id] ?? $now, $now) + ['Password' => 'Changed'];

            $sent = AccountEmail::deliver($user, new AccountUpdated($user, $changes, self::texts($now), $changedBy, route('login'), $password));
            Log::info('Handed a new password to the mail server.', [
                'user_id' => $user->id,
                'server_reply' => AccountEmail::serverReply((string) $sent?->getDebug()),
            ]);

            return true;
        } catch (Throwable $e) {
            Log::warning('Could not email a new password.', ['user_id' => $user->id, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /** The account as it is now: label => text */
    public function details(User $user): array
    {
        return self::texts($this->snapshots([$user->id])[$user->id] ?? []);
    }

    /** Page access is left out: the mail only says when it changed */
    private static function texts(array $snapshot): array
    {
        unset($snapshot['Page access']);

        return array_map(fn (array $entry) => $entry[1], $snapshot);
    }

    /** What changed, as label => "old → new" */
    private static function changes(array $before, array $now): array
    {
        $changes = [];
        foreach ($now as $label => [$key, $text]) {
            if ($before[$label][0] !== $key) {
                $changes[$label] = $label === 'Page access' ? 'Updated' : "{$before[$label][1]} → {$text}";
            }
        }

        return $changes;
    }

    private static function describe(User $user): array
    {
        $roles = $user->roles->sortBy('id');
        $location = implode(', ', array_filter([$user->city, $user->state, $user->country_code]));
        $slugs = $user->isSuperAdmin() ? ['*'] : array_values(array_intersect(array_keys(Permission::pageSlugs()), $user->permission_slugs));
        $owner = $user->ownsOrganization();

        return [
            'Name' => [$user->name, $user->name],
            'Username / Email' => [$user->email, $user->email],
            'Company' => [$user->organization_id, $user->organization?->name ?? 'None'],
            'Company owner' => [$owner, $owner ? 'Yes' : 'No'],
            'Department' => [$user->department_id, $user->department?->name ?? 'None'],
            'Roles' => [$roles->modelKeys(), $roles->pluck('name')->implode(', ') ?: 'None'],
            'Location' => [$location, $location ?: 'None'],
            'Page access' => [$slugs, ''],
        ];
    }
}
