<?php

namespace App\Services\AiAssistant;

use GdImage;

/**
 * Picture work on this server with PHP's GD extension, no outside service:
 *  - fit(): a picture cropped and resized to the size asked for;
 *  - parse() and edit(): the changes a person asks for in words: brighter or darker, more or less contrast, warmer or
 *    cooler, black and white, sharper, softer.
 * Everything is written again as JPEG, which also drops the picture's metadata (camera and location details).
 * Changes that add, remove or replace things are beyond these tools: parse() reports them, and they are not made.
 */
final class ImageEditor
{
    private const QUALITY = 90;

    /** Larger pictures are refused: the memory they need is too much for the server */
    private const MAX_PIXELS = 20_000_000;

    /** Asks for something these tools cannot do */
    private const UNSUPPORTED = '/\b(?:add|adds|adding|remove|removes|removing|replace|replaces|replacing|behind|skyline|put (?:a|an|the)|person|people|cat|dog|object|logo on|text on)\b/iu';

    /**
     * What the words ask for: { ops: [{ op, amount }], unsupported: bool }. No ops means nothing here can be done.
     *
     * @return array{ops: list<array{op: string, amount: int}>, unsupported: bool}
     */
    public static function parse(string $instruction): array
    {
        $text = mb_strtolower($instruction);
        $ops = [];

        if (preg_match('/\b(?:darker|darken|dimmer|dim|less bright|too bright|moodier)\b/u', $text) === 1) {
            $ops[] = ['op' => 'brightness', 'amount' => -30];
        } elseif (preg_match('/\b(?:brighter|brighten|lighter|more light|too dark|light (?:it )?up|lift)\b/u', $text) === 1) {
            $ops[] = ['op' => 'brightness', 'amount' => 30];
        }

        if (preg_match('/\b(?:more|higher|stronger)\s+contrast\b|\bpunchier\b|\bpunchy\b|\bcontrastier\b/u', $text) === 1) {
            $ops[] = ['op' => 'contrast', 'amount' => 25];
        } elseif (preg_match('/\b(?:less|lower|softer)\s+contrast\b|\bflatter\b/u', $text) === 1) {
            $ops[] = ['op' => 'contrast', 'amount' => -25];
        }

        if (preg_match('/\bwarmer\b|\bwarm\s+(?:tones?|colou?rs?|light)\b|\bgolden\b/u', $text) === 1) {
            $ops[] = ['op' => 'warm', 'amount' => 20];
        } elseif (preg_match('/\bcooler\b|\bcool\s+(?:tones?|colou?rs?)\b|\bcolder\b|\bblue tones?\b/u', $text) === 1) {
            $ops[] = ['op' => 'warm', 'amount' => -20];
        }

        if (preg_match('/\bblack and white\b|\bmonochrome\b|\bgr[ae]yscale\b|\bb&w\b/u', $text) === 1) {
            $ops[] = ['op' => 'grayscale', 'amount' => 0];
        }

        if (preg_match('/\bsharp(?:er|en)?\b|\bcrisp(?:er)?\b|\bmore detail\b/u', $text) === 1) {
            $ops[] = ['op' => 'sharpen', 'amount' => 0];
        }

        if (preg_match('/\bsofter\b|\bsoften\b|\bblur(?:ry|red)?\b|\bsmoother\b|\bdreamy\b/u', $text) === 1) {
            $ops[] = ['op' => 'soften', 'amount' => 0];
        }

        // "enhance" on its own: a little light and sharpness
        if ($ops === [] && preg_match('/\b(?:enhance|improve|better|fix|retouch)\b/u', $text) === 1) {
            $ops = [['op' => 'brightness', 'amount' => 8], ['op' => 'sharpen', 'amount' => 0]];
        }

        return ['ops' => $ops, 'unsupported' => preg_match(self::UNSUPPORTED, $text) === 1];
    }

