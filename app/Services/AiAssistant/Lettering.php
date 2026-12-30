<?php

namespace App\Services\AiAssistant;

use GdImage;

/**
 * Words in a picture, set by this server. The image engine (Stable Diffusion 1.5) cannot write: a brand name or a
 * headline comes out as made-up scribbles, or not at all. So the engine is told to leave words out (NO_TEXT), and the
 * words are set here with GD, in the fonts in resources/fonts (open licence, OFL):
 *  - WORDMARK: a typographic logo ("typographic logo for 1971co, black and white") is the lettering alone. It is
 *    made at once, with no engine;
 *  - LOGO: a logo with a picture ("logo for 1971co, a clothing brand"): the engine draws the symbol and the name is
 *    set under it;
 *  - CAPTION: any other picture with words ("eid sale poster that says 'Eid Mubarak'"): the words go over it.
 * plan() reads a request for the words, colours and font; wordmark() and apply() draw them; revise() changes them
 * ("white on black", "use a serif font", "change the name to Arbella"). Outlined letters and part of the words in its
 * own colour ("make the Co not filled", "the Co in gold") are read by LetteringParts.
 */
final class Lettering
{
    public const WORDMARK = 'wordmark';

    public const LOGO = 'logo';

    public const CAPTION = 'caption';

    /** The model / engine name of a picture that is lettering only */
    public const ENGINE = 'lettering';

    /** Added to what the image engine leaves out, when the words are set here */
    public const NO_TEXT = 'letters, words, writing, typography, caption';

    private const FONTS = [
        'sans' => ['label' => 'Poppins Bold', 'file' => 'Poppins-Bold.ttf', 'tracking' => 0.03],
        'light' => ['label' => 'Poppins SemiBold', 'file' => 'Poppins-SemiBold.ttf', 'tracking' => 0.06],
        'condensed' => ['label' => 'Bebas Neue', 'file' => 'BebasNeue-Regular.ttf', 'tracking' => 0.08],
        'serif' => ['label' => 'DM Serif Display', 'file' => 'DMSerifDisplay-Regular.ttf', 'tracking' => 0.02],
        'heavy' => ['label' => 'Archivo Black', 'file' => 'ArchivoBlack-Regular.ttf', 'tracking' => 0.01],
    ];

    /** Used when resources/fonts is missing */
    private const SYSTEM_FONTS = [
        'C:/Windows/Fonts/segoeuib.ttf',
        'C:/Windows/Fonts/arialbd.ttf',
        '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
        '/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf',
        '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
    ];

    /** Words that choose a font, first match wins ("sans-serif" before "serif") */
    private const FONT_HINTS = [
        'sans' => '/\bsans(?:[-\s]?serif)?\b|\bgeometric\b|\brounded\b/iu',
        'light' => '/\bthin(?:ner)?\b|\blight(?:er)?\s+(?:font|weight|letters?|text)\b|\bless\s+bold\b|\bregular\s+(?:font|weight)\b/iu',
        'serif' => '/\bserif\b|\belegan(?:t|ce)\b|\bluxur(?:y|ious)\b|\bpremium\b|\bclassic(?:al)?\b|\bsophisticated\b|\broyal\b|\btimeless\b|\bboutique\b|\bjewel(?:le)?ry\b|\bperfume\b|\bfashion\b/iu',
        'heavy' => '/\bheavy\b|\bchunky\b|\bthick\b|\bfat\b|\bimpact\b|\bextra[\s-]?bold\b|\bbolder\b/iu',
        // Bebas Neue has capitals only ("1971co" shows as 1971CO), so only when asked for
        'condensed' => '/\bcondensed\b|\bnarrow\b|\bstreet(?:wear)?\b|\bsport(?:s|y)?\b|\burban\b|\bathletic\b|\bbebas\b/iu',
    ];

    private const COLOURS = [
        'sky blue' => '5DADE2', 'light blue' => '7FB3E6', 'dark blue' => '1A2F5A', 'navy blue' => '14213D',
        'royal blue' => '2C4FB8', 'dark green' => '1E4D2B', 'light green' => '8BC48A', 'off white' => 'F4F1EA',
        'black' => '111111', 'white' => 'FFFFFF', 'red' => 'C8102E', 'maroon' => '7A1F2B', 'burgundy' => '800020',
        'pink' => 'E75480', 'orange' => 'E8772E', 'yellow' => 'F2C230', 'gold' => 'C9A227', 'golden' => 'C9A227',
        'green' => '1B7F3B', 'olive' => '6B7A2A', 'teal' => '0F7C7C', 'blue' => '1F4E9C', 'navy' => '14213D',
        'purple' => '6B3FA0', 'violet' => '7F3FBF', 'brown' => '6F4E37', 'beige' => 'E8DCC4', 'cream' => 'F5F0E1',
        'ivory' => 'FFFFF0', 'grey' => '6B6B6B', 'gray' => '6B6B6B', 'silver' => 'A8A9AD', 'charcoal' => '333333',
    ];

    private const DEFAULT_INK = '111111';

    private const DEFAULT_PAPER = 'FFFFFF';

    private const ALTERNATE_COLOURS = ['ink' => 'C9A227', 'paper' => '14213D'];

    /** Words in quotes: "Eid Mubarak", “1971co”, 'Sale' (not the ' in don't) */
    private const QUOTED = '/["“”„«»]\s*([^"“”„«»]{1,80}?)\s*["“”„«»]|(?<![\p{L}\d])\'\s*([^\']{1,80}?)\s*\'(?![\p{L}\d])/u';

    /** "that says Big Sale", "with the text Open", "headline: Summer is here" */
    private const SAYS = '/\b(?:that\s+)?(?:says|saying|reads|reading|written|with\s+(?:the\s+)?(?:text|words?|headline|heading|title|caption|tagline|slogan)|(?:text|headline|heading|title|caption|tagline|slogan)\s*[:=])\s*:?\s*([^,.;!?]{1,80})/iu';

    /** "a bakery called Sweet Crumbs", "brand name: Arbella" */
    private const CALLED = '/\b(?:called|named|name\s+is|(?:brand|company|shop|store)\s+name\s*(?:is|:)?)\s+([^,.;!?]{1,60})/iu';

    /** "logo for 1971co", "logo for our brand Arbella Fashion" */
    private const FOR_NAME = '/\b(?:for|of)\s+(?:(?:my|our|the|their|his|her)\s+)?(?:(?:new\s+)?(?:brand|company|shop|store|business|boutique|label)\s+)?([^,.;!?]{1,60})/iu';

    /** A name with letters and digits: 1971co, 7up, B2B (not 3d, 4k, 1080p, 16x9, 2nd) */
    private const ALNUM_NAME = '/(?<![\p{L}\d])(?=[\p{L}\d&]*\d)(?=[\p{L}\d&]*\p{L})[\p{L}\d&]{2,24}(?![\p{L}\d])/u';

