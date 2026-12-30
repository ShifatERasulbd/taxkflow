<?php

namespace App\Console\Commands;

use App\Services\Writing\LocalModelWriter;
use App\Services\Writing\ProfessionalWriter;
use App\Services\Writing\WritingContext;
use Illuminate\Console\Command;
use Throwable;

/**
 * Chat → Intelligence on a server: checks that the on-device AI (Ollama) is reachable, downloads the model when
 * it is missing, and writes a test message. Run it once after uploading the app (and again after changing the
 * LOCAL_AI_* settings). Without Ollama the app still works, with its basic rule-based writer.
 */
class IntelligenceSetup extends Command
{
    protected $signature = 'intelligence:setup {--check : Only check; download nothing}';

    protected $description = 'Chat Intelligence: check the on-device AI (Ollama), download its model if missing, and test it';

    public function handle(LocalModelWriter $ai, ProfessionalWriter $writer): int
    {
        $url = (string) config('services.local_ai.url');
        $model = $ai->model();
        $this->info('Chat Intelligence: on-device AI');
        $this->line("  Ollama address: {$url}");
        $this->line("  Model:          {$model}");
        $this->line('  Access token:   '.(config('services.local_ai.token') ? 'set' : 'none (fine when Ollama runs on this server)'));
        $this->newLine();

        if (! $ai->enabled()) {
            $this->warn('The AI is switched off (LOCAL_AI_ENABLED=false): Chat Intelligence uses its basic writer.');

            return self::SUCCESS;
        }

        // 1. Ollama
        try {
            $version = $ai->http(10)->get($ai->url('/api/version'))->throw()->json('version');
            $this->info("✔ Ollama answers (version {$version}).");
        } catch (Throwable $e) {
            $this->error('✘ Ollama does not answer at '.$url.' ('.mb_substr($e->getMessage(), 0, 120).').');
            $this->newLine();
            $this->howToInstall();

            return self::FAILURE;
        }

        // 2. The model
        try {
            $names = collect($ai->http(15)->get($ai->url('/api/tags'))->throw()->json('models', []))->pluck('name');
        } catch (Throwable $e) {
            $this->error('✘ Could not list the models: '.mb_substr($e->getMessage(), 0, 160));

            return self::FAILURE;
        }
        $present = $names->contains(fn ($name) => $name === $model || $name === "{$model}:latest");
        if ($present) {
            $this->info("✔ The model {$model} is downloaded.");
        } elseif ($this->option('check')) {
            $this->error("✘ The model {$model} is not downloaded. Run this command without --check to download it.");

            return self::FAILURE;
        } elseif (! $this->pull($ai, $model)) {
            return self::FAILURE;
        }

        // 3. A test message, timed
        $this->line('  Loading the model and writing a test message…');
        $ai->warm();
        $started = microtime(true);
        $result = $writer->write('sick leave tomorrow', new WritingContext(false, 'Sarah', 'Test User'), 'professional', 'short');
        $seconds = microtime(true) - $started;
        if ($result['engine'] !== 'ai') {
            $this->error('✘ The model did not write the test message, so the basic writer did. See storage/logs/laravel.log ("Chat Intelligence").');

            return self::FAILURE;
        }
        $this->info(sprintf('✔ Test message written in %.1f seconds:', $seconds));
        $this->line('    '.str_replace("\n", "\n    ", $result['text']));
        $this->newLine();

        // 4. PHP's time limit on the web server
        $timeout = (int) config('services.local_ai.timeout', 90);
        $this->line("  Messages wait for the AI for at most {$timeout} seconds (LOCAL_AI_TIMEOUT), and always stop in time");
        $this->line('  for PHP\'s own limit (max_execution_time) to use the basic writer instead of failing.');
        if ($seconds > 20) {
            $this->warn('  This server is slow for the model: make sure the web server\'s max_execution_time is 60 or more.');
        } else {
            $this->line('  Keep the web server\'s max_execution_time at 30 or more (60 is safer).');
        }
        $this->newLine();
        $this->info('Chat Intelligence is ready: open Chat and press ✨.');

        return self::SUCCESS;
    }

    /** Downloads the model through Ollama, showing how far it has got */
    private function pull(LocalModelWriter $ai, string $model): bool
    {
        $this->line("  Downloading {$model} (about 2 GB; this takes a few minutes)…");
        // Plain curl, reading Ollama's progress lines as they come (the HTTP client's streaming mode uses PHP
        // streams, which fail here)
        $buffer = '';
        $failed = null;
        $headers = ['Content-Type: application/json', 'Accept: application/x-ndjson'];
        if ($token = $ai->token()) {
            $headers[] = 'Authorization: Bearer '.$token;
        }
        $curl = curl_init($ai->url('/api/pull'));
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode(['model' => $model, 'stream' => true]),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 0,
            CURLOPT_WRITEFUNCTION => function ($curl, string $data) use (&$buffer, &$failed): int {
                $buffer .= $data;
                while (($newline = strpos($buffer, "\n")) !== false) {
                    $line = json_decode(substr($buffer, 0, $newline), true) ?: [];
                    $buffer = substr($buffer, $newline + 1);
                    if (isset($line['error'])) {
                        $failed = (string) $line['error'];
                    } elseif (! empty($line['total'])) {
                        $this->output->write(sprintf("\r  %s: %d%% of %.1f GB   ", $line['status'] ?? 'downloading', 100 * ($line['completed'] ?? 0) / $line['total'], $line['total'] / 1e9));
                    }
                }

                return strlen($data);
            },
        ]);
        if ($bundle = $ai->caBundle()) {
            curl_setopt($curl, CURLOPT_CAINFO, $bundle);
        }
        $ok = curl_exec($curl);
        $error = curl_error($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        $this->newLine();

        if ($ok === false || $failed !== null || $status >= 400) {
            $this->error("✘ Ollama could not download {$model}: ".($failed ?? ($error ?: "HTTP {$status}")));
            $this->line('  Check the model name (LOCAL_AI_MODEL) at https://ollama.com/library.');

            return false;
        }
        $this->info("✔ Downloaded {$model}.");

        return true;
    }

    private function howToInstall(): void
    {
        $this->line('Ollama runs the AI model. Install it on this server, then run this command again:');
        $this->line(match (PHP_OS_FAMILY) {
            'Windows' => '    winget install Ollama.Ollama',
            'Darwin' => '    brew install ollama && brew services start ollama',
            default => '    curl -fsSL https://ollama.com/install.sh | sh',
        });
        $this->newLine();
        $this->line('The server needs about 4 GB of free memory and 3 GB of disk for the model.');
        $this->line('On shared hosting (cPanel and the like) programs can\'t be installed: run Ollama on another machine of');
        $this->line('yours and point LOCAL_AI_URL (and LOCAL_AI_TOKEN) in .env at it. See docs/chat-intelligence-server.md.');
        $this->line('Until then Chat Intelligence keeps working with its basic writer.');
    }
}
