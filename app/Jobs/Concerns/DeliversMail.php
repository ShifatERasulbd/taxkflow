<?php

namespace App\Jobs\Concerns;

use App\Models\User;
use App\Services\AccountEmail;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Sends a job's mail; one that can't be sent is tried once more, then logged. */
trait DeliversMail
{
    /** $context: what the log says about the mail */
    protected function deliver(Mailable $mail, User $user, array $context): void
    {
        $context += ['user_id' => $user->id];
        $started = microtime(true);

        for ($try = 1; ; $try++) {
            try {
                $sent = Mail::to($user->email, $user->name)->send($mail);
                Log::info('Handed an email to the mail server.', $context + [
                    'server_reply' => AccountEmail::serverReply((string) $sent?->getDebug()),
                ]);

                return;
            } catch (Throwable $e) {
                // Not again after a long wait: the queue would think this job had died (retry_after)
                if ($try === 2 || microtime(true) - $started > 20) {
                    Log::warning('Could not send an email.', $context + ['error' => $e->getMessage()]);

                    return;
                }
                sleep(3);
            }
        }
    }
}