    private const NOT_A_NAME = '/^(?:\d+(?:d|k|p|px|x\d*|s|st|nd|rd|th|am|pm|mm|cm|in|ft|kg|g)|[a-z]\d)$/iu';

    /** Words that end a name ("1971co a clothing brand" → 1971co) */
    private const STOP = ['a', 'an', 'the', 'for', 'with', 'in', 'on', 'at', 'and', 'or', 'but', 'which', 'that', 'who', 'is', 'are', 'was', 'make', 'made', 'using', 'use', 'logo', 'logos', 'image', 'picture', 'design', 'please', 'now', 'in', 'as', 'to', 'by', 'from', 'it', 'its', 'colour', 'color', 'colours', 'colors', 'background', 'base', 'font', 'text', 'style', 'typographic', 'typography', 'combination', 'minimal', 'modern', 'simple', 'icon', 'brand', 'brands', 'company', 'written', 'under', 'over', 'above', 'below', 'across', 'letters', 'words'];

    /** Asks for the words alone, no picture */
    private const TYPOGRAPHIC = '/typograph|word\s*-?\s*mark|lettering|letter(?:ing)?\s+logo|text\s+(?:only|logo|based)|\bfont\b|logotype|monogram|name\s+only|just\s+(?:the\s+)?(?:name|text|letters)|only\s+(?:the\s+)?(?:name|text|letters)/iu';

    /** Words in a logo request that say nothing about a symbol to draw */
    private const LOGO_FILLER = '/\b(?:logos?|icons?|images?|pictures?|designs?|typograph\w*|wordmarks?|lettering|brands?|branding|company|business|combination|combo|colou?rs?|base|background|backdrop|bg|minimal(?:ist)?|modern|simple|clean|flat|vector|new|nice|professional|please|now|type|style|make|create|for|of|with|and|the|a|an|my|our|its|their|in|on|to|text|font|name|only|just|letters?|words?|bold|elegant|luxury|premium|classic|it|this|that|should|be|is|combine|combined)\b/iu';

    /** The shape and kind of a picture, which say nothing about what it shows */
    private const SHAPE_WORDS = '/\b(?:wide|widescreen|square|portrait|landscape|vertical|horizontal|story|stories|reels?|tall|posters?|flyers?|banners?|covers?|headers?|thumbnails?|cards?|ads?|social|post|instagram|facebook|graphic|sale|offer)\b/iu';

    /** How a picture is made, which says nothing about what it shows: "pencil sketch", "watercolour", "drawing" */
    private const MEDIUM_WORDS = '/\b(?:pencil|charcoal|ink|graphite|sketch(?:es|ed)?|drawings?|drawn|paintings?|painted|watercolou?rs?|oil|photos?|photographs?|illustrations?|art(?:work)?|line\s?art|render(?:ed|ing)?|3d|cartoons?|anime|hand[-\s]?drawn|realistic|images?|pictures?|graphics?)\b/iu';

    /** Captions go at the top of these, under the picture's subject on the rest */
    private const TOP_CAPTION = '/\b(?:posters?|flyers?|banners?|covers?|thumbnails?|headers?|ads?|advert(?:isement)?s?)\b/iu';

    /** What is asked about the words, when a change is about them (and not about the picture) */
    private const ABOUT_WORDS = '/["“”\']|\b(?:text|name|words?|letters?|lettering|font|headline|heading|title|caption|tagline|slogan|typeface|wording|upper\s*case|lower\s*case|caps|capitals?)\b/iu';

    /**
     * The words a request wants in the picture and how they look, or null when it wants none:
     * { layout, text, ink, paper, font, place, idea }. idea: the request without the words, for the image engine.
     *
     * $message: the whole chat message, when $idea is what was left of it once "make a logo for" was taken off (the
     * words are then looked for in the message too: "a banner with the text Summer Sale", "a logo for Arbella").
     *
     * @return array{layout: string, logo: bool, text: string, ink: ?string, paper: ?string, font: string, place: string, idea: string, symbol: string, outline: bool, parts: list<array>}|null
     */
    public static function plan(string $idea, string $style, ?string $message = null): ?array
    {
        $idea = self::squash($idea);
        $whole = self::squash($message ?? $idea);
        $logo = $style === 'logo' || preg_match('/\b(?:logos?|wordmarks?|monograms?|emblems?|badges?)\b/iu', $whole) === 1;
        // Words alone ("a typographic image of 1971Co"), or a name that is all there is to show ("a pencil sketch of
        // 1971CO"): an unquoted name counts, as it does for a logo
        $typographic = $style === 'typography' || preg_match(self::TYPOGRAPHIC, $whole) === 1;

        // How the letters look ("1971Co, Co not filled", "outlined letters") is not part of the words: "1971Co Co"
        // would be set. A name said only there ("Arbella outlined") stays: it is the name.
        $bareIdea = LetteringParts::outlines($idea, keepTargets: true)[0];
        $named = $logo || $typographic || self::onlyAName($bareIdea);
        $found = self::find($bareIdea, LetteringParts::outlines($whole, keepTargets: true)[0], $named);
        if ($found === null) {
            return null;
        }
        [$text, $rest] = $found;

        // Only what names the words ("the Co", "letters") is about them. Anything else stays in the picture ("a
        // hollow tree").
        [$described, $looks] = LetteringParts::outlines($whole, $text, keepTargets: true);
        $keptIdea = LetteringParts::outlines($idea, $text, keepTargets: true)[0];
        if ($keptIdea !== $bareIdea) {
            $rest = self::tidy((string) preg_replace('/'.preg_quote($text, '/').'/iu', ' ', $keptIdea, 1));
        }
        // "with the Co in gold" is that part's colour, not the colour of all the words. $described is what is left to
        // read the colours from.
        [$described, $partColours] = LetteringParts::colours($described, $text, strict: true);

        $symbol = '';
        if ($logo) {
            // What the symbol shows: "A clothing brands" → clothing, "with a green leaf" → green leaf
            $symbol = self::squash((string) preg_replace(self::LOGO_FILLER, ' ', $rest));
            $wordmark = preg_match(self::TYPOGRAPHIC, $whole) === 1 || preg_match('/\p{L}{3,}/u', self::withoutColours($symbol)) !== 1;
            $layout = $wordmark ? self::WORDMARK : self::LOGO;
            // A logo's colours are the name's: "black and white", "gold on black"
            $colours = self::colours($described);
        } else {
            // A banner with words and nothing else to show ("a banner with the text Summer Sale") is the words alone
            $scene = trim((string) preg_replace([self::LOGO_FILLER, self::SHAPE_WORDS, self::MEDIUM_WORDS, '/\b(?:version|look|looking|only)\b/iu'], ' ', self::withoutColours($rest)));
            $layout = ! $typographic && preg_match('/\p{L}{3,}/u', $scene) === 1 ? self::CAPTION : self::WORDMARK;
            // In a picture, "green lanterns" colours the lanterns: only "red text", "white letters" colour the words
            $colours = self::colours($described, loose: $layout === self::WORDMARK);
        }

        // White letters need a dark background, and the other way round
        if ($colours['ink'] !== null && $colours['paper'] === null && $layout === self::WORDMARK && self::isLight($colours['ink'])) {
            $colours['paper'] = self::DEFAULT_INK;
        }

        return LetteringParts::apply([
            'layout' => $layout,
            'logo' => $logo,
            'text' => $text,
            'ink' => $colours['ink'],
            'paper' => $colours['paper'],
            'font' => self::fontFor($whole) ?? 'sans',
            'place' => preg_match(self::TOP_CAPTION, $whole) === 1 ? 'top' : 'bottom',
            'idea' => $rest !== '' ? $rest : $idea,
            'symbol' => $symbol,
            'outline' => false,
            'parts' => [],
        ], [...$looks, ...$partColours]);
    }

