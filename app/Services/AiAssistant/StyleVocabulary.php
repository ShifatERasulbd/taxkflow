<?php

namespace App\Services\AiAssistant;

/**
 * AI Assistant's words for how an image looks: the style presets and sizes people pick, and the visual qualities
 * (lighting, colours, mood, medium, view, finish) the app spots in a prompt or in a "refine" request. Ratings
 * teach the assistant which of these each person likes (TasteLearner), so the names here are what the page shows
 * under "What I've learned".
 */
class StyleVocabulary
{
    /** key => label and the words a preset adds to a prompt ('auto' adds none: the prompt writer chooses) */
    public const STYLES = [
        'auto' => ['label' => 'Auto', 'prompt' => ''],
        'photo' => ['label' => 'Photo', 'prompt' => 'photorealistic photograph, natural light, shot on a 50mm lens, shallow depth of field, true-to-life colours, sharp focus'],
        'product' => ['label' => 'Product shot', 'prompt' => 'professional studio product photography, plain background, soft studio lighting, crisp detail, centered composition, commercial catalogue style'],
        'fashion' => ['label' => 'Fashion editorial', 'prompt' => 'high-fashion editorial photography, studio lighting, elegant pose, detailed fabric texture, magazine quality'],
        'poster' => ['label' => 'Poster / social', 'prompt' => 'bold graphic poster design, eye-catching vibrant colours, strong composition with clean space for a headline, modern marketing visual'],
        'illustration' => ['label' => 'Illustration', 'prompt' => 'digital illustration, clean confident lines, rich flat colours, modern editorial illustration style'],
        '3d' => ['label' => '3D render', 'prompt' => '3D render, soft global illumination, smooth stylised materials, studio lighting, high detail'],
        'watercolour' => ['label' => 'Watercolour', 'prompt' => 'watercolour painting, soft washes, visible paper texture, delicate bleeding edges, gentle colours'],
        'cinematic' => ['label' => 'Cinematic', 'prompt' => 'cinematic film still, dramatic lighting, anamorphic lens, rich colour grading, atmospheric depth'],
        'anime' => ['label' => 'Anime', 'prompt' => 'anime style, cel shading, expressive characters, vibrant colours, detailed background'],
        'logo' => ['label' => 'Logo / icon', 'prompt' => 'minimal flat vector logo icon, simple geometric shapes, solid colours, centered on a plain white background'],
        'sketch' => ['label' => 'Sketch', 'prompt' => 'pencil sketch, expressive hand-drawn lines, cross-hatching, graphite on textured paper'],
        'lineart' => ['label' => 'Line art', 'prompt' => 'clean black line art, single weight outlines, white background, no shading, no colour, coloring book style'],
        'oil' => ['label' => 'Oil painting', 'prompt' => 'oil painting on canvas, visible brush strokes, rich colour, painterly texture'],
        'pixel' => ['label' => 'Pixel art', 'prompt' => 'pixel art, 16-bit retro game style, limited colour palette, crisp square pixels'],
        'vector' => ['label' => 'Flat vector', 'prompt' => 'flat vector illustration, bold simple shapes, limited colour palette, clean edges'],
        'comic' => ['label' => 'Comic', 'prompt' => 'comic book illustration, bold ink outlines, halftone shading, vivid colours'],
        // Words in a picture are set by Lettering (the engine cannot write), so this style adds no drawing words
        'typography' => ['label' => 'Typography', 'prompt' => ''],
    ];

    /** style => how the image engine makes it, when not as drawn ("image"): the engine turns it into a sketch or lines */
    public const ENGINE_MODES = ['sketch' => 'sketch', 'lineart' => 'lineart'];

    /** Styles that change how a whole picture looks: "make it a sketch" on a picture in the chat redraws it in one */
    public const MEDIUM_STYLES = ['sketch', 'lineart', 'watercolour', 'oil', 'pixel', 'vector', 'comic', 'anime', '3d', 'illustration', 'cinematic'];

