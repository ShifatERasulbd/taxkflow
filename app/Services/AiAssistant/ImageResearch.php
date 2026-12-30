<?php

namespace App\Services\AiAssistant;

use App\Services\Writing\LocalModelWriter;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Looks up on the web what the picture maker doesn't understand, so it can still do what was asked:
 *  - things in a picture that the image engine has not learned. Stable Diffusion has no word for "jamdani" or "nakshi
 *    kantha" and draws a guess. Their Wikipedia text is turned by the local model into how they look ("an
 *    embroidered quilt of old cloth with running-stitch motifs"), and that goes into the prompt.
 *  - a change to lettering in words that Lettering can't read ("use Didot", "make it look like the Supreme logo"). The
 *    local model picks the closest of the app's fonts and colours from what the web says.
 * The engine's own word list (its tokenizer's vocab.json) tells which words it knows. Only the words looked up leave
 * this server (WebSearch), never the person's message. No AI service is used: the web gives text, the local model
 * reads it.
 */
final class ImageResearch
{
    private const MAX_TERMS = 2;

    /** Words of a look, at most: Stable Diffusion reads 77 tokens of a prompt, and the style's words come after it */
    private const LOOK_WORDS = 14;

    /** Seconds the request must have left to look anything up, so the reply still comes in time */
    private const MIN_SECONDS = 25;

    /** A look is kept this long: what a jamdani looks like doesn't change */
    private const KEEP_LOOK = 30 * 86400;

    /** Words the engine lacks but needs no help with: the app's own style words */
    private const SKIP = ['typographic', 'typography', 'wordmark', 'wordmarks', 'photorealistic', 'lineart', 'watercolour', 'watercolours'];

    /**
     * 1 "like the Supreme logo", "in the style of Coca-Cola", "inspired by Nike"; 2 "use the Didot font"; 3 "Bauhaus
     * style" (a name with a capital before "style", "font", "logo"); 4 "use Helvetica", "set it in Futura" (a name
     * with a capital after "use", "in")
     */
    private const REFERENCE = '/\b(?i:like|style\s+of|similar\s+to|inspired\s+by|resembl(?:e|es|ing)|in\s+the\s+manner\s+of)\s+(?i:the\s+|a\s+|an\s+)?([\p{L}\d][\p{L}\d\'’&.\-]*(?:\s+[\p{L}\d][\p{L}\d\'’&.\-]*){0,3})'
        .'|\b(?i:use|in|with|set\s+in|to)\s+(?i:the\s+|a\s+)?([\p{L}\d][\p{L}\d\'’&.\-]*(?:\s+[\p{L}\d][\p{L}\d\'’&.\-]*)?\s+(?i:font|typeface|type|lettering))\b'
        .'|(?<![\p{L}\d])(\p{Lu}[\p{L}\d\'’&.\-]*(?:\s+\p{Lu}[\p{L}\d\'’&.\-]*)?\s+(?i:style|look|font|typeface|logo|brand))\b'
        .'|\b(?i:use|set\s+(?:it\s+)?in|switch\s+to|change\s+(?:the\s+)?font\s+to|in)\s+(?i:the\s+)?(\p{Lu}[\p{L}\d\'’&.\-]*(?:\s+\p{Lu}[\p{L}\d\'’&.\-]*)?)(?![\p{L}\d])/u';

    /** What each kind of reference is searched with, when no word after the name says ("Didot font" → typeface) */
    private const REFERENCE_HINTS = [1 => 'logo', 2 => 'logo', 3 => '', 4 => 'typeface'];

    /** What follows a name in a reference and is not part of it: "the Supreme logo" → Supreme, and the first such word is its hint */
    private const AFTER_NAME = '/\s+(logos?|brand|font|typeface|type|style|look|lettering|letters|text|design|one|version|please|but|and|with|in|on|for|colou?rs?)\b.*$/iu';

