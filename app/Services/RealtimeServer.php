<?php

namespace App\Services;

use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Reverb, the websocket server that makes chat and calls quicker. Without it the pages ask for new messages and call
 * signals on a timer (ChatCallInbox).
 * On a Windows PC `php artisan serve` starts it when it isn't running (AppServiceProvider). Shared hosting can't run it.
 */
final class RealtimeServer
{
    /** Broadcasts go to a real server, not to the log or nowhere */
    public function configured(): bool
    {
        return ! in_array(config('broadcasting.default'), [null, '', 'null', 'log'], true);
    }

    /** Broadcasts the event if it can. A server that didn't answer is left alone for a minute, as waiting for it is slow. */
    public function send(ShouldBroadcast $event): void
    {
        if (! $this->configured() || Cache::has('realtime:down')) {
            return;
        }
        try {
            event($event);
        } catch (BroadcastException $e) {
            Cache::put('realtime:down', true, 60);
            report($e);
        }
    }

    /** For `php artisan serve`: starts Reverb in the background, and says so in the console */
    public function startWithServer(callable $say): void
    {
        $host = (string) config('broadcasting.connections.reverb.options.host');
        if (PHP_OS_FAMILY !== 'Windows' || app()->runningUnitTests()
            || config('broadcasting.default') !== 'reverb'
            || ! in_array($host, ['localhost', '127.0.0.1'], true)) {
            return;
        }

        $port = (int) config('reverb.servers.reverb.port', 8080);
        if ($this->listening($port)) {
            $say("Port {$port} is already in use, so Reverb is taken to be running.");

            return;
        }

        $say($this->run()
            ? "Reverb is starting in the background on port {$port} (log: storage/logs/reverb.log)."
            : 'Reverb could not be started. Run "php artisan reverb:start" in another terminal.');
    }

    /** Start-Process hands Reverb to Windows, so it outlives this PHP process */
    private function run(): bool
    {
        $quote = fn (string $text) => "'".str_replace("'", "''", $text)."'";
        $command = 'Start-Process -WindowStyle Hidden -FilePath '.$quote(PHP_BINARY)
            ." -ArgumentList 'artisan','reverb:start'"
            .' -WorkingDirectory '.$quote(base_path())
            .' -RedirectStandardOutput '.$quote(storage_path('logs/reverb.log'))
            .' -RedirectStandardError '.$quote(storage_path('logs/reverb.err.log'));

        try {
            $process = new Process(['powershell.exe', '-NoProfile', '-NonInteractive', '-Command', $command], base_path(), null, null, 30);
            $process->disableOutput();

            return $process->run() === 0;
        } catch (Throwable $e) {
            Log::warning('Reverb could not be started: '.$e->getMessage());

            return false;
        }
    }

    private function listening(int $port): bool
    {
        $socket = @fsockopen('127.0.0.1', $port, $code, $error, 0.5);
        if ($socket === false) {
            return false;
        }
        fclose($socket);

        return true;
    }
}