    /** [the words, the request without them] from the idea, else from the whole message; null when it names none */
    private static function find(string $idea, string $whole, bool $named): ?array
    {
        $found = self::words($idea, $named);
        if ($found === null && $whole !== $idea && ($inMessage = self::words($whole, $named)) !== null) {
            $found = [$inMessage[0], self::tidy((string) preg_replace('/'.preg_quote($inMessage[0], '/').'/iu', ' ', $idea, 1))];
        }

        return $found;
    }

    /**
     * What the image engine is asked to draw for the plan: one symbol for a logo ("a single clothing symbol", not "A
     * clothing brands", which draws a whole catalogue), or the picture without its words.
     */
    public static function drawing(array $plan): string
    {
        if ($plan['layout'] === self::LOGO && trim((string) ($plan['symbol'] ?? '')) !== '') {
            return 'a single '.$plan['symbol'].' symbol, one simple icon';
        }

        return $plan['idea'];
    }

    /**
     * Whether a change is about the words ("make the text red", "change the name to …", or, given the $words set,
     * "make the Co not filled") rather than the picture
     */
    public static function aboutWords(string $instruction, ?string $words = null): bool
    {
        return preg_match(self::ABOUT_WORDS, $instruction) === 1
            || ($words !== null && LetteringParts::read($instruction, $words)[1] !== []);
    }

    /**
     * The plan with the change asked for: new words ("change the name to Arbella", a quoted text), colours ("white on
     * black", "make it gold", "invert"), font ("use a serif font", "bolder"), case ("all caps"), outlined letters ("make
     * the Co not filled", "outline it") or part of the words in its own colour ("make the Co gold"). Null: no change.
     */
    public static function revise(array $plan, string $instruction): ?array
    {
        // Plans kept before outlines existed get their defaults, so those alone don't count as a change
        $plan = LetteringParts::apply($plan, []);
        $new = $plan;
        $text = trim($instruction, " \t\n.!?");
        // How the letters look and part colours are read first: "make the Co gold" would otherwise turn all the words
        // gold, and "make the Co not filled" would not be understood at all
        [$text, $looks] = LetteringParts::read($text, (string) $plan['text']);

        if (preg_match(self::QUOTED, $text, $m) === 1) {
            $new['text'] = trim(($m[1] ?? '') !== '' ? $m[1] : ($m[2] ?? ''));
        } elseif (preg_match('/\b(?:change|make|set|rename|replace|update)\s+(?:the\s+|it\s+)?(?:text|name|words?|headline|heading|title|caption|wording)?\s*(?:to|into|with|as)\s+(.{1,60})$/iu', $text, $m) === 1
            && ! self::onlyStyleWords($m[1])) {
            $new['text'] = trim($m[1]);
        } elseif (preg_match('/\b(?:text|name|it|words?)\s+(?:should\s+)?(?:say|read)s?\s+(.{1,60})$/iu', $text, $m) === 1) {
            $new['text'] = trim($m[1]);
        }

        if (preg_match('/\b(?:invert(?:ed)?|inverse|reverse(?:d)?|swap(?:ped)?|flip(?:ped)?)\b/iu', $text) === 1) {
            $new['ink'] = $plan['paper'] ?? self::DEFAULT_PAPER;
            $new['paper'] = $plan['ink'] ?? self::DEFAULT_INK;
        } else {
            $genericColourChange = preg_match('/\b(?:other|another|different|new)\s+(?:colou?rs?|palette)\b|\bcolou?rful\b|\bchange\s+(?:the\s+)?colou?rs?\b/iu', $text) === 1
                || preg_match('/\b(?:instead of|rather than|not)\s+(?:black\s+and\s+white|monochrome|b\s*&\s*w)\b/iu', $text) === 1;
            $colourText = $genericColourChange
                ? (string) preg_replace('/\b(?:other|another|different|new)\s+(?:colou?rs?|palette)\b|\bcolou?rful\b|\bchange\s+(?:the\s+)?colou?rs?\b|\b(?:black\s+and\s+white|monochrome|b\s*&\s*w)\b/iu', ' ', $text)
                : $text;
            $colours = self::colours($colourText);
            if ($genericColourChange && $colours['ink'] === null && $colours['paper'] === null) {
                $colours = self::ALTERNATE_COLOURS;
            }
            if ($colours['ink'] !== null) {
                $new['ink'] = $colours['ink'];
            }
            if ($colours['paper'] !== null) {
                $new['paper'] = $colours['paper'];
            }
        }

        if (($font = self::fontFor($text)) !== null) {
            $new['font'] = $font;
        } elseif (preg_match('/\bbold(?:er)?\b/iu', $text) === 1 && $plan['font'] === 'light') {
            $new['font'] = 'sans';
        }

        if (preg_match('/\b(?:upper\s*case|all\s+caps|caps|capitals?|capital\s+letters)\b/iu', $text) === 1) {
            $new['text'] = mb_strtoupper($new['text']);
        } elseif (preg_match('/\b(?:lower\s*case|small\s+letters)\b/iu', $text) === 1) {
            $new['text'] = mb_strtolower($new['text']);
        }

        // After a new name, so "change the name to Arbella and outline it" outlines Arbella
        $new = LetteringParts::apply($new, $looks);

        return $new['text'] !== '' && $new != $plan ? $new : null;
    }

    /** 'Typographic logo "1971co" in Poppins Bold, black on white': what was made, for the record */
    public static function describe(array $plan): string
    {
        $what = match ($plan['layout']) {
            self::WORDMARK => ($plan['logo'] ?? true) ? 'Typographic logo' : 'Typographic design',
            self::LOGO => 'Logo name',
            default => 'Words',
        };
        $colours = $plan['layout'] === self::CAPTION
            ? self::colourName($plan['ink'] ?? 'FFFFFF').' over the picture'
            : self::colourName($plan['ink'] ?? self::DEFAULT_INK).' on '.self::colourName($plan['paper'] ?? self::DEFAULT_PAPER);
        $looks = LetteringParts::describe($plan);

        return $what.' "'.$plan['text'].'" in '.self::fontLabel($plan['font']).', '.$colours.($looks !== '' ? ', '.$looks : '');
    }