    /** Hints worth searching with: "Supreme logo" finds the brand, "Didot font" the typeface */
    private const HINTS = ['logo' => 'logo', 'logos' => 'logo', 'brand' => 'brand', 'font' => 'typeface', 'typeface' => 'typeface', 'type' => 'typeface', 'lettering' => 'typeface'];

    /** Words that say a look is a look, true of anything: left out when checking a look keeps to its page */
    private const PLAIN_LOOK = '/\b(?:cloth|fabric|material|textile|pattern(?:s|ed)?|designs?|motifs?|intricate|ornate|decorative|detailed|traditional|colou?rful|bright|vivid|small|large|big|round|flat|long|thin|thick|shaped?|shapes|made|style|looking|piece|pieces|various|different|often|usually|typically|with|and|or|of|in|on)\b/iu';

    /** References that are plain style words, which the web can't help with: "like bold", "in a modern style" */
    private const PLAIN = '/^(?:bold|bolder|thin|thinner|big|bigger|small|smaller|modern|simple|classic|elegant|clean|minimal|fancy|cool|nice|cute|old|new|vintage|retro|handwritten|cursive|script|italic|that|this|it|before|mine|yours|serif|sans|sans[\s-]serif|normal|regular|same)$/iu';

    private const LOOK_SYSTEM = <<<'TXT'
        You tell an image model what a thing looks like. You get the thing's name and an encyclopedia text about it.
        Write how it looks in a picture, in at most 12 words: what kind of thing it is (cloth, food, building, plant, quilt, boat ...), its materials, colours, patterns and shapes. Use what the text says, and what is plain from it.
        If the text is about a person, a people, a company, an event or an idea and says nothing about how anything looks, write an empty string.
        Reply with JSON only: {"look": "..."}
        TXT;

    private const LOOK_EXAMPLES = [
        ["NAME: shital pati\nTEXT: Shital pati is a type of mat which feels cold, used in Bangladesh and West Bengal. It is made from cane strips of the murta plant, often woven with patterns.", '{"look":"a woven mat of thin smooth cane strips with geometric patterns"}'],
        ["NAME: Bangladeshis\nTEXT: Bangladeshis are the citizens and nationals of Bangladesh, a South Asian country centered on the transnational historical region of Bengal.", '{"look":""}'],
    ];

    private const STYLE_SYSTEM = <<<'TXT'
        You choose the look of a word logo from the fonts and colours this app has.
        Fonts: "sans" = geometric sans-serif; "light" = thinner geometric sans; "condensed" = tall narrow capitals; "serif" = elegant high-contrast serif; "heavy" = extra-bold wide sans.
        Colours: %s.
        "ink" is the colour of the letters; "paper" is the colour of the background behind them.
        You get the words, how they look now, the change the person asked for, and what the web says about the names in it. Use what you know of a famous brand's logo too. Pick the font and colours closest to what they mean. Write "same" for the font, and "" for a colour, when the change does not touch it.
        Reply with JSON only.
        TXT;

    private const STYLE_EXAMPLES = [
        ["WORDS: Lotus\nNOW: sans font, black on white\nCHANGE: set it in Garamond\nWEB: Garamond: Garamond is a group of many serif typefaces, named for the sixteenth-century Parisian engraver Claude Garamond.", '{"font":"serif","ink":"","paper":""}'],
        ["WORDS: Lotus\nNOW: sans font, black on white\nCHANGE: make it look like the IKEA logo\nWEB: IKEA: IKEA is a Swedish multinational conglomerate that designs and sells ready-to-assemble furniture. Its logo is blue letters on a yellow ground.", '{"font":"heavy","ink":"blue","paper":"yellow"}'],
    ];

    public function __construct(
        private readonly WebSearch $web,
        private readonly ImageIntent $intent,
        private readonly LocalModelWriter $local,
    ) {
    }

