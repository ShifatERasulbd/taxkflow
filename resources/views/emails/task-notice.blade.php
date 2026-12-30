{{-- TaskAssigned and TaskCompleted: a sentence, the task(s) and a button. Tables and inline styles, so mail clients show it as meant. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $intro }}</title>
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
                                Hello {{ $user->name }},
                            </p>

                            <p style="margin:0 0 24px; font-size:15px; line-height:1.6; color:#3f3b5c;">
                                {{ $intro }}
                            </p>

                            @foreach ($items as $item)
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 16px; border:1px solid #e4e1f5; border-radius:8px; font-size:14px;">
                                    <tr>
                                        <td colspan="2" style="padding:14px 16px 8px; font-size:16px; font-weight:bold; word-break:break-word;">{{ $item['name'] }}</td>
                                    </tr>
                                    @foreach ($item['details'] as $label => $value)
                                        <tr>
                                            <td style="padding:4px 16px; width:100px; color:#6b6788; vertical-align:top;">{{ $label }}</td>
                                            <td style="padding:4px 16px; font-weight:bold; word-break:break-word;">{{ $value }}</td>
                                        </tr>
                                    @endforeach
                                    <tr>
                                        <td colspan="2" style="padding:8px 16px 14px; line-height:1.6; color:#3f3b5c; word-break:break-word;">{!! nl2br(e($item['description'])) !!}</td>
                                    </tr>
                                </table>
                            @endforeach

                            <table role="presentation" cellpadding="0" cellspacing="0" style="margin:28px 0 8px;">
                                <tr>
                                    <td style="border-radius:8px; background-color:#6d28d9;">
                                        <a href="{{ $buttonUrl }}" style="display:inline-block; padding:12px 28px; font-size:15px; font-weight:bold; color:#ffffff; text-decoration:none;">
                                            {{ $button }}
                                        </a>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
