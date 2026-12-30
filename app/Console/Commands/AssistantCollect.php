<?php

namespace App\Console\Commands;

use App\Services\AiAssistant\SourceCollector;
use Illuminate\Console\Command;

/**
 * php artisan assistant:collect: pulls items from the sources in config/ai_sources.php into the AI Assistant's
 * knowledge, then removes old collected items. Scheduled hourly (see routes/console.php).
 */
class AssistantCollect extends Command
{
    protected $signature = 'assistant:collect';

    protected $description = 'Collect items from the configured sources into the AI Assistant knowledge';

    public function handle(SourceCollector $collector): int
    {
        $saved = $collector->run();
        if ($saved === []) {
            $this->warn('No enabled sources in config/ai_sources.php.');
        }
        foreach ($saved as $name => $count) {
            $this->line("{$name}: {$count} item(s) saved");
        }

        $this->line('Removed '.$collector->prune().' old collected item(s).');

        return self::SUCCESS;
    }
}
