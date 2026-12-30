<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Starts the app's own AI engines on this PC when they are not running, with tools/start-engines.ps1: the image
 * engine (Stable Diffusion, tools/image-engine) and Ollama (Chat -> Intelligence).
 *  - `php artisan serve` does it as it starts (AppServiceProvider), so running the server runs the engines too.
 *  - The AI Assistant does it when it finds the image engine down (ImageGenerator::submit), e.g. after a crash, or
 *    when the app is served by Apache instead.
 * The engines keep running after the server stops: the picture model takes about a minute to load.
 * Only on Windows, for engines at 127.0.0.1 / localhost, and while IMAGE_ENGINE_AUTOSTART is on. On a Linux server,
 * run the engine as a service instead (tools/image-engine/README.md).
 */
final class LocalEngines
{
    /** A web request asks for a start at most this often: the model takes about a minute to load */
    private const RETRY_SECONDS = 180;

    /** The script only starts processes and exits; it never waits for the model */
    private const SCRIPT_SECONDS = 60;

    /** On, on this kind of machine, with the script in place */
    public function canStart(): bool
    {
        if (! config('services.image_engine.enabled', true) || ! config('services.image_engine.autostart', true)) {
            return false;
        }
        if (PHP_OS_FAMILY !== 'Windows' || app()->runningUnitTests()) {
            return false;
        }

        return $this->isLocal($this->imageEngineUrl()) && is_file($this->script());
    }

    /** The image engine answers on its port (it may still be loading the model) */
    public function imageEngineUp(): bool
    {
        return $this->listening($this->imageEngineUrl());
    }

    /** Ollama answers on its port; true when it is not this PC's to start */
    public function ollamaUp(): bool
    {
        $url = (string) config('services.local_ai.url', 'http://127.0.0.1:11434');

        return ! config('services.local_ai.enabled', true) || ! $this->isLocal($url) || $this->listening($url);
    }

    /**
     * For `php artisan serve`: starts what is not running, and says so in the console.
     */
    public function startWithServer(callable $say): void
    {
        if (! $this->canStart()) {
            return;
        }
        if ($this->imageEngineUp() && $this->ollamaUp()) {
            $say('Image engine is running ('.$this->imageEngineUrl().').');

            return;
        }

        $say($this->run()
            ? 'Image engine is starting in the background: pictures can be made in about a minute (log: storage/logs/image-engine.log).'
            : 'The image engine could not be started: see storage/logs/engines.log, or run tools/start-engines.bat.');
    }

    /**
     * For the AI Assistant, which found the image engine down: starts it, at most once every few minutes.
     * → started (asked for now), starting (asked for a moment ago, still loading) or null (can't, or it failed)
     */
    public function startForRequest(): ?string
    {
        if (! $this->canStart()) {
            return null;
        }
        try {
            $first = Cache::add('local-engines:start', now()->timestamp, self::RETRY_SECONDS);
        } catch (Throwable) {
            $first = true;   // no cache: the script itself never starts a second engine
        }
        if (! $first) {
            return 'starting';
        }

        return $this->run() ? 'started' : null;
    }

    /** Runs tools/start-engines.ps1 -NoWait: hands the engines to Windows (they outlive this PHP process) and exits */
    private function run(): bool
    {
        $powershell = getenv('SystemRoot') !== false
            ? getenv('SystemRoot').'\\System32\\WindowsPowerShell\\v1.0\\powershell.exe'
            : 'powershell.exe';

        try {
            $process = new Process(
                [$powershell, '-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'Bypass', '-WindowStyle', 'Hidden', '-File', $this->script(), '-NoWait'],
                dirname($this->script()),
                null,
                null,
                self::SCRIPT_SECONDS,
            );
            $process->run();
        } catch (Throwable $e) {
            Log::warning('Local engines: tools/start-engines.ps1 could not be run: '.$e->getMessage());

            return false;
        }

        if (! $process->isSuccessful()) {
            Log::warning('Local engines: tools/start-engines.ps1 ended with code '.$process->getExitCode().': '
                .mb_substr(trim($process->getErrorOutput() ?: $process->getOutput()), 0, 500));

            return false;
        }

        Log::info('Local engines: started what was not running (tools/start-engines.ps1).');

        return true;
    }

    private function script(): string
    {
        return base_path('tools'.DIRECTORY_SEPARATOR.'start-engines.ps1');
    }

    private function imageEngineUrl(): string
    {
        return rtrim((string) config('services.image_engine.url', 'http://127.0.0.1:8100'), '/');
    }

    private function isLocal(string $url): bool
    {
        return in_array(strtolower((string) parse_url($url, PHP_URL_HOST)), ['127.0.0.1', 'localhost', '::1', '[::1]'], true);
    }

    private function listening(string $url): bool
    {
        $host = (string) parse_url($url, PHP_URL_HOST);
        $port = (int) (parse_url($url, PHP_URL_PORT) ?: (parse_url($url, PHP_URL_SCHEME) === 'https' ? 443 : 80));
        if ($host === '') {
            return false;
        }

        $socket = @fsockopen($host === 'localhost' ? '127.0.0.1' : trim($host, '[]'), $port, $code, $error, 0.5);
        if ($socket === false) {
            return false;
        }
        fclose($socket);

        return true;
    }
}
