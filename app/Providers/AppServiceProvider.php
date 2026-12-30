<?php

namespace App\Providers;

use App\Models\User;
use App\Services\AccountingSettings;
use App\Services\LocalEngines;
use App\Services\RealtimeServer;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Posting rules are read once per request / job
        $this->app->scoped(AccountingSettings::class);
    }

    public function boot(): void
    {
        // A super admin passes every Gate / policy check ($user->can(), authorize(), @can) without being granted it
        Gate::before(fn (User $user) => $user->isSuperAdmin() ? true : null);

        // `php artisan serve` also starts Reverb and the local AI engines (image engine, Ollama) when they are not running
        if ($this->app->runningInConsole()) {
            Event::listen(CommandStarting::class, function (CommandStarting $event) {
                if ($event->command === 'serve') {
                    app(RealtimeServer::class)->startWithServer(fn (string $line) => $event->output->writeln("  <info>Chat</info>  {$line}"));
                    app(LocalEngines::class)->startWithServer(fn (string $line) => $event->output->writeln("  <info>AI</info>  {$line}"));
                }
            });
        }
    }
}
