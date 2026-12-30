<?php

namespace App\Services\AiAssistant;

/**
 * Decides what a chat message asks of the picture maker, from both readers of it:
 *  - ImageRequest's rules: sure about the style, the shape, the words to set and what to leave out; easily fooled
 *    about whether a picture is wanted at all ("can you make an image if I guide you?" drew "if I guide you").
 *  - ImageIntent, the local model: good at telling a new picture from a change, a question or a complaint, and at
 *    writing the scene as a clean English description; it sometimes makes up words or leaves things out.
 * Each part is taken from the one that is reliable at it, and what the model writes is only used when it keeps to
 * what the person said (grounded()). Without the model's reading, the rules decide alone, as before.
 *
 * → { kind: request, request } | { kind: complaint } | { kind: none }
 */
final class ImagePlanner
{
    /** What the words to set look like when the message doesn't say "text", "name", ...: a name with a digit or capital */
    private const NAME_LIKE = '/(?<![\p{L}\d])(?:[\p{L}\d&]*\d[\p{L}\d&]*|\p{Lu}[\p{L}\d&\']+)(?![\p{L}\d])/u';

    /** The message says words are to be set: a logo, a poster, "with the text", "the name" */
    private const ABOUT_WORDS = '/["“”]|\b(?:text|words?|says?|saying|written|write|name|named|called|brand|title|headline|heading|caption|quote|slogan|tagline|logo|typograph\w*|lettering|wordmark|banner|poster|flyer|label|sign)\b/iu';

    /** Filler that does not count when checking that a description keeps to the message */
    private const FILLER = ['the', 'and', 'with', 'for', 'from', 'into', 'onto', 'that', 'this', 'there', 'their', 'its', 'some', 'very', 'image', 'picture', 'photo', 'make', 'create', 'show', 'showing', 'please', 'want', 'need', 'like', 'about', 'design', 'style', 'nice', 'beautiful', 'good', 'great', 'are', 'is', 'has', 'have', 'his', 'her', 'them', 'they', 'which', 'while', 'its', 'one', 'two', 'three', 'four', 'other', 'each', 'all', 'background', 'colour', 'colours', 'color', 'colors', 'side', 'front', 'behind', 'next', 'near', 'top', 'bottom', 'left', 'right', 'over', 'under', 'above', 'below'];

    /** Last words that belong to the description, not to the words to set: "1971Co black and white" → 1971Co */
    private const WORDS_TAIL = '/(?:\s+(?:and|in|on|with|of|for|colou?rs?|version|style|font|logo|image|picture|text|black|white|red|blue|green|yellow|gold(?:en)?|silver|gr[ae]y|pink|purple|orange|brown|navy|base|background))+$/iu';

    /**
     * @param  ?array  $rule  ImageRequest::parse (or fromEarlier) for the message, null when the rules saw no picture
     * @param  ?array  $read  ImageIntent::read, null when the model was not asked or could not say
     * @param  bool  $ruleFromEarlier  the rules' request repeats a prompt from earlier in the chat ("as my previous prompt")
     * @param  string  $pictureNow  what the picture in this chat shows (its idea), '' when there is none
     */
    public static function decide(string $message, ?array $rule, ?array $read, bool $hasImage, bool $ruleFromEarlier = false, string $pictureNow = ''): array
    {
        $none = ['kind' => 'none'];
        if ($read === null || $ruleFromEarlier) {
            return $rule !== null ? self::request($rule) : $none;
        }

        switch ($read['action']) {
            case ImageIntent::OTHER:
                // The rules saw a clear "draw / create an image of …": that stands
                return $rule !== null && $rule['mode'] !== ImageRequest::ASK && ImageRequest::mentionsPicture($message)
                    ? self::request($rule)
                    : $none;

            case ImageIntent::ASK:
                // The rules found a real subject ("create an image of a red bicycle by a wall") more than the model did
                if ($rule !== null && $rule['mode'] === ImageRequest::CREATE && self::contentWords($rule['text']) >= 4) {
                    return self::request($rule);
                }
                // A message that is itself a scene ("a dog sitting on a beach at sunrise, watercolour"): the model
                // sometimes still asks, though there is plenty to draw
                $described = ImageRequest::parse($message, false, '');
                if ($described !== null && $described['mode'] === ImageRequest::CREATE && self::contentWords($described['text']) >= 4) {
                    return self::request($described);
                }

                return self::request(['mode' => ImageRequest::ASK, 'text' => '', 'style' => $rule['style'] ?? null, 'aspect' => $rule['aspect'] ?? null, 'enhance' => true]);

            case ImageIntent::COMPLAINT:
                return $hasImage ? ['kind' => 'complaint'] : ($rule !== null ? self::request($rule) : $none);

            case ImageIntent::CHANGE:
                // "make a typographic image of 1971Co, Co not filled" asks for a new picture in so many words. The model
                // calls it a change when a picture is already in the chat.
                if ($hasImage && $rule !== null && $rule['mode'] === ImageRequest::CREATE && ImageRequest::asksForNew($message)) {
                    return self::draw($message, $rule, $read);
                }
                if ($hasImage) {
                    $picture = $read['picture'] !== '' && self::grounded($read['picture'], $pictureNow.' '.$message) ? self::withoutShape($read['picture']) : '';
                    $text = $rule !== null && $rule['mode'] === ImageRequest::REFINE ? $rule['text'] : trim($message);

                    return self::request(['mode' => ImageRequest::REFINE, 'text' => $text, 'style' => null, 'aspect' => null, 'enhance' => true, 'picture' => $picture]);
                }
                // Nothing to change yet: what they describe is a new picture
                return self::draw($message, $rule, $read);

            default:
                return self::draw($message, $rule, $read);
        }
    }

