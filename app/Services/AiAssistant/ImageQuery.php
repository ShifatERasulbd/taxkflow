<?php

namespace App\Services\AiAssistant;

/**
 * The few words of a request or prompt that a picture search needs: "a sunset over a calm lake, golden hour light,
 * shallow depth of field" → "sunset calm lake golden". Filler and styling words are dropped, since they match nothing
 * useful, and at most a handful of words are kept, since long queries find fewer pictures.
 */
final class ImageQuery
{
    private const MAX_WORDS = 6;

    /** Words that say how a picture looks or how the request is phrased, not what is in it */
    private const STOP = [
        'the', 'and', 'for', 'with', 'from', 'into', 'onto', 'that', 'this', 'there', 'their', 'some', 'very', 'image',
        'images', 'picture', 'pictures', 'make', 'create', 'show', 'showing', 'please', 'want', 'need', 'like', 'about',
        'design', 'style', 'nice', 'beautiful', 'good', 'great', 'photorealistic', 'professional', 'high', 'quality',
        'detailed', 'detail', 'sharp', 'focus', 'natural', 'light', 'lighting', 'soft', 'studio', 'background', 'plain',
        'composition', 'centered', 'centred', 'shot', 'view', 'colours', 'colors', 'mood', 'cinematic', 'shallow',
        'depth', 'field', 'level', 'close', 'angle', 'camera', 'lens', 'realistic', 'golden', 'hour', 'warm', 'cool',
        'bright', 'dark', 'vibrant', 'elegant', 'minimal', 'minimalist', 'moody', 'dreamy', 'vintage', 'rustic',
        'serene', 'festive', 'playful', 'luxurious', 'cosy', 'cozy', 'with', 'without', 'also', 'just', 'only',
    ];

    public static function from(string $text): string
    {
        preg_match_all('/\p{L}{3,}/u', mb_strtolower($text), $matches);

        $words = [];
        foreach ($matches[0] as $word) {
            if (! in_array($word, self::STOP, true) && ! in_array($word, $words, true)) {
                $words[] = $word;
            }
            if (count($words) >= self::MAX_WORDS) {
                break;
            }
        }

        return $words === [] ? mb_substr(trim($text), 0, 80) : implode(' ', $words);
    }
}
