<?php

namespace App\Services\Writing;

/** The greeting and the sign-off of a chat message, by tone and length (ProfessionalWriter, DraftPolisher) */
final class Courtesy
{
    /** "Hi Sarah,", "Dear all,", "Good morning, everyone," — $name overrides the chat's own */
    public static function greeting(WritingContext $ctx, string $tone, int $variant, ?string $name = null): string
    {
        $name ??= $ctx->group ? null : $ctx->recipient;
        $hour = (int) $ctx->now()->format('G');
        $daytime = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');

        $options = match ($tone) {
            'formal' => $name ? ["Dear {$name},", "{$daytime}, {$name},"] : ($ctx->group ? ['Dear all,', 'Dear team,', "{$daytime}, everyone,"] : ['Hello,']),
            'friendly' => $name ? ["Hi {$name},", "Hey {$name},"] : ($ctx->group ? ['Hi everyone,', 'Hey team,'] : ['Hi,']),
            default => $name ? ["Hi {$name},", "Hello {$name},", "{$daytime}, {$name},"] : ($ctx->group ? ['Hi team,', 'Hello everyone,', "{$daytime}, everyone,"] : ['Hello,']),
        };

        return $options[$variant % count($options)];
    }

    /**
     * "Best regards,\nAnik Rahman": every formal message that isn't short, and detailed ones in the other tones.
     * $always: the draft had one, so it keeps one.
     */
    public static function signoff(WritingContext $ctx, string $tone, string $length, int $variant, ?string $line = null, bool $always = false): ?string
    {
        if (! $always && ($length === 'short' || ($tone !== 'formal' && $length !== 'detailed'))) {
            return null;
        }
        $options = match ($tone) {
            'formal' => ['Best regards,', 'Kind regards,', 'Regards,'],
            'friendly' => ['Best,', 'Cheers,'],
            default => ['Best regards,', 'Kind regards,'],
        };
        $name = $tone === 'formal' ? $ctx->sender : $ctx->senderFirst();

        return ($line ?? $options[$variant % count($options)])."\n".$name;
    }
}