    /**
     * The scene with how the things the engine doesn't know look: "a woman in a jamdani saree" → "a woman in a jamdani
     * saree, fine sheer muslin cloth woven with floral patterns". → { scene, notes: [{ term, look, title, url }] }. The
     * scene is unchanged when nothing is found. $skip: words to leave alone (the words set on the picture).
     *
     * @return array{scene: string, notes: list<array{term: string, look: string, title: string, url: string}>}
     */
    public function enrich(string $scene, array $skip = []): array
    {
        $notes = [];
        foreach ($this->unfamiliar($scene, $skip) as $term) {
            if (! $this->timeLeft()) {
                break;
            }
            $page = $this->web->lookup($term);
            $look = $page !== null ? $this->look($term, $page) : '';
            if ($look !== '') {
                $notes[] = ['term' => $term, 'look' => $look, 'title' => $page['title'], 'url' => $page['url']];
            }
        }
        if ($notes === []) {
            return ['scene' => $scene, 'notes' => []];
        }

        return ['scene' => rtrim($scene, " \t,.").', '.implode(', ', array_column($notes, 'look')), 'notes' => $notes];
    }

    /**
     * A change to lettering that Lettering couldn't read, worked out from what the web says about the names in it:
     * { plan, changed, notes: [{ term, title, url }] }. `changed` is false when the closest look is the one it already
     * has. Null when it names nothing that can be looked up, or the model can't say.
     * $referencesOnly: only names said as a reference ("like …", "… font"), for a new request (any other unknown
     * word in it is the name being set).
     *
     * @return array{plan: array, changed: bool, notes: list<array{term: string, title: string, url: string}>}|null
     */
    public function lettering(array $plan, string $instruction, bool $referencesOnly = false): ?array
    {
        $words = (string) ($plan['text'] ?? '');
        $skip = preg_split('/[^\p{L}\d]+/u', mb_strtolower($words)) ?: [];
        $terms = self::references($instruction);
        if (! $referencesOnly) {
            // A word the engine doesn't know, in a change to lettering, is most likely a typeface or a brand
            foreach ($this->unfamiliar($instruction, $skip) as $term) {
                $terms[] = [$term, 'typeface'];
            }
        }

        $notes = [];
        $facts = [];
        $seen = [];
        foreach ($terms as [$term, $hint]) {
            if (count($notes) >= self::MAX_TERMS || isset($seen[mb_strtolower($term)]) || mb_stripos($words, $term) !== false) {
                continue;
            }
            $seen[mb_strtolower($term)] = true;
            if (! $this->timeLeft()) {
                break;
            }
            if (($page = $this->web->lookup($term, $hint)) !== null) {
                $notes[] = ['term' => $term, 'title' => $page['title'], 'url' => $page['url']];
                $facts[] = $page['title'].': '.($page['description'] !== '' ? $page['description'].'. ' : '').mb_substr($page['summary'], 0, 500);
            }
        }
        if ($notes === [] || ! $this->timeLeft()) {
            return null;
        }

        $messages = [['role' => 'system', 'content' => sprintf(self::STYLE_SYSTEM, implode(', ', Lettering::colourNames()))]];
        foreach (self::STYLE_EXAMPLES as [$question, $answer]) {
            $messages[] = ['role' => 'user', 'content' => $question];
            $messages[] = ['role' => 'assistant', 'content' => $answer];
        }
        $now = ($plan['font'] ?? 'sans').' font, '.Lettering::colourName((string) ($plan['ink'] ?? '111111')).' on '.Lettering::colourName((string) ($plan['paper'] ?? 'FFFFFF'));
        $messages[] = ['role' => 'user', 'content' => "WORDS: {$words}\nNOW: {$now}\nCHANGE: ".mb_substr(trim($instruction), 0, 300)."\nWEB: ".mb_substr(implode("\n", $facts), 0, 1200)];

        $data = $this->intent->json($messages, [
            'type' => 'object',
            'properties' => [
                'font' => ['type' => 'string', 'enum' => [...array_keys(Lettering::fonts()), 'same']],
                'ink' => ['type' => 'string'],
                'paper' => ['type' => 'string'],
            ],
            'required' => ['font', 'ink', 'paper'],
        ], 60);
        if ($data === null) {
            return null;
        }
        $new = self::restyle($plan, $data);

        return ['plan' => $new ?? $plan, 'changed' => $new !== null, 'notes' => $notes];
    }