    /** The colours words can be set in, by name, each colour once ("gold", not also "golden") */
    public static function colourNames(): array
    {
        return array_keys(array_unique(self::COLOURS));
    }

    /** The fonts words can be set in: key → label ("serif" → "DM Serif Display") */
    public static function fonts(): array
    {
        return array_map(fn (array $font) => $font['label'], self::FONTS);
    }

    public static function fontLabel(string $font): string
    {
        return self::FONTS[$font]['label'] ?? self::FONTS['sans']['label'];
    }

    /** "black", or the colour's code when it has no name here */
    public static function colourName(string $hex): string
    {
        $name = array_search(strtoupper($hex), self::COLOURS, true);

        return $name !== false ? (string) $name : '#'.strtolower($hex);
    }

    /**
     * A typographic logo: the words alone, in the font and colours of the plan, as PNG (crisp edges):
     * { bytes, mime, extension, width, height }; null when no font can be found.
     */
    public static function wordmark(array $plan, int $width, int $height): ?array
    {
        $font = self::fontFile($plan['font']);
        if ($font === null) {
            return null;
        }
        $paper = self::rgb($plan['paper'] ?? self::DEFAULT_PAPER);
        $ink = self::rgb($plan['ink'] ?? self::contrast($paper));
        $canvas = self::canvas($width, $height, $paper);

        $tracking = self::FONTS[$plan['font']]['tracking'] ?? 0.03;
        self::line($canvas, $font, $plan['text'], $tracking, $width / 2, $height / 2, $width * 0.80, $height * 0.22, $ink, looks: LetteringParts::looks($plan, $plan['text']));

        return self::encode($canvas, 'png');
    }

    /**
     * A drawn picture with the words of the plan: set under the symbol (LOGO, as PNG) or over the picture (CAPTION, as
     * JPEG), at $width x $height. Null when the picture can't be read or no font can be found.
     */
    public static function apply(string $bytes, array $plan, int $width, int $height): ?array
    {
        $font = self::fontFile($plan['font']);
        $picture = @imagecreatefromstring($bytes);
        if ($font === null || $picture === false) {
            return null;
        }

        return $plan['layout'] === self::LOGO
            ? self::encode(self::underSymbol($picture, $plan, $font, $width, $height), 'png')
            : self::encode(self::overPicture($picture, $plan, $font, $width, $height), 'jpg');
    }

    /**
     * Ink and paper colours named in the words: "white on black", "red text", "black background", "black and white"
     * (the light one is the paper), "gold and black" (the dark one is the paper), "white logo" (on black).
     * $loose = false: only colours said to be the words' or the background's count, not any colour named.
     *
     * @return array{ink: ?string, paper: ?string}
     */
    public static function colours(string $text, bool $loose = true): array
    {
        $c = '('.self::colourPattern().')';
        $thing = '(?:text|letters?|lettering|font|words?|name|type|ink|logo|wordmark)';
        $ground = '(?:background|backdrop|base|bg|paper|canvas)';

        if (preg_match('/\b'.$c.'(?:\s+'.$thing.')?\s+on\s+(?:a\s+|an\s+|the\s+)?'.$c.'\b/iu', $text, $m) === 1) {
            return ['ink' => self::hex($m[1]), 'paper' => self::hex($m[2])];
        }

        $ink = null;
        $paper = null;
        if (preg_match('/\b'.$c.'\s+'.$ground.'\b/iu', $text, $m) === 1
            || preg_match('/\b'.$ground.'\s+(?:colou?r\s+)?(?:is\s+|in\s+|of\s+|to\s+|should\s+be\s+|as\s+)?'.$c.'\b/iu', $text, $m) === 1) {
            $paper = self::hex($m[1]);
        }
        if (preg_match('/\b'.$c.'\s+(?:colou?red\s+)?'.$thing.'\b/iu', $text, $m) === 1
            || preg_match('/\b'.$thing.'\s+(?:colou?r\s+)?(?:is\s+|in\s+|of\s+|to\s+|should\s+be\s+|as\s+)?'.$c.'\b/iu', $text, $m) === 1) {
            $ink = self::hex($m[1]);
        }
        if (! $loose) {
            return ['ink' => $ink, 'paper' => $paper];
        }

        preg_match_all('/\b'.$c.'\b/iu', $text, $all);
        $rest = array_values(array_unique(array_filter(
            array_map(fn (string $name) => self::hex($name), $all[1]),
            fn (string $hex) => $hex !== $ink && $hex !== $paper,
        )));

        if ($ink === null && $paper === null) {
            if (count($rest) >= 2) {
                [$a, $b] = $rest;
                if (self::isLight($a) || self::isLight($b)) {
                    $paper = self::isLight($b) ? $b : $a;
                    $ink = $paper === $a ? $b : $a;
                } elseif (self::isDark($a) !== self::isDark($b)) {
                    $paper = self::isDark($a) ? $a : $b;
                    $ink = $paper === $a ? $b : $a;
                } else {
                    $ink = $a;
                }
            } elseif (count($rest) === 1) {
                $ink = $rest[0];
                $paper = self::isLight($rest[0]) ? self::DEFAULT_INK : null;
            }
        } elseif ($ink === null) {
            $ink = $rest[0] ?? null;
        } elseif ($paper === null) {
            $light = array_values(array_filter($rest, fn (string $hex) => self::isLight($hex)));
            $paper = $light[0] ?? null;
        }

        return ['ink' => $ink, 'paper' => $paper];
    }

    // ---- reading the request -------------------------------------------------------------------------------------

