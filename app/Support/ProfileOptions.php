<?php

namespace App\Support;

/**
 * Choices offered on the "complete your profile" step. The list lives in
 * resources/data/profile-options.json so the React form and this validation read the same file.
 */
final class ProfileOptions
{
    private static ?array $options = null;

    /** @return list<string> ISO 3166-1 alpha-2 codes */
    public static function countryCodes(): array
    {
        return array_column(self::all()['countries'], 'code');
    }

    /** @return list<string> */
    public static function companySizes(): array
    {
        return self::all()['company_sizes'];
    }

    private static function all(): array
    {
        return self::$options ??= json_decode(
            file_get_contents(resource_path('data/profile-options.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }
}