    /**
     * The plan in the look the model chose: { font, ink, paper }. Only fonts and colours the app has count, and the
     * letters are never the colour of their ground. Null when it looks as it did.
     */
    public static function restyle(array $plan, array $look): ?array
    {
        $new = $plan;
        if (array_key_exists((string) ($look['font'] ?? ''), Lettering::fonts())) {
            $new['font'] = (string) $look['font'];
        }
        $colour = function (string $field) use ($look): ?string {
            $name = trim(mb_strtolower((string) ($look[$field] ?? '')));

            return $name !== '' && preg_match('/^(?:'.Lettering::colourPattern().')$/iu', $name) === 1 ? Lettering::hex($name) : null;
        };
        $ink = $colour('ink');
        $paper = $colour('paper');
        if ($ink !== null && $ink === ($paper ?? $plan['paper'] ?? 'FFFFFF')) {
            $ink = null;
        }
        $new['ink'] = $ink ?? ($plan['ink'] ?? null);
        $new['paper'] = $paper ?? ($plan['paper'] ?? null);

        // Compared as they look: no colour set is black on white
        $looks = fn (array $p) => [$p['font'] ?? 'sans', strtoupper((string) ($p['ink'] ?? '111111')), strtoupper((string) ($p['paper'] ?? 'FFFFFF'))];

        return $looks($new) !== $looks($plan) ? $new : null;
    }

    /**
     * Words of $text the engine has no word for, joined when they stand together ("nakshi kantha"): at most
     * MAX_TERMS. [] when the engine's word list can't be found.
     *
     * @return list<string>
     */
    public function unfamiliar(string $text, array $skip = []): array
    {
        $known = self::vocabulary();

        return $known === null ? [] : self::unfamiliarIn($text, $known, $skip);
    }

    /**
     * @param  array<string, mixed>  $known  the engine's word list (vocab.json: "word</w>" → id)
     * @return list<string>
     */
    public static function unfamiliarIn(string $text, array $known, array $skip = []): array
    {
        $skip = [...array_map('mb_strtolower', $skip), ...self::SKIP];
        preg_match_all('/\p{L}[\p{L}\'’]*|[^\s\p{L}]+/u', $text, $m);

        $terms = [];
        $run = [];
        foreach ($m[0] as $token) {
            $word = mb_strtolower((string) preg_replace('/[\'’]s?$/u', '', $token));
            $unknown = preg_match('/^\p{Latin}{4,}$/u', $word) === 1 && ! in_array($word, $skip, true) && ! self::knows($known, $word);
            if ($unknown) {
                $run[] = $word;

                continue;
            }
            if ($run !== []) {
                $terms[] = implode(' ', $run);
                $run = [];
            }
        }
        if ($run !== []) {
            $terms[] = implode(' ', $run);
        }

        return array_slice(array_values(array_unique($terms)), 0, self::MAX_TERMS);
    }

    /**
     * Names said as a reference, with what to search them with: "like the Supreme logo" → [Supreme, logo], "use Didot
     * font" → [Didot, typeface], "in the style of Coca-Cola" → [Coca-Cola, logo]
     *
     * @return list<array{0: string, 1: string}>
     */
    public static function references(string $text): array
    {
        preg_match_all(self::REFERENCE, $text, $all, PREG_SET_ORDER);
        $found = [];
        foreach ($all as $m) {
            $kind = 1;
            while ($kind < 4 && ($m[$kind] ?? '') === '') {
                $kind++;
            }
            $said = trim((string) ($m[$kind] ?? ''));
            $hint = preg_match(self::AFTER_NAME, $said, $after) === 1 ? (self::HINTS[mb_strtolower($after[1])] ?? '') : self::REFERENCE_HINTS[$kind];
            $name = trim((string) preg_replace(self::AFTER_NAME, '', $said), " \t.,;:!?'\"’");
            if ($name !== '' && preg_match(self::PLAIN, $name) !== 1 && preg_match('/^(?:'.Lettering::colourPattern().')$/iu', $name) !== 1) {
                $found[mb_strtolower($name)] = [$name, $hint];
            }
        }

        return array_values($found);
    }