    /** key => label and size in pixels */
    public const ASPECTS = [
        '1:1' => ['label' => 'Square', 'width' => 1024, 'height' => 1024],
        '4:5' => ['label' => 'Portrait', 'width' => 896, 'height' => 1120],
        '9:16' => ['label' => 'Story', 'width' => 720, 'height' => 1280],
        '16:9' => ['label' => 'Wide', 'width' => 1280, 'height' => 720],
        '3:2' => ['label' => 'Landscape', 'width' => 1152, 'height' => 768],
    ];

    /**
     * A visual quality => [its group, the words that mean it, words that mean it only in a request ("too dark":
     * in a prompt, "dark hair" isn't a dark image)]. Kept to qualities a person can like or dislike; generic
     * praise ("high quality", "detailed") is in every prompt and would teach nothing.
     */
    private const QUALITIES = [
        // Lighting
        'soft lighting' => ['lighting', 'soft (?:light|lighting|daylight)|diffused (?:light|lighting)|gentle light|softer light(?:ing)?', 'softer'],
        'golden hour light' => ['lighting', 'golden[- ]hour|warm sunlight'],
        'studio lighting' => ['lighting', 'studio light(?:ing)?|softbox'],
        'natural light' => ['lighting', 'natural (?:light|lighting|daylight)|daylight|sunlit|sunlight'],
        'dramatic lighting' => ['lighting', 'dramatic (?:light|lighting|shadows)|chiaroscuro|high[- ]contrast', 'dramatic|harsh'],
        'backlit glow' => ['lighting', 'back[- ]?lit|rim light(?:ing)?'],
        'neon lighting' => ['lighting', 'neon (?:light|lights|lighting|glow|signs?)'],
        'bright and airy' => ['lighting', 'bright and airy|light and airy|airy|high[- ]key|well[- ]lit|bright(?:er)? (?:light|lighting|scene|atmosphere|daylight)|brighter|lighter', 'bright'],
        'dark and moody' => ['lighting', 'moody|low[- ]key|dimly lit|shadowy|dark (?:and moody|atmosphere|mood|tones?|lighting|background|scene)|darker', 'dark|gloomy'],
        'night scene' => ['lighting', 'night(?:time)?|moonlit|moonlight'],
        'sunset' => ['lighting', 'sunset|dusk|twilight'],
        // Colours
        'pastel colours' => ['colour', 'pastel'],
        'vibrant colours' => ['colour', 'vibrant|vivid|saturated|colou?rful|bold colou?rs?|more colou?r', 'pop|punchy'],
        'muted tones' => ['colour', 'muted|desaturated|subdued|soft colou?rs?', 'dull|washed[- ]out'],
        'black and white' => ['colour', 'black[- ]and[- ]white|monochrome|gr[ae]yscale'],
        'warm tones' => ['colour', 'warm(?:er)? (?:tones?|colou?rs?|palette|hues?)|warmer', 'warm'],
        'cool tones' => ['colour', 'cool(?:er)? (?:tones?|colou?rs?|palette|hues?)|cooler|blue tones?', 'cool|cold'],
        'earthy tones' => ['colour', 'earthy|earth tones?|terracotta|beige'],
        'gold accents' => ['colour', 'gold(?:en)? (?:accents?|details?|trim)|gilded'],
        // Mood
        'minimalist' => ['mood', 'minimal(?:ist|istic)?|clean and simple|simple and clean|uncluttered', 'simpler|cleaner'],
        'elegant' => ['mood', 'elegan(?:t|ce)|graceful|sophisticated|refined'],
        'luxurious' => ['mood', 'luxur(?:y|ious)|premium|high[- ]end|opulent'],
        'cosy' => ['mood', 'co[sz]y|cosier|cozier|homely|snug'],
        'dreamy' => ['mood', 'dreamy|ethereal|whimsical|magical|fairy[- ]?tale'],
        'playful' => ['mood', 'playful|cheerful|joyful|cute|fun'],
        'serene' => ['mood', 'serene|calm|peaceful|tranquil'],
        'festive' => ['mood', 'festive|celebrat(?:ion|ory|ing)'],
        'futuristic' => ['mood', 'futuristic|sci[- ]fi|cyberpunk|high[- ]tech'],
        'vintage' => ['mood', 'vintage|retro|nostalgic|old[- ]fashioned|film grain'],
        'rustic' => ['mood', 'rustic|farmhouse|countryside'],
        'mysterious' => ['mood', 'mysterious|enigmatic|misty|foggy'],
        // Medium
        'photorealistic' => ['medium', 'photo[- ]?realistic|hyper[- ]?realistic|realistic photo(?:graph)?|photograph(?:y|ic)?|dslr'],
        'watercolour' => ['medium', 'water[- ]?colou?r'],
        'oil painting' => ['medium', 'oil painting|oil on canvas|impasto'],
        'digital illustration' => ['medium', 'illustration|illustrated'],
        'flat vector art' => ['medium', 'vector|flat design|flat colou?rs?'],
        '3D render' => ['medium', '3d render(?:ed|ing)?|3d|octane|cgi'],
        'anime' => ['medium', 'anime|manga|cel[- ]shad(?:ed|ing)'],
        'pencil sketch' => ['medium', 'sketch(?:ed|y)?|pencil|graphite|charcoal|line drawing'],
        'pixel art' => ['medium', 'pixel art|8[- ]bit|16[- ]bit'],
        'cinematic' => ['medium', 'cinematic|film still|movie still|anamorphic'],
        // View
        'close-up' => ['view', 'close[- ]?up|macro|detail shot', 'closer|zoom(?:ed)? in'],
        'wide shot' => ['view', 'wide(?:[- ]angle| shot| view)|panoram(?:a|ic)|establishing shot', 'zoom(?:ed)? out|further away|wider'],
        'top-down flat lay' => ['view', 'top[- ]down|flat[- ]?lay|overhead (?:shot|view)|bird\'?s[- ]eye'],
        'shallow depth of field' => ['view', 'shallow depth of field|bokeh|blurred background|background blur'],
        'centered composition' => ['view', 'cent(?:er|re)d(?: composition)?|symmetrical|symmetry'],
        // Finish
        'plain background' => ['finish', '(?:plain|clean|white|solid|seamless|simple|neutral) background|isolated on'],
        'textured' => ['finish', 'textured|grainy|paper texture|fabric texture'],
        'glossy' => ['finish', 'glossy|shiny|reflective|polished'],
    ];