    /**
     * The picture, cropped to the shape of $width x $height and resized to it, as JPEG:
     * { bytes, mime, extension, width, height }; null when the bytes are not a usable picture.
     */
    public static function fit(string $bytes, int $width, int $height): ?array
    {
        if (! self::sized($bytes)) {
            return null;
        }
        $source = self::load($bytes);
        if ($source === null) {
            return null;
        }

        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $target = $width / $height;

        if ($sourceWidth / $sourceHeight > $target) {
            $cropWidth = (int) round($sourceHeight * $target);
            $cropHeight = $sourceHeight;
            $cropX = intdiv($sourceWidth - $cropWidth, 2);
            $cropY = 0;
        } else {
            $cropWidth = $sourceWidth;
            $cropHeight = (int) round($sourceWidth / $target);
            $cropX = 0;
            $cropY = intdiv($sourceHeight - $cropHeight, 2);
        }

        $out = imagecreatetruecolor($width, $height);
        imagecopyresampled($out, $source, 0, 0, $cropX, $cropY, $width, $height, $cropWidth, $cropHeight);

        return self::encode($out);
    }

    /**
     * The picture with the changes applied, as JPEG: { bytes, mime, extension, width, height }; null when unreadable.
     *
     * @param  list<array{op: string, amount: int}>  $ops
     */
    public static function edit(string $bytes, array $ops): ?array
    {
        if (! self::sized($bytes)) {
            return null;
        }
        $image = self::load($bytes);
        if ($image === null) {
            return null;
        }

        foreach ($ops as $step) {
            $amount = $step['amount'];
            match ($step['op']) {
                'brightness' => self::each($image, fn (int $r, int $g, int $b) => [$r + $amount, $g + $amount, $b + $amount]),
                'contrast' => self::each($image, fn (int $r, int $g, int $b) => [
                    self::around($r, $amount), self::around($g, $amount), self::around($b, $amount),
                ]),
                'warm' => self::each($image, fn (int $r, int $g, int $b) => [$r + $amount, $g, $b - $amount]),
                'grayscale' => imagefilter($image, IMG_FILTER_GRAYSCALE),
                'sharpen' => imageconvolution($image, [[-1, -1, -1], [-1, 16, -1], [-1, -1, -1]], 8, 0),
                'soften' => imagefilter($image, IMG_FILTER_SMOOTH, 3),
                default => null,
            };
        }

        return self::encode($image);
    }

    /** A pixel-by-pixel change: $change gets the red, green and blue of each pixel and returns the new ones */
    private static function each(GdImage $image, callable $change): void
    {
        $width = imagesx($image);
        $height = imagesy($image);

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $colour = imagecolorat($image, $x, $y);
                [$r, $g, $b] = $change(($colour >> 16) & 0xFF, ($colour >> 8) & 0xFF, $colour & 0xFF);
                imagesetpixel($image, $x, $y, (self::byte($r) << 16) | (self::byte($g) << 8) | self::byte($b));
            }
        }
    }

    /** A channel pushed away from the middle grey by $percent (25: 25% more contrast; negative: less) */
    private static function around(int $value, int $percent): int
    {
        return (int) round(($value - 128) * (1 + $percent / 100) + 128);
    }

    private static function byte(float|int $value): int
    {
        return (int) max(0, min(255, round($value)));
    }

    /** Only pictures of a size the server can hold */
    private static function sized(string $bytes): bool
    {
        $info = @getimagesizefromstring($bytes);

        return $info !== false && $info[0] > 0 && $info[1] > 0 && $info[0] * $info[1] <= self::MAX_PIXELS;
    }

    /** The picture as a true-colour image, transparency laid on white (no black edges) */
    private static function load(string $bytes): ?GdImage
    {
        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            return null;
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imagealphablending($image, true);
        imagecopy($image, $source, 0, 0, 0, 0, $width, $height);

        return $image;
    }

    /** @return array{bytes: string, mime: string, extension: string, width: int, height: int} */
    private static function encode(GdImage $image): array
    {
        ob_start();
        imagejpeg($image, null, self::QUALITY);
        $bytes = (string) ob_get_clean();

        return [
            'bytes' => $bytes,
            'mime' => 'image/jpeg',
            'extension' => 'jpg',
            'width' => imagesx($image),
            'height' => imagesy($image),
        ];
    }
}
