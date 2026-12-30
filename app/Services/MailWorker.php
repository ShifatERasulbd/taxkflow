<?php

namespace App\Services;

/**
 * Sends queued mails without anyone waiting for the mail server, which takes seconds to answer: put the job on
 * MailWorker::QUEUE, then start() a worker in the background.
 */
class MailWorker
{
    public const QUEUE = 'mail';

    /** A worker that sends what is queued and ends. Two at once are fine: each mail is taken by one of them. */
    public function start(): void
    {
        if (config('queue.default') === 'sync' || app()->runningUnitTests()) {
            return;
        }

        $command = implode(' ', array_map('escapeshellarg', [
            $this->php(), base_path('artisan'), 'queue:work', '--queue='.self::QUEUE, '--stop-when-empty',
        ]));

        PHP_OS_FAMILY === 'Windows'
            ? pclose(popen("start \"\" /B {$command} > NUL 2>&1", 'r'))
            : exec("{$command} > /dev/null 2>&1 &");
    }

    /** The command-line PHP. Under XAMPP's Apache PHP can't tell where it is, but it sits beside its php.ini. */
    private function php(): string
    {
        $besideIni = dirname((string) php_ini_loaded_file()).DIRECTORY_SEPARATOR.'php.exe';

        return PHP_OS_FAMILY === 'Windows' && is_file($besideIni) ? $besideIni : \Illuminate\Support\php_binary();
    }
}