    /** Qualities that can't go together: a person's taste adds at most one of each group */
    private const CLASHES = [
        ['bright and airy', 'dark and moody', 'night scene'],
        ['warm tones', 'cool tones'],
        ['black and white', 'pastel colours', 'vibrant colours', 'muted tones', 'earthy tones'],
        ['close-up', 'wide shot', 'top-down flat lay'],
        ['photorealistic', 'watercolour', 'oil painting', 'digital illustration', 'flat vector art', '3D render', 'anime', 'pencil sketch', 'pixel art'],
        ['minimalist', 'luxurious'],
        ['golden hour light', 'studio lighting', 'neon lighting', 'night scene'],
    ];

    /** Asking for less of a quality points the other way ("too dark" → bright and airy) */
    private const OPPOSITES = [
        'dark and moody' => 'bright and airy',
        'bright and airy' => 'dark and moody',
        'muted tones' => 'vibrant colours',
        'vibrant colours' => 'muted tones',
        'warm tones' => 'cool tones',
        'cool tones' => 'warm tones',
        'close-up' => 'wide shot',
        'wide shot' => 'close-up',
        'dramatic lighting' => 'soft lighting',
        'soft lighting' => 'dramatic lighting',
    ];

    /** Words before a quality that turn it down: "no", "less", "too dark", "without the blur", "remove…" */
    private const NEGATION = '/\b(?:no|not|less|without|remove|fewer|too|avoid|don\'?t|never|stop|drop|lose|get rid of|instead of|rather than|reduce)\b[^,.;!?]{0,24}$/iu';

