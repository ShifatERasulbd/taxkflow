{{-- Plain-text part of AccountCreated. Unescaped ({!! !!}) on purpose: this isn't HTML, and escaping would show a password with & or < wrongly. --}}
Welcome, {!! $user->name !!}!

@if ($createdBy)
{!! $createdBy->name !!} has created a {!! $appName !!} account for you{!! $company ? ' at '.$company : '' !!}.
@elseif ($isAdmin)
Your {!! $appName !!} account is ready, and you are the admin of {!! $company !!}.
@else
Your {!! $appName !!} account is ready.
@endif
Here are your login details:

Name:             {!! $user->name !!}
Username / Email: {!! $user->email !!}
Password:         {!! $password !!}

Sign in: {!! $signInUrl !!}

Keep this email private: it contains your password.
If you weren't expecting this account, please let us know.
