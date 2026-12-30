<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The login details of a new account (name, email and password), sent by AccountEmail when someone
 * registers or is added on My Team or Users. $createdBy is who added them; null when they registered
 * themselves.
 *
 * Never make this ShouldQueue: a queued mail is stored in the jobs table (and in failed_jobs if it
 * fails), which would keep the plain password in the database.
 */
class AccountCreated extends Mailable
{
    public function __construct(
        public readonly User $user,
        public readonly string $password,
        public readonly ?User $createdBy = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your '.config('app.name').' account details');
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.account-created',
            text: 'emails.account-created-text',
            with: [
                'appName' => config('app.name'),
                'company' => $this->user->organization?->name,
                'isAdmin' => $this->createdBy === null && $this->user->ownsOrganization(),
                'signInUrl' => route('login'),
            ],
        );
    }
}