    /** How a thing looks, from its page, by the local model; '' when the page says nothing about it (kept a month) */
    private function look(string $term, array $page): string
    {
        $key = 'ai-assistant:look:'.md5(mb_strtolower($term).'|'.$page['title']);
        try {
            $kept = Cache::get($key);
        } catch (Throwable) {
            $kept = null;
        }
        if (is_string($kept)) {
            return $kept;
        }

        $messages = [['role' => 'system', 'content' => self::LOOK_SYSTEM]];
        foreach (self::LOOK_EXAMPLES as [$question, $answer]) {
            $messages[] = ['role' => 'user', 'content' => $question];
            $messages[] = ['role' => 'assistant', 'content' => $answer];
        }
        $text = ($page['description'] !== '' ? $page['description'].'. ' : '').$page['summary'];
        $messages[] = ['role' => 'user', 'content' => "NAME: {$term}\nTEXT: ".mb_substr($text, 0, 900)];

        $data = $this->intent->json($messages, ['type' => 'object', 'properties' => ['look' => ['type' => 'string']], 'required' => ['look']], 60);
        if ($data === null) {
            // The model couldn't answer: not kept, so it is asked again next time
            return '';
        }

        $look = trim((string) preg_replace('/\s+/u', ' ', (string) ($data['look'] ?? '')), " \t\"'.,;");
        $look = trim(implode(' ', array_slice(explode(' ', $look), 0, self::LOOK_WORDS)), " \t,;:-");
        // A look cut short ends on a whole thing, not "… in white, black, gold, and"
        $look = trim((string) preg_replace('/(?:,|\s+(?:and|or|with|in|of))+$/iu', '', $look));
        // Most of what it says must come from the page (or the name): a look the model made up is no better than the
        // engine's guess. Words true of anything ("fabric", "patterns") don't count either way.
        $telling = trim((string) preg_replace(self::PLAIN_LOOK, ' ', $look));
        if ($look !== '' && ($telling === '' || ! ImagePlanner::grounded($telling, $term.' '.$page['title'].' '.$text, 0.5))) {
            $look = '';
        }

        try {
            Cache::put($key, $look, self::KEEP_LOOK);
        } catch (Throwable) {
            // Not kept: made again next time
        }

        return $look;
    }

    private function timeLeft(): bool
    {
        return $this->local->secondsLeft() >= self::MIN_SECONDS;
    }

    private static function knows(array $known, string $word): bool
    {
        foreach (array_unique([$word, (string) preg_replace('/(?:es|s)$/u', '', $word), (string) preg_replace('/s$/u', '', $word), (string) preg_replace('/(?:ing|ed)$/u', '', $word)]) as $form) {
            if ($form !== '' && isset($known[$form.'</w>'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * The engine's word list: Stable Diffusion's tokenizer/vocab.json (config services.image_engine.vocab, else the
     * Hugging Face cache). Null when it can't be found, and then nothing is looked up.
     */
    private static function vocabulary(): ?array
    {
        static $words = false;
        if ($words !== false) {
            return $words;
        }

        $path = (string) config('services.image_engine.vocab');
        if ($path === '') {
            $hub = getenv('HF_HOME') ? rtrim((string) getenv('HF_HOME'), '/\\').'/hub' : rtrim((string) (getenv('USERPROFILE') ?: getenv('HOME')), '/\\').'/.cache/huggingface/hub';
            $path = (glob($hub.'/models--*stable-diffusion*/snapshots/*/tokenizer/vocab.json') ?: [''])[0];
        }
        $data = $path !== '' && is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return $words = is_array($data) ? $data : null;
    }
}