    /** A new picture: the model's description of the scene, the rules' style, shape and words */
    private static function draw(string $message, ?array $rule, array $read): array
    {
        $ruleText = $rule !== null && $rule['mode'] === ImageRequest::CREATE ? $rule['text'] : '';
        $picture = $read['picture'] !== '' && self::grounded($read['picture'], $message) ? self::withoutShape($read['picture']) : $ruleText;
        $words = self::words($read['words'], $message, $rule['style'] ?? null);

        if ($picture === '' && $words === '') {
            return $rule !== null ? self::request($rule) : self::request(['mode' => ImageRequest::ASK, 'text' => '', 'style' => null, 'aspect' => null, 'enhance' => true]);
        }

        // The words the model found, quoted on the end, so Lettering sets exactly them (it reads quotes first)
        $whole = (string) ($rule['message'] ?? $message);
        if ($words !== '' && ! preg_match('/["“”]\s*'.preg_quote($words, '/').'\s*["“”]/iu', $whole)) {
            $whole .= ' "'.$words.'"';
        }

        $style = $rule['style'] ?? ImageRequest::styleIn($message) ?? 'auto';
        // Words and nothing else to show: lettering
        if ($picture === '' && $style === 'auto') {
            $style = 'typography';
        }

        return self::request([
            'mode' => ImageRequest::CREATE,
            'text' => $picture !== '' ? $picture : ($ruleText !== '' ? $ruleText : $words),
            'style' => $style,
            'aspect' => $rule['aspect'] ?? ImageRequest::aspectIn($message) ?? '1:1',
            'enhance' => $rule['enhance'] ?? ! ImageRequest::asWritten($message),
            'message' => $whole,
            'understood' => $picture !== '' && $picture !== $ruleText,
        ]);
    }

    /**
     * The words the model says are to be set, when they are really in the message and the message is about words
     * (a logo, a poster, "the text …") or they look like a name ("1971Co", "Arbella"); '' otherwise
     */
    private static function words(string $words, string $message, ?string $style): string
    {
        $words = trim((string) preg_replace(self::WORDS_TAIL, '', trim($words, " \t\"'“”.")));
        // In the message as words of their own, not in what it says of the letters: "Co" in "1971Co, Co not filled",
        // and "1971Co Co" are no words to set
        $said = LetteringParts::outlines((string) preg_replace('/\s+/u', ' ', $message), keepTargets: true)[0];
        if ($words === '' || preg_match('/(?<![\p{L}\d])'.preg_quote($words, '/').'(?![\p{L}\d])/iu', $said) !== 1) {
            return '';
        }
        $aboutWords = in_array($style, ['logo', 'typography', 'poster'], true) || preg_match(self::ABOUT_WORDS, $message) === 1;
        $nameLike = preg_match(self::NAME_LIKE, $words) === 1 && ! preg_match('/^(?:I|A|The|An)$/u', $words);

        return $aboutWords || $nameLike ? $words : '';
    }

    /**
     * The description keeps to what the person said: most of its words ($share of them) are in their message (or the
     * picture it changes). A message not written in Latin letters is translated by the model, so any description goes.
     */
    public static function grounded(string $picture, string $source, float $share = 0.6): bool
    {
        if (preg_match('/[^\x00-\x7F]/', $source) === 1 && preg_match('/[a-z]{3}/i', (string) preg_replace('/[^\x00-\x7F]+/', ' ', $source)) !== 1) {
            return true;
        }
        $words = self::content($picture);
        if ($words === []) {
            return false;
        }
        $haystack = ' '.mb_strtolower((string) preg_replace('/[^\p{L}\d]+/u', ' ', $source)).' ';
        $kept = array_filter($words, fn (string $w) => str_contains($haystack, ' '.mb_substr($w, 0, 4)));

        return count($kept) / count($words) >= $share;
    }

    /** The description without a picture shape the model left in it: "a sunset over a lake, wide" → "a sunset over a lake" */
    public static function withoutShape(string $picture): string
    {
        $clean = trim((string) preg_replace('/(?:,\s*|\s+in\s+)(?:a\s+)?(?:wide|widescreen|square|portrait|landscape|tall|vertical|horizontal)(?:\s+(?:format|shape|image|picture|version|ratio))?\s*$/iu', '', $picture), " \t,.");

        return $clean !== '' ? $clean : $picture;
    }

    private static function contentWords(string $text): int
    {
        return count(self::content($text));
    }

    /** @return list<string> */
    private static function content(string $text): array
    {
        preg_match_all('/\p{L}[\p{L}\']{2,}/u', mb_strtolower($text), $m);

        return array_values(array_unique(array_diff($m[0], self::FILLER)));
    }

    private static function request(array $request): array
    {
        return ['kind' => 'request', 'request' => $request];
    }
}