    public static function style(?string $key): array
    {
        return self::STYLES[$key ?? 'auto'] ?? self::STYLES['auto'];
    }

    /** "image", "sketch" or "lineart": what the image engine is asked to make for a style */
    public static function engineMode(?string $style): string
    {
        return self::ENGINE_MODES[$style ?? 'auto'] ?? 'image';
    }

    public static function aspect(?string $key): array
    {
        return self::ASPECTS[$key ?? '1:1'] ?? self::ASPECTS['1:1'];
    }

    public static function group(string $quality): ?string
    {
        return self::QUALITIES[$quality][0] ?? null;
    }

    public static function opposite(string $quality): ?string
    {
        return self::OPPOSITES[$quality] ?? null;
    }

    public static function exists(string $quality): bool
    {
        return isset(self::QUALITIES[$quality]);
    }

    /** The qualities a prompt speaks of, in the order the list has them ("soft light, pastel" → soft lighting, pastel colours) */
    public static function extract(string $text): array
    {
        return array_keys(array_filter(self::signals($text), fn (int $sign) => $sign > 0));
    }

    /**
     * What a text asks for: quality => 1 (wanted) or -1 (turned down: "less dark", "no blur", "too bright").
     * When a quality is both asked for and turned down, turning it down wins. $request: a "refine" request, where
     * a bare "dark" or "warm" means the whole image.
     */
    public static function signals(string $text, bool $request = false): array
    {
        $found = [];
        foreach (self::QUALITIES as $quality => $entry) {
            $words = $entry[1].($request && isset($entry[2]) ? '|'.$entry[2] : '');
            if (! preg_match_all('/\b(?:'.$words.')\b/iu', $text, $matches, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            foreach ($matches[0] as [, $offset]) {
                // (byte offsets: mb_strcut keeps whole characters)
                $before = mb_strcut($text, max(0, $offset - 40), min(40, $offset));
                $sign = preg_match(self::NEGATION, $before) ? -1 : 1;
                $found[$quality] = min($found[$quality] ?? 1, $sign);
            }
        }

        return $found;
    }

    /** $text without its words for qualities, request words included ("too dark, add a cat" → "too , add a cat") */
    public static function withoutQualityWords(string $text): string
    {
        foreach (self::QUALITIES as $entry) {
            $words = $entry[1].(isset($entry[2]) ? '|'.$entry[2] : '');
            $text = preg_replace('/\b(?:'.$words.')\b/iu', ' ', $text) ?? $text;
        }

        return $text;
    }

    /** $qualities without those that clash with one earlier in the list (or with one in $keep) */
    public static function withoutClashes(array $qualities, array $keep = []): array
    {
        $chosen = [];
        foreach ($qualities as $quality) {
            $taken = [...$keep, ...$chosen];
            if (in_array($quality, $taken, true) || self::clashesWithAny($quality, $taken)) {
                continue;
            }
            $chosen[] = $quality;
        }

        return $chosen;
    }

    public static function clashesWithAny(string $quality, array $others): bool
    {
        foreach (self::CLASHES as $group) {
            if (! in_array($quality, $group, true)) {
                continue;
            }
            foreach ($others as $other) {
                if ($other !== $quality && in_array($other, $group, true)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** The segments of a comma-separated prompt that speak of any of $qualities */
    public static function segmentsAbout(string $prompt, array $qualities): array
    {
        return array_values(array_filter(
            array_map('trim', explode(',', $prompt)),
            fn (string $segment) => array_intersect(self::extract($segment), $qualities) !== [],
        ));
    }

    /** The presets for the page: [{ key, label }] */
    public static function stylesForClient(): array
    {
        return array_map(fn (string $key, array $s) => ['key' => $key, 'label' => $s['label']], array_keys(self::STYLES), self::STYLES);
    }

    /** [{ key, label, width, height }] */
    public static function aspectsForClient(): array
    {
        return array_map(fn (string $key, array $a) => ['key' => $key, ...$a], array_keys(self::ASPECTS), self::ASPECTS);
    }
}
