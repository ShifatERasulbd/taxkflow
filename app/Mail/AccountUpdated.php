<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells $user what changed on their account and the access they have now. $password is the new one someone else gave
 * them; null when it didn't change or they changed it themselves. Sent by AccountUpdatedEmail and EmailAccountUpdated.
 *
 * Never make this ShouldQueue: a queued mail would keep the plain password in the database (see AccountCreated).
 */
class AccountUpdated extends Mailable
{
    /**
     * @param array<string, string> $changes label => "old → new"
     * @param array<string, string> $details the account now, label => value
     */
    public function __construct(
        public readonly User $user,
        public readonly array $changes,
        public readonly array $details,
        public readonly ?User $changedBy,
        public readonly string $signInUrl,
        public readonly ?string $password = null,
    ) {}

    public function envelope(): Envelope
    {
        $what = array_keys($this->changes) === ['Password'] ? 'password was changed' : 'account was updated';

        return new Envelope(subject: 'Your '.config('app.name')." {$what}");
    }

    public function content(): Content
    {
        $app = config('app.name');
        $bySomeoneElse = $this->changedBy && ! $this->changedBy->is($this->user);

        return new Content(
            view: 'emails.task-notice',
            text: 'emails.task-notice-text',
            with: [
                'appName' => $app,
                'intro' => $bySomeoneElse ? "{$this->changedBy->name} updated your {$app} account." : "Your {$app} account was updated.",
                'items' => [
                    ['name' => 'What changed', 'description' => '', 'details' => $this->changes],
                    [
                        'name' => 'Your access now',
                        'description' => ($this->password !== null ? 'Keep this email private: it contains your password. ' : '')
                            ."If you weren't expecting this change, please contact your administrator.",
                        'details' => ($this->password !== null ? ['Password' => $this->password] : []) + $this->details,
                    ],
                ],
                'button' => "Sign in to {$app}",
                'buttonUrl' => $this->signInUrl,
            ],
        );
    }
}
