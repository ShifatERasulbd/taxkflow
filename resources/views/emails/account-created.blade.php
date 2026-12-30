{{-- AccountCreated: a new account's login details. Tables and inline styles, so mail clients show it as meant. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Your {{ $appName }} account details</title>
</head>
<body style="margin:0; padding:0; background-color:#f4f3fb; font-family:Arial, Helvetica, sans-serif; color:#1e1b3a;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f4f3fb;">
        <tr>
            <td align="center" style="padding:32px 16px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px; background-color:#ffffff; border-radius:12px; overflow:hidden;">
                    <tr>
                        {{-- The TaxkFlow logo (tools/brand/build.mjs), sent inside the mail so it shows without loading images --}}
                        <td style="background-color:#ffffff; padding:22px 32px; border-bottom:4px solid #6d28d9;">
                            <img src="{{ $message->embed(public_path('images/brand/taxkflow-logo.png')) }}" width="161" height="40" alt="{{ $appName }}"
                                style="display:block; width:161px; height:40px; border:0; outline:none; color:#6d28d9; font-size:20px; font-weight:bold;">
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:32px;">
                            <p style="margin:0 0 16px; font-size:20px; font-weight:bold;">
                                Welcome, {{ $user->name }}!
                            </p>

                            <p style="margin:0 0 24px; font-size:15px; line-height:1.6; color:#3f3b5c;">
                                @if ($createdBy)
                                    {{ $createdBy->name }} has created a {{ $appName }} account for you{{ $company ? ' at '.$company : '' }}.
                                @elseif ($isAdmin)
                                    Your {{ $appName }} account is ready, and you are the admin of {{ $company }}.
                                @else
                                    Your {{ $appName }} account is ready.
                                @endif
                                Here are your login details:
                            </p>

                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e4e1f5; border-radius:8px; font-size:15px;">
                                <tr>
                                    <td style="padding:12px 16px; width:150px; color:#6b6788; border-bottom:1px solid #e4e1f5;">Name</td>
                                    <td style="padding:12px 16px; font-weight:bold; border-bottom:1px solid #e4e1f5;">{{ $user->name }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:12px 16px; width:150px; color:#6b6788; border-bottom:1px solid #e4e1f5;">Username / Email</td>
                                    <td style="padding:12px 16px; font-weight:bold; border-bottom:1px solid #e4e1f5; word-break:break-all;">{{ $user->email }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:12px 16px; width:150px; color:#6b6788;">Password</td>
                                    <td style="padding:12px 16px; font-weight:bold; font-family:'Courier New', Courier, monospace; word-break:break-all;">{{ $password }}</td>
                                </tr>
                            </table>

                            <table role="presentation" cellpadding="0" cellspacing="0" style="margin:28px 0 8px;">
                                <tr>
                                    <td style="border-radius:8px; background-color:#6d28d9;">
                                        <a href="{{ $signInUrl }}" style="display:inline-block; padding:12px 28px; font-size:15px; font-weight:bold; color:#ffffff; text-decoration:none;">
                                            Sign in to {{ $appName }}
                                        </a>
                                    </td>
                                </tr>
                            </table>

                            <p style="margin:24px 0 0; font-size:13px; line-height:1.6; color:#6b6788;">
                                Keep this email private: it contains your password.
                                If you weren't expecting this account, please let us know.
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