    /** [the words, the request without them], or null when the request asks for no words */
    /**
     * All the idea shows is a name with letters and digits ("pencil sketch of 1971CO"): a name the image engine would
     * draw as shapeless marks, so it is set as words instead
     */
    private static function onlyAName(string $idea): bool
    {
        $rest = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace([self::LOGO_FILLER, self::MEDIUM_WORDS, self::SHAPE_WORDS], ' ', $idea)));
        if ($rest === '' || str_contains($rest, ' ')) {
            return false;
        }

        return preg_match(self::ALNUM_NAME, $rest) === 1 && preg_match(self::NOT_A_NAME, $rest) !== 1;
    }

    private static function words(string $idea, bool $logo): ?array
    {
        if (preg_match(self::QUOTED, $idea, $m, PREG_OFFSET_CAPTURE) === 1) {
            $text = ($m[1][0] ?? '') !== '' ? $m[1][0] : ($m[2][0] ?? '');

            return self::found($text, self::cut($idea, $m[0][1], strlen($m[0][0])));
        }

        if (preg_match(self::SAYS, $idea, $m, PREG_OFFSET_CAPTURE) === 1) {
            $text = self::tokens($m[1][0], ['in', 'on', 'at', 'with', 'using', 'written', 'under', 'over', 'above', 'below', 'across', 'and', 'for'], 8, false);
            if ($text !== '') {
                return self::found($text, self::cut($idea, $m[0][1], strlen($m[0][0])));
            }
        }

        if (preg_match(self::CALLED, $idea, $m, PREG_OFFSET_CAPTURE) === 1) {
            $text = self::tokens($m[1][0], self::STOP, 4, false);
            if ($text !== '') {
                return self::found($text, self::cut($idea, $m[0][1], strlen($m[0][0])));
            }
        }

        if (! $logo) {
            return null;
        }

        // A logo's name: "for 1971co", "for Arbella Fashion" (lower-case words are taken as a description: "for a
        // coffee shop"), then a name with digits anywhere ("1971co A clothing brands")
        if (preg_match_all(self::FOR_NAME, $idea, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) > 0) {
            foreach ($all as $m) {
                $text = self::tokens($m[1][0], ['a', 'an', 'the', 'for', 'with', 'in', 'on', 'at', 'and', 'or'], 4, true);
                if ($text !== '') {
                    $at = $m[1][1] + (int) strpos($m[1][0], $text);

                    return self::found($text, self::cut($idea, $at, strlen($text)));
                }
            }
        }

        if (preg_match_all(self::ALNUM_NAME, $idea, $all, PREG_OFFSET_CAPTURE) > 0) {
            foreach ($all[0] as [$text, $at]) {
                if (preg_match(self::NOT_A_NAME, $text) !== 1) {
                    return self::found($text, self::cut($idea, $at, strlen($text)));
                }
            }
        }

        return null;
    }

    /**
     * The first words of $tail, up to $max, stopping at a word in $stop. $namesOnly: only words written like a name
     * (with a digit, or a capital letter: "1971co", "Arbella") count.
     */
    private static function tokens(string $tail, array $stop, int $max, bool $namesOnly): string
    {
        $kept = [];
        foreach (preg_split('/\s+/u', trim($tail)) ?: [] as $word) {
            $bare = trim($word, " \t\"'“”.,;:!?()");
            if ($bare === '' || count($kept) >= $max) {
                break;
            }
            $lower = mb_strtolower($bare);
            $namelike = preg_match('/\d/u', $bare) === 1 || preg_match('/^\p{Lu}/u', $bare) === 1;
            if ($namesOnly ? (! $namelike || in_array($lower, ['a', 'an', 'the', 'i'], true)) : in_array($lower, $stop, true)) {
                break;
            }
            if ($namesOnly && preg_match(self::NOT_A_NAME, $bare) === 1) {
                break;
            }
            $kept[] = $bare;
        }

        return implode(' ', $kept);
    }

    private static function found(string $text, string $rest): ?array
    {
        $text = trim(self::squash($text), " \t\"'“”.,;:");
        if ($text === '' || mb_strlen($text) > 80) {
            return null;
        }

        return [$text, self::tidy($rest)];
    }

    /** $text without $length bytes at $at */
    private static function cut(string $text, int $at, int $length): string
    {
        return substr($text, 0, $at).' '.substr($text, $at + $length);
    }

    /** The request once the words are out: no dangling "for", "that says", "called" */
    private static function tidy(string $text): string
    {
        $text = (string) preg_replace('/\b(?:that\s+)?(?:says|saying|reads|reading|written(?:\s+on\s+it)?)\b|\b(?:with\s+)?(?:the\s+)?(?:text|words|headline|heading|title|caption|tagline|slogan)\b\s*:?|\bwith\s+(?:the\s+)?name\b|\b(?:called|named)\b/iu', ' ', $text);
        // "in red letters": how the words look, not the picture
        $text = (string) preg_replace('/\bin\s+(?:(?:'.self::colourPattern().')\s+)?(?:bold\s+)?(?:letters|lettering|font|type|text)\b/iu', ' ', $text);
        $text = self::squash($text);
        $text = (string) preg_replace('/\b(?:for|of|with)\s*(?=[,.;]|$)/iu', '', $text);

        return trim(self::squash($text), " \t,.;:-");
    }

    private static function withoutColours(string $text): string
    {
        return (string) preg_replace('/\b(?:'.self::colourPattern().')\b/iu', ' ', $text);
    }

    private static function onlyStyleWords(string $text): bool
    {
        return trim((string) preg_replace('/\b(?:'.self::colourPattern().'|serif|sans|bold|bolder|heavy|thin|condensed|uppercase|lowercase|caps|font|colou?rs?|it|the|a|an)\b/iu', '', $text), " \t.,!?-") === '';
    }

    private static function fontFor(string $text): ?string
    {
        foreach (self::FONT_HINTS as $font => $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return $font;
            }
        }

        return null;
    }

    /** The colour names known here, as a regex alternation (longest first: "sky blue" before "blue") */
    public static function colourPattern(): string
    {
        static $pattern = null;
        if ($pattern === null) {
            $names = array_keys(self::COLOURS);
            usort($names, fn (string $a, string $b) => strlen($b) <=> strlen($a));
            $pattern = implode('|', array_map(fn (string $n) => str_replace(' ', '[\s-]+', preg_quote($n, '/')), $names));
        }

        return $pattern;
    }

    /** "navy blue" → "14213D" (black for a name not known here) */
    public static function hex(string $name): string
    {
        $key = (string) preg_replace('/[\s-]+/u', ' ', mb_strtolower(trim($name)));

        return self::COLOURS[$key] ?? self::DEFAULT_INK;
    }

    private static function luminance(string $hex): float
    {
        [$r, $g, $b] = self::rgb($hex);

        return (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) / 255;
    }

    private static function isLight(string $hex): bool
    {
        return self::luminance($hex) > 0.75;
    }

    private static function isDark(string $hex): bool
    {
        return self::luminance($hex) < 0.2;
    }

    private static function squash(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    // ---- drawing -------------------------------------------------------------------------------------------------

    /** The name under a drawn symbol: the symbol cut from its background, on the paper colour, the name below */
    private static function underSymbol(GdImage $picture, array $plan, string $font, int $width, int $height): GdImage
    {
        $ground = self::groundColour($picture);
        // The engine's near-white background becomes clean white
        $paper = match (true) {
            $plan['paper'] !== null => self::rgb($plan['paper']),
            self::luminance(self::code($ground)) > 0.8 => [255, 255, 255],
            default => $ground,
        };
        $ink = self::rgb($plan['ink'] ?? self::contrast($paper));
        // "a white logo" on the engine's white background: the paper turns dark so the name can be read
        if ($plan['paper'] === null && abs(self::luminance(self::code($ink)) - self::luminance(self::code($paper))) < 0.3) {
            $paper = self::rgb(self::contrast($ink));
        }
        $canvas = self::canvas($width, $height, $paper);

        [$symbol, [$x, $y, $w, $h]] = self::knockout($picture, $ground, $paper);
        $scale = min(($width * 0.62) / $w, ($height * 0.54) / $h);
        $sw = (int) round($w * $scale);
        $sh = (int) round($h * $scale);
        imagecopyresampled($canvas, $symbol, (int) round(($width - $sw) / 2), (int) round($height * 0.37 - $sh / 2), $x, $y, $sw, $sh, $w, $h);

        $tracking = self::FONTS[$plan['font']]['tracking'] ?? 0.03;
        self::line($canvas, $font, $plan['text'], $tracking, $width / 2, $height * 0.81, $width * 0.78, $height * 0.10, $ink, looks: LetteringParts::looks($plan, $plan['text']));

        return $canvas;
    }

    /** The words over the picture, on a soft band at its top or bottom so they can be read on anything */
    private static function overPicture(GdImage $picture, array $plan, string $font, int $width, int $height): GdImage
    {
        $canvas = self::canvas($width, $height, [255, 255, 255]);
        $pw = imagesx($picture);
        $ph = imagesy($picture);
        $scale = max($width / $pw, $height / $ph);
        $cw = (int) round($width / $scale);
        $ch = (int) round($height / $scale);
        imagecopyresampled($canvas, $picture, 0, 0, intdiv($pw - $cw, 2), intdiv($ph - $ch, 2), $width, $height, $cw, $ch);

        $ink = self::rgb($plan['ink'] ?? 'FFFFFF');
        $band = self::luminance(self::code($ink)) > 0.5 ? [0, 0, 0] : [255, 255, 255];
        $lines = self::wrap($font, $plan['text'], $width * 0.86, $height * 0.11);
        $bandHeight = (int) round($height * (count($lines) > 1 ? 0.42 : 0.32));
        $top = $plan['place'] === 'top';

        imagealphablending($canvas, true);
        for ($i = 0; $i < $bandHeight; $i++) {
            // From clear at the band's inner edge to 75% at the picture's edge
            $strength = min(1.0, ($bandHeight - $i) / $bandHeight * 1.5);
            $alpha = (int) round(127 - 95 * $strength);
            $y = $top ? $i : $height - 1 - $i;
            imageline($canvas, 0, $y, $width - 1, $y, imagecolorallocatealpha($canvas, $band[0], $band[1], $band[2], $alpha));
        }

        $lineHeight = $height * 0.11;
        $gap = $lineHeight * 0.35;
        $block = count($lines) * $lineHeight + (count($lines) - 1) * $gap;
        $start = $top ? $height * 0.07 : $height * 0.93 - $block;
        $tracking = self::FONTS[$plan['font']]['tracking'] ?? 0.03;
        $size = min(array_map(fn (string $line) => self::fitSize($font, $line, $tracking, $width * 0.86, $lineHeight), $lines));
        $from = 0;
        foreach ($lines as $n => $line) {
            $cy = $start + $n * ($lineHeight + $gap) + $lineHeight / 2;
            // Where the line starts in the words, for the parts that look different
            $at = mb_strpos($plan['text'], $line, $from);
            $at = $at === false ? $from : $at;
            $from = $at + mb_strlen($line);
            self::line($canvas, $font, $line, $tracking, $width / 2, $cy, $width * 0.86, $lineHeight, $ink, $size, $band, LetteringParts::looks($plan, $line, $at));
        }

        return $canvas;
    }

    /**
     * One line of words, centred on ($cx, $cy), as big as fits $maxWidth x $maxHeight (or at $size), with tracking.
     * $looks: how each letter looks, when they don't all look alike (LetteringParts::looks).
     */
    private static function line(GdImage $canvas, string $font, string $text, float $tracking, float $cx, float $cy, float $maxWidth, float $maxHeight, array $ink, ?float $size = null, ?array $shadow = null, ?array $looks = null): void
    {
        $size ??= self::fitSize($font, $text, $tracking, $maxWidth, $maxHeight);
        $space = $tracking * $size;
        [$width, $top, $bottom, $left] = self::measure($font, $size, $text, $space);
        $x = $cx - $width / 2 - $left;
        $baseline = $cy - ($top + $bottom) / 2;

        imagealphablending($canvas, true);
        if ($looks !== null) {
            self::drawLooks($canvas, $font, $size, $text, $space, $x, $baseline, $ink, $looks, $shadow);

            return;
        }
        if ($shadow !== null) {
            $offset = max(1, (int) round($size / 40));
            self::draw($canvas, $font, $size, $text, $space, $x + $offset, $baseline + $offset, imagecolorallocatealpha($canvas, $shadow[0], $shadow[1], $shadow[2], 70));
        }
        self::draw($canvas, $font, $size, $text, $space, $x, $baseline, imagecolorallocate($canvas, $ink[0], $ink[1], $ink[2]));
    }

    /** The font size at which the words fill $maxWidth x $maxHeight (height measured with a capital H, so "co" is not made huge) */
    private static function fitSize(string $font, string $text, float $tracking, float $maxWidth, float $maxHeight): float
    {
        $probe = 100.0;
        [$width, $top, $bottom] = self::measure($font, $probe, $text, $tracking * $probe);
        $height = $bottom - $top;
        if ($width <= 0 || $height <= 0) {
            return 12.0;
        }

        return max(6.0, $probe * min($maxWidth / $width, $maxHeight / $height));
    }

    /** [width, top, bottom, left] of the words at $size, $space pixels between letters; top and bottom from the baseline */
    private static function measure(string $font, float $size, string $text, float $space): array
    {
        $box = imagettfbbox($size, 0, $font, $text);
        $capital = imagettfbbox($size, 0, $font, 'H');
        $width = ($box[2] - $box[0]) + max(0, mb_strlen($text) - 1) * $space;

        return [
            $width,
            min($box[5], $box[7], $capital[5], $capital[7]),
            max($box[1], $box[3], 0),
            $box[0],
        ];
    }

    /** Draws the words letter by letter when they are spaced out, keeping the font's own spacing between letters */
    private static function draw(GdImage $canvas, string $font, float $size, string $text, float $space, float $x, float $baseline, int $colour): void
    {
        if (abs($space) < 0.5) {
            imagettftext($canvas, $size, 0, (int) round($x), (int) round($baseline), $colour, $font, $text);

            return;
        }

        $capital = imagettfbbox($size, 0, $font, 'H');
        $prefix = '';
        foreach (mb_str_split($text) as $n => $letter) {
            // How far the pen has moved after the letters so far: measured with an H after them, so the last
            // letter's own right edge does not count
            $advance = 0.0;
            if ($prefix !== '') {
                $box = imagettfbbox($size, 0, $font, $prefix.'H');
                $advance = $box[2] - $capital[2];
            }
            imagettftext($canvas, $size, 0, (int) round($x + $advance + $n * $space), (int) round($baseline), $colour, $font, $letter);
            $prefix .= $letter;
        }
    }

    /**
     * Draws the words letter by letter, each in its own look: filled letters as draw() does, outlined ones as their
     * outline only (with the shadow under it), each in its own colour
     */
    private static function drawLooks(GdImage $canvas, string $font, float $size, string $text, float $space, float $x, float $baseline, array $ink, array $looks, ?array $shadow): void
    {
        $letters = mb_str_split($text);
        $capital = imagettfbbox($size, 0, $font, 'H');
        $xs = [];
        $prefix = '';
        foreach ($letters as $n => $letter) {
            $advance = 0.0;
            if ($prefix !== '') {
                $box = imagettfbbox($size, 0, $font, $prefix.'H');
                $advance = $box[2] - $capital[2];
            }
            $xs[$n] = (int) round($x + $advance + $n * $space);
            $prefix .= $letter;
        }
        $y = (int) round($baseline);
        $offset = max(1, (int) round($size / 40));
        // The outline's width: about 1/20 of a capital's height, so the inside of a bold letter stays open
        $stroke = max(2, (int) round(abs($capital[7] - $capital[1]) * 0.05));

        $filled = [];
        $outlined = [];
        foreach ($letters as $n => $letter) {
            if (trim($letter) === '') {
                continue;
            }
            $colour = ($looks[$n]['ink'] ?? null) !== null ? self::rgb($looks[$n]['ink']) : $ink;
            if ($looks[$n]['outline'] ?? false) {
                $outlined[self::code($colour)][] = $n;
            } else {
                $filled[] = [$n, $colour];
            }
        }

        // All the shadows first, so none falls on a letter
        if ($shadow !== null) {
            $shade = imagecolorallocatealpha($canvas, $shadow[0], $shadow[1], $shadow[2], 70);
            foreach ($filled as [$n]) {
                imagettftext($canvas, $size, 0, $xs[$n] + $offset, $y + $offset, $shade, $font, $letters[$n]);
            }
            foreach ($outlined as $indexes) {
                self::outline($canvas, $font, $size, $letters, $indexes, $xs, $y, $stroke, $shadow, 0.45, $offset);
            }
        }
        foreach ($filled as [$n, $colour]) {
            imagettftext($canvas, $size, 0, $xs[$n], $y, imagecolorallocate($canvas, $colour[0], $colour[1], $colour[2]), $font, $letters[$n]);
        }
        foreach ($outlined as $code => $indexes) {
            self::outline($canvas, $font, $size, $letters, $indexes, $xs, $y, $stroke, self::rgb((string) $code), 1.0);
        }
    }

    /**
     * The outline of some letters, blended onto the canvas: their filled shape (set in a mask) less the same shape
     * shrunk by $stroke pixels, so the letters keep their size and their inside shows what is under them
     */
    private static function outline(GdImage $canvas, string $font, float $size, array $letters, array $indexes, array $xs, int $baseline, int $stroke, array $colour, float $opacity, int $shift = 0): void
    {
        // The letters' box, with room for the anti-aliased edge
        $x0 = PHP_INT_MAX;
        $y0 = PHP_INT_MAX;
        $x1 = PHP_INT_MIN;
        $y1 = PHP_INT_MIN;
        foreach ($indexes as $n) {
            $box = imagettfbbox($size, 0, $font, $letters[$n]);
            $x0 = min($x0, $xs[$n] + min($box[0], $box[6]));
            $x1 = max($x1, $xs[$n] + max($box[2], $box[4]));
            $y0 = min($y0, $baseline + min($box[5], $box[7]));
            $y1 = max($y1, $baseline + max($box[1], $box[3]));
        }
        $x0 -= 3;
        $y0 -= 3;
        $w = $x1 - $x0 + 7;
        $h = $y1 - $y0 + 7;
        if ($w <= 0 || $h <= 0 || $w * $h > 4_000_000) {
            return;
        }

        $mask = imagecreatetruecolor($w, $h);
        imagefill($mask, 0, 0, imagecolorallocate($mask, 0, 0, 0));
        $white = imagecolorallocate($mask, 255, 255, 255);
        foreach ($indexes as $n) {
            imagettftext($mask, $size, 0, $xs[$n] - $x0, $baseline - $y0, $white, $font, $letters[$n]);
        }
        $cover = [];
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $cover[] = (imagecolorat($mask, $x, $y) >> 16) & 0xFF;
            }
        }
        $inner = self::erode($cover, $w, $h, $stroke);

        $cw = imagesx($canvas);
        $ch = imagesy($canvas);
        foreach ($cover as $p => $value) {
            $a = ($value - $inner[$p]) / 255 * $opacity;
            if ($a <= 0) {
                continue;
            }
            $cx = $x0 + $p % $w + $shift;
            $cy = $y0 + intdiv($p, $w) + $shift;
            if ($cx < 0 || $cy < 0 || $cx >= $cw || $cy >= $ch) {
                continue;
            }
            $under = imagecolorat($canvas, $cx, $cy);
            imagesetpixel($canvas, $cx, $cy,
                ((int) round((($under >> 16) & 0xFF) * (1 - $a) + $colour[0] * $a) << 16)
                | ((int) round((($under >> 8) & 0xFF) * (1 - $a) + $colour[1] * $a) << 8)
                | (int) round(($under & 0xFF) * (1 - $a) + $colour[2] * $a));
        }
    }

    /**
     * The shape shrunk by about $radius pixels in every direction: a square, then a diamond, together an octagon (near
     * enough to a circle that the outline is as thick on the curves as on the stems)
     *
     * @param  list<int>  $cover  0-255 per pixel, row by row
     * @return list<int>
     */
    private static function erode(array $cover, int $w, int $h, int $radius): array
    {
        $square = (int) round($radius * 0.414);
        $diamond = $radius - $square;

        if ($square > 0) {
            foreach ([[1, $w], [$w, $h]] as [$step, $length]) {
                $out = $cover;
                foreach ($cover as $p => $value) {
                    if ($value === 0) {
                        continue;
                    }
                    $at = $step === 1 ? $p % $w : intdiv($p, $w);
                    if ($at < $square || $at + $square >= $length) {
                        $out[$p] = 0;

                        continue;
                    }
                    $min = $value;
                    for ($i = -$square; $i <= $square && $min > 0; $i++) {
                        $min = min($min, $cover[$p + $i * $step]);
                    }
                    $out[$p] = $min;
                }
                $cover = $out;
            }
        }

        for ($k = 0; $k < $diamond; $k++) {
            $out = $cover;
            foreach ($cover as $p => $value) {
                if ($value === 0) {
                    continue;
                }
                $x = $p % $w;
                if ($x === 0 || $x === $w - 1 || $p < $w || $p >= $w * ($h - 1)) {
                    $out[$p] = 0;

                    continue;
                }
                $out[$p] = min($value, $cover[$p - 1], $cover[$p + 1], $cover[$p - $w], $cover[$p + $w]);
            }
            $cover = $out;
        }

        return $cover;
    }

    /** The words on one line, or on two when one line would make them small */
    private static function wrap(string $font, string $text, float $maxWidth, float $lineHeight): array
    {
        $words = preg_split('/\s+/u', trim($text)) ?: [$text];
        if (count($words) < 2) {
            return [$text];
        }
        [$width] = self::measure($font, 100.0, $text, 0);
        [, $top, $bottom] = self::measure($font, 100.0, 'H', 0);
        $atFullHeight = $width * ($lineHeight / max(1, $bottom - $top));
        if ($atFullHeight <= $maxWidth * 1.5) {
            return [$text];
        }

        $best = [$text];
        $bestWidth = INF;
        for ($i = 1; $i < count($words); $i++) {
            $lines = [implode(' ', array_slice($words, 0, $i)), implode(' ', array_slice($words, $i))];
            $widest = max(array_map(fn (string $line) => self::measure($font, 100.0, $line, 0)[0], $lines));
            if ($widest < $bestWidth) {
                $best = $lines;
                $bestWidth = $widest;
            }
        }

        return $best;
    }

    /** The picture's background: the most common colour along its edges (corners alone can be part of the drawing) */
    private static function groundColour(GdImage $picture): array
    {
        $w = imagesx($picture);
        $h = imagesy($picture);
        $buckets = [];
        $edge = function (int $x, int $y) use ($picture, &$buckets): void {
            $rgb = imagecolorat($picture, $x, $y);
            $key = ((($rgb >> 20) & 0xF) << 8) | ((($rgb >> 12) & 0xF) << 4) | (($rgb >> 4) & 0xF);
            $buckets[$key][] = $rgb;
        };
        for ($x = 0; $x < $w; $x += 2) {
            $edge($x, 0);
            $edge($x, $h - 1);
        }
        for ($y = 0; $y < $h; $y += 2) {
            $edge(0, $y);
            $edge($w - 1, $y);
        }
        uasort($buckets, fn (array $a, array $b) => count($b) <=> count($a));
        $common = reset($buckets) ?: [0xFFFFFF];
        $sum = [0, 0, 0];
        foreach ($common as $rgb) {
            $sum[0] += ($rgb >> 16) & 0xFF;
            $sum[1] += ($rgb >> 8) & 0xFF;
            $sum[2] += $rgb & 0xFF;
        }

        return array_map(fn (int $v) => (int) round($v / count($common)), $sum);
    }

    /**
     * [the picture with its background in the paper colour, [x, y, width, height] of the symbol]. The background is
     * what reaches the picture's edges in about the ground colour (a flood fill), so white inside the symbol stays.
     */
    private static function knockout(GdImage $picture, array $ground, array $paper): array
    {
        $w = imagesx($picture);
        $h = imagesy($picture);
        $out = imagecreatetruecolor($w, $h);
        imagecopy($out, $picture, 0, 0, 0, 0, $w, $h);

        $background = str_repeat("\0", $w * $h);
        $queue = [];
        $near = fn (int $x, int $y) => self::distance(imagecolorat($picture, $x, $y), $ground) < 56;
        for ($x = 0; $x < $w; $x++) {
            foreach ([0, $h - 1] as $y) {
                if ($background[$y * $w + $x] === "\0" && $near($x, $y)) {
                    $background[$y * $w + $x] = "\1";
                    $queue[] = $y * $w + $x;
                }
            }
        }
        for ($y = 0; $y < $h; $y++) {
            foreach ([0, $w - 1] as $x) {
                if ($background[$y * $w + $x] === "\0" && $near($x, $y)) {
                    $background[$y * $w + $x] = "\1";
                    $queue[] = $y * $w + $x;
                }
            }
        }
        for ($i = 0; $i < count($queue); $i++) {
            $at = $queue[$i];
            $x = $at % $w;
            $y = intdiv($at, $w);
            foreach ([[$x - 1, $y], [$x + 1, $y], [$x, $y - 1], [$x, $y + 1]] as [$nx, $ny]) {
                if ($nx >= 0 && $ny >= 0 && $nx < $w && $ny < $h && $background[$ny * $w + $nx] === "\0" && $near($nx, $ny)) {
                    $background[$ny * $w + $nx] = "\1";
                    $queue[] = $ny * $w + $nx;
                }
            }
        }

        $fill = ($paper[0] << 16) | ($paper[1] << 8) | $paper[2];
        $minX = $w;
        $minY = $h;
        $maxX = -1;
        $maxY = -1;
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                if ($background[$y * $w + $x] === "\1") {
                    imagesetpixel($out, $x, $y, $fill);

                    continue;
                }
                $minX = min($minX, $x);
                $maxX = max($maxX, $x);
                $minY = min($minY, $y);
                $maxY = max($maxY, $y);
            }
        }

        // Nothing found, or the drawing fills the whole picture: all of it
        if ($maxX < 0 || ($maxX - $minX) < $w / 20 || ($maxY - $minY) < $h / 20) {
            return [$out, [0, 0, $w, $h]];
        }
        $pad = (int) round(max($maxX - $minX, $maxY - $minY) * 0.04);
        $x0 = max(0, $minX - $pad);
        $y0 = max(0, $minY - $pad);

        return [$out, [$x0, $y0, min($w, $maxX + $pad + 1) - $x0, min($h, $maxY + $pad + 1) - $y0]];
    }

    private static function distance(int $rgb, array $colour): int
    {
        return abs((($rgb >> 16) & 0xFF) - $colour[0]) + abs((($rgb >> 8) & 0xFF) - $colour[1]) + abs(($rgb & 0xFF) - $colour[2]);
    }

    private static function canvas(int $width, int $height, array $colour): GdImage
    {
        $canvas = imagecreatetruecolor($width, $height);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, $colour[0], $colour[1], $colour[2]));
        imagealphablending($canvas, true);

        return $canvas;
    }

    /** Dark ink on light paper, white on dark */
    private static function contrast(array $paper): string
    {
        return (0.2126 * $paper[0] + 0.7152 * $paper[1] + 0.0722 * $paper[2]) / 255 > 0.5 ? self::DEFAULT_INK : 'FFFFFF';
    }

    /** [r, g, b] → "C9A227" */
    private static function code(array $rgb): string
    {
        return sprintf('%02X%02X%02X', $rgb[0], $rgb[1], $rgb[2]);
    }

    /** @return array{0: int, 1: int, 2: int} */
    private static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    private static function fontFile(string $font): ?string
    {
        $file = dirname(__DIR__, 3).'/resources/fonts/'.(self::FONTS[$font]['file'] ?? self::FONTS['sans']['file']);
        if (is_file($file)) {
            return $file;
        }
        foreach (self::SYSTEM_FONTS as $system) {
            if (is_file($system)) {
                return $system;
            }
        }

        return null;
    }

    /** @return array{bytes: string, mime: string, extension: string, width: int, height: int} */
    private static function encode(GdImage $image, string $format): array
    {
        ob_start();
        $format === 'png' ? imagepng($image, null, 6) : imagejpeg($image, null, 90);
        $bytes = (string) ob_get_clean();

        return [
            'bytes' => $bytes,
            'mime' => $format === 'png' ? 'image/png' : 'image/jpeg',
            'extension' => $format,
            'width' => imagesx($image),
            'height' => imagesy($image),
        ];
    }
}
