<?php

use App\Models\ApiKey;
use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('api-key:generate {email} {name=Timeless Canada Key} {--warehouse=4}', function (string $email, string $name): int {
    $user = User::query()->where('email', $email)->first();

    if (! $user) {
        $this->error('USER_NOT_FOUND');
        return self::FAILURE;
    }

    $warehouseId = (int) $this->option('warehouse');

    if ($warehouseId <= 0) {
        $this->error('INVALID_WAREHOUSE_ID');
        return self::FAILURE;
    }

    $abilities = ['stocks:read', 'warehouse:'.$warehouseId];
    $token = $user->createToken($name, $abilities);

    $plainTextToken = $token->plainTextToken;
    $apiKeyLength = strlen($plainTextToken);
    $prefixLength = min(8, $apiKeyLength);
    $suffixLength = min(4, $apiKeyLength);
    $keyPreview = substr($plainTextToken, 0, $prefixLength)
        .str_repeat('*', max(0, $apiKeyLength - ($prefixLength + $suffixLength)))
        .substr($plainTextToken, -$suffixLength);

    $apiKey = ApiKey::query()->create([
        'sanctum_token_id' => $token->accessToken->id,
        'user_id' => $user->id,
        'created_by' => null,
        'name' => $token->accessToken->name,
        'abilities' => $token->accessToken->abilities,
        'warehouse_ids' => [$warehouseId],
        'key_preview' => $keyPreview,
        'api_key_encrypted' => Crypt::encryptString($plainTextToken),
        'last_used_at' => $token->accessToken->last_used_at,
        'expires_at' => $token->accessToken->expires_at,
        'is_active' => true,
    ]);

    $this->line($plainTextToken);
    $this->info('api_keys.id='.$apiKey->id);

    return self::SUCCESS;
})->purpose('Generate API key for a user with warehouse stock scope');

Artisan::command('remote-orders:sync {--since=} {--limit=100}', function (): int {
    $since = $this->option('since');
    $limit = (int) $this->option('limit');

    $result = app(\App\Services\RemoteOrderSyncService::class)->syncRecent(
        $since !== null ? (int) $since : null,
        $limit
    );

    $this->info('Remote orders synced: '.$result['synced_count']);
    $this->line('Latest remote id: '.$result['latest_remote_id']);

    return self::SUCCESS;
})->purpose('Sync remote 1971co orders into local remote_orders table');

Schedule::command('remote-orders:sync --limit=100')
    ->everyMinute()
    ->withoutOverlapping();

Artisan::command('remote-orders:sync-shipping-status {--limit=50}', function (): int {
    $result = app(\App\Services\RemoteOrderShippingStatusService::class)->syncDue((int) $this->option('limit'));

    $this->info('Shipping statuses checked: '.$result['checked']);
    $this->line('Orders moved to shipped/delivered/cancelled: '.$result['updated']);
    $this->line('Failed: '.$result['failed']);

    return self::SUCCESS;
})->purpose('Fetch Veeqo order and shipping status for open remote orders placed in Veeqo');

Schedule::command('remote-orders:sync-shipping-status --limit=50')
    ->everyTenMinutes()
    ->withoutOverlapping();

Artisan::command('amazon-orders:sync {--limit=100}', function (): int {
    $result = app(\App\Services\AmazonOrderSyncService::class)->syncRecent((int) $this->option('limit'));

    if (($result['skipped'] ?? false) === true) {
        $this->comment((string) ($result['message'] ?? 'Amazon order sync skipped.'));
    } else {
        $this->info('Amazon orders synced: '.$result['synced_count']);
        $this->line('Latest remote id: '.$result['latest_remote_id']);
    }

    return self::SUCCESS;
})->purpose('Sync Amazon orders into local remote_orders table');

Schedule::command('amazon-orders:sync --limit=100')
    ->everyMinute()
    ->withoutOverlapping();

Artisan::command('return-requests:sync {--source=1971co} {--since=} {--limit=100}', function (): int {
    $since = $this->option('since');
    $limit = (int) $this->option('limit');

    $result = app(\App\Services\ReturnRequestSyncService::class)->syncRecent(
        $since !== null ? (int) $since : null,
        $limit,
        (string) $this->option('source')
    );

    $this->info('Return requests synced: '.$result['synced_count']);
    $this->line('Latest remote id: '.$result['latest_remote_id']);

    return self::SUCCESS;
})->purpose('Sync 1971co (or --source=viveren) return requests into local return_requests table');

Schedule::command('return-requests:sync --limit=100')
    ->everyMinute()
    ->withoutOverlapping();

// Viveren's feed is re-walked from the start on each sync (see ReturnRequest::SOURCES), so run it less often.
Schedule::command('return-requests:sync --source=viveren --limit=100')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Artisan::command('tasks:create-recurring', function (): int {
    $count = \App\Models\RecurringTask::createDueTasks();

    $this->info('Recurring task copies created: '.$count);

    return self::SUCCESS;
})->purpose('Add the next copy of every active recurring task whose repeat date has come');

// Also runs whenever My Tasks / the Calendar / Recurring Tasks / Planning load, so this only keeps
// copies on time when nobody opens those pages
Schedule::command('tasks:create-recurring')
    ->hourly()
    ->withoutOverlapping();

Artisan::command('accounting:backfill', function (): int {
    $result = app(\App\Services\AccountingPoster::class)->resyncAll();

    foreach ($result['counts'] as $source => $count) {
        $this->line(str_pad(\Illuminate\Support\Str::headline($source), 18).$count);
    }

    foreach ($result['errors'] as $error) {
        $this->warn($error);
    }

    if ($result['error_count'] > 0) {
        $this->error($result['error_count'].' record(s) could not be posted.');
        return self::FAILURE;
    }

    $this->info('Ledger is in sync.');

    return self::SUCCESS;
})->purpose('Post (or re-post) every order, POS sale, purchase and payment to the accounting ledger');
