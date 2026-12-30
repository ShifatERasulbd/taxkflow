<?php

namespace App\Services;

use App\Mail\AccountCreated;
use App\Models\User;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Mail\SentMessage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Emails a new account its login details: after sign-up (AuthController), and when a company's admin adds
 * someone on My Team (TeamController) or a super admin creates a user (UserController).
 *
 * Sent straight away rather than queued (see AccountCreated), and only once the account is saved. A mail
 * that can't be sent never undoes the account: it is logged, and send() returns false so the caller can
 * tell whoever made the account to share the details themselves.
 *
 * true means the mail server accepted the mail, not that it reached the inbox: the server delivers it
 * later and may still be refused (e.g. Gmail turns away mail whose SPF/DKIM fail). So each hand-off is
 * logged with the server's reply, whose queue id ("queued as …") finds the mail in the server's own log.
 */
class AccountEmail
{
    public function send(User $user, string $password, ?User $createdBy = null): bool
    {
        try {
            $sent = self::deliver($user, new AccountCreated($user, $password, $createdBy));

            Log::info('Handed the login details of a new account to the mail server.', [
                'user_id' => $user->id,
                'to' => $user->email,
                'server_reply' => self::serverReply((string) $sent?->getDebug()),
            ]);

            return true;
        } catch (Throwable $e) {
            Log::warning('Could not email the login details of a new account.', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Sends now. When the mail server can't be reached (e.g. its name can't be looked up for a moment) it tries twice
     * more; never after a connection was made, as the mail may have gone out. Someone is waiting, so no more than ~20 s.
     */
    public static function deliver(User $user, Mailable $mail): ?SentMessage
    {
        $started = microtime(true);

        for ($try = 1; ; $try++) {
            try {
                return Mail::to($user->email, $user->name)->send($mail);
            } catch (Throwable $e) {
                if ($try === 3 || microtime(true) - $started > 12 || ! str_starts_with($e->getMessage(), 'Connection could not be established')) {
                    throw $e;
                }
                sleep(2);
            }
        }
    }

    /**
     * The server's answer to the mail itself (e.g. "250 2.0.0 Ok: queued as 4dZ1x2"), from the SMTP
     * transcript. Only the server's own "<" lines are read: ours include the login.
     */
    public static function serverReply(string $transcript): ?string
    {
        preg_match_all('/^(?:\[[^\]]*\]\s*)?<\s*(250 [^\r\n]*)/m', $transcript, $matches);

        $replies = $matches[1];
        $queued = array_values(array_filter($replies, fn (string $reply) => stripos($reply, 'queued') !== false));

        return end($queued) ?: (end($replies) ?: null);
    }
}
