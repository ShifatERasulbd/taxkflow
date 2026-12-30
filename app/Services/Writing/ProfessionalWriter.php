<?php

namespace App\Services\Writing;

/**
 * Chat → Intelligence: writes a professional message from a topic ("sick leave tomorrow", "meeting at 3pm about
 * the new collection"), or polishes the user's own draft. Nothing goes to an outside service:
 *  1. the AI model that runs on this server (LocalModelWriter, Ollama) writes it, with the dates the app has
 *     worked out for sure;
 *  2. when that model isn't running, the app's own rules do: TopicReader works out what the topic is for and its
 *     details, Templates holds the sentences, and this puts them together for the tone and length asked for
 *     (DraftPolisher for a draft). These know the common work messages only.
 * Each "Try another" (variant + 1) gives the next wording. "engine" says which one wrote it: ai or rules.
 */
class ProfessionalWriter
{
    public const TONES = ['professional', 'formal', 'friendly'];

    public const LENGTHS = ['short', 'standard', 'detailed'];

    public const MAX_TOPIC = 500;

    /** Slots about the chat rather than the topic: they don't make a sentence more fitting */
    private const CONTEXT_SLOTS = ['you', 'you_all', 'sender', 'name', 'addressee', 'team', 'handover_to', 'department_team'];

    public function __construct(
        private readonly DraftPolisher $polisher,
        private readonly LocalModelWriter $ai,
    ) {
    }

    /**
     * @return array{text: string, understood: list<string>, intent: string, tip: ?string, engine: string}
     */
    public function write(string $topic, WritingContext $ctx, string $tone = 'professional', string $length = 'standard', int $variant = 0): array
    {
        $tone = in_array($tone, self::TONES, true) ? $tone : 'professional';
        $length = in_array($length, self::LENGTHS, true) ? $length : 'standard';
        $variant = max(0, $variant);
        $reader = new TopicReader($ctx);

        $facts = $reader->facts($topic);
        // Bangla words and short forms written out help the model; it still gets what the user typed
        $asked = $facts['topic'] !== '' && mb_strtolower($facts['topic']) !== mb_strtolower(trim($topic))
            ? trim($topic).' (meaning: '.$facts['topic'].')'
            : trim($topic);
        $read = $reader->read($topic, $variant);
        $known = $read['confident'];
        $draft = $this->fromRules($read, $ctx, $tone, $length, $variant);
        // "write a poem for my mother" is the poem, not a request to someone else to write one
        $asked = preg_replace('/^(?:please\s+)?(?:write|draft|compose|create|make|generate|prepare)\s+(?:me\s+)?/iu', '', $asked) ?: $asked;

        if ($known) {
            // A message the rules know: their draft has the facts and the sender's side right, and the model only
            // rewrites it in natural words (a small model writing from three words can get it backwards)
            $purpose = LocalModelWriter::purpose($read['intent'], $read['slots']['person'] ?? null);
            if ($text = $this->ai->rewrite($draft, $asked, $ctx, $tone, $length, $variant, $purpose)) {
                return ['text' => $text, 'understood' => $read['understood'], 'intent' => $read['intent'], 'tip' => null, 'engine' => 'ai'];
            }
        } elseif ($text = $this->ai->write($asked, $ctx, $tone, $length, $variant, $facts['lines'])) {
            // Anything else ("love letter", "explain the price rise to the buyer"): the model writes it
            return ['text' => $text, 'understood' => $facts['labels'], 'intent' => 'ai', 'tip' => null, 'engine' => 'ai'];
        }

        return [
            'text' => $draft,
            'understood' => $read['understood'],
            'intent' => $read['intent'],
            'tip' => $read['tip'] ?? (! $known && $this->ai->enabled()
                ? 'The on-device AI is not running, so the basic writer was used, and it only knows common work messages. Start Ollama to write about any topic.'
                : null),
            'engine' => 'rules',
        ];
    }

    /** The message the rules write for what TopicReader read: the template sentences, greeting and sign-off */
    private function fromRules(array $read, WritingContext $ctx, string $tone, string $length, int $variant): string
    {
        $intent = $read['intent'];
        $set = Templates::for($intent, $read['third']);
        $slots = $read['slots'];
        $used = [];

        $open = $this->pick($set, 'open', $tone, $slots, $variant, $used)
            ?? $this->pick(Templates::for('general'), 'open', $tone, $slots, $variant, $used);
        $detail = $this->pick($set, 'detail', $tone, $slots, $variant, $used);
        $note = $this->pick($set, 'note', $tone, $slots, $variant, $used);
        $ask = $this->pick($set, 'ask', $tone, $slots, $variant, $used);
        $close = $this->pick($set, 'close', $tone, $slots, $variant, $used)
            ?? ['text' => Templates::defaultClose($tone)[$variant % count(Templates::defaultClose($tone))], 'informative' => false];
        $extras = [];
        if ($length === 'detailed') {
            foreach ([0, 1] as $i) {
                if ($extra = $this->pick($set, 'extra', $tone, $slots, $variant + $i, $used)) {
                    $extras[] = $extra;
                }
            }
        }

        $celebrate = Intents::CELEBRATE[$intent] ?? null;
        $openText = $open['text'];
        if ($tone === 'friendly' && $celebrate) {
            $openText = Wording::ensureEnd($openText).' '.$celebrate;
        }
        $first = ['text' => $openText] + $open;

        $paragraphs = match ($length) {
            'short' => [[$first, ($detail && $detail['informative']) ? $detail : ($ask ?? $detail)]],
            'detailed' => [[$first, $detail, $note], $extras, [$ask, $close]],
            default => [[$first, $detail, $note && $note['informative'] ? $note : null], [$ask, $close]],
        };
        $body = [];
        foreach ($paragraphs as $sentences) {
            $sentences = array_filter($sentences);
            if ($sentences) {
                $body[] = implode(' ', array_map(fn (array $s) => Wording::ensureEnd($s['text']), $sentences));
            }
        }
        $text = implode("\n\n", $body);

        $text = $this->inTone($text, $tone, $celebrate !== null);

        $greet = $set['greet'] ?? true;
        if ($greet) {
            // On one line with the message, a plain "Hi Sarah," reads best
            $greeting = Courtesy::greeting($ctx, $tone, $length === 'short' ? 0 : $variant, $read['greet_name']);
            $text = $length === 'short'
                ? $greeting.' '.$this->afterComma($text, $slots)
                : $greeting."\n\n".$text;
        }
        if ($signoff = Courtesy::signoff($ctx, $tone, $length, $variant, $set['signoff'] ?? null)) {
            $text .= "\n\n".$signoff;
        }

        return Wording::tidy($text);
    }

    /**
     * The user's own draft, put right: short forms written out, polite requests, capitals and punctuation,
     * and a greeting and closing that suit the tone.
     *
     * @return array{text: string, understood: list<string>, intent: string, tip: ?string, engine: string}
     */
    public function improve(string $draft, WritingContext $ctx, string $tone = 'professional', string $length = 'standard', int $variant = 0): array
    {
        $tone = in_array($tone, self::TONES, true) ? $tone : 'professional';
        $length = in_array($length, self::LENGTHS, true) ? $length : 'standard';
        if ($text = $this->ai->improve($draft, $ctx, $tone, $length, max(0, $variant))) {
            return ['text' => $text, 'understood' => [], 'intent' => 'improve', 'tip' => null, 'engine' => 'ai'];
        }
        $result = $this->polisher->polish($draft, $ctx, $tone, $length, max(0, $variant));

        return ['text' => $result['text'], 'understood' => $result['changes'], 'intent' => 'improve', 'tip' => null, 'engine' => 'rules'];
    }

    /** Whether the on-device AI is ready (and loads it into memory, so the first message doesn't wait) */
    public function status(): array
    {
        $ready = $this->ai->warm();

        return ['engine' => $ready ? 'ai' : 'rules', 'model' => $ready ? $this->ai->modelName() : null];
    }

    /**
     * The best fitting sentence of a section: of those whose needs the topic meets, the ones that use the most of
     * it; the variant picks among them. A sentence already used in this message isn't used again.
     *
     * @return ?array{text: string, informative: bool}
     */
    private function pick(array $set, string $section, string $tone, array $slots, int $variant, array &$used): ?array
    {
        foreach (["{$section}.{$tone}", $section] as $key) {
            $options = [];
            foreach ($set[$key] ?? [] as $sentence) {
                $rendered = $this->render($sentence, $slots);
                if ($rendered !== null && ! isset($used[mb_strtolower($rendered['text'])])) {
                    $options[] = $rendered;
                }
            }
            if ($options) {
                $best = max(array_column($options, 'score'));
                $top = array_values(array_filter($options, fn (array $o) => $o['score'] === $best));
                $choice = $top[$variant % count($top)];
                $used[mb_strtolower($choice['text'])] = true;

                return $choice;
            }
        }

        return null;
    }

    /**
     * One sentence with the topic's details filled in, or null when it needs one the topic lacks (Templates).
     *
     * @return ?array{text: string, score: int, informative: bool}
     */
    private function render(string $sentence, array $slots): ?array
    {
        $ok = true;
        $score = 0;
        $informative = false;
        $text = preg_replace_callback('/\{([#^?])?(?:([^{}:]*):)?([a-z_0-9]+)(\|cap)?\}/', function (array $m) use ($slots, &$ok, &$score, &$informative) {
            [$mode, $prefix, $slot] = [$m[1], $m[2], $m[3]];
            $value = $slots[$slot] ?? null;
            $counts = ! in_array($slot, self::CONTEXT_SLOTS, true);

            switch ($mode) {
                case '^':
                    if ($value !== null) {
                        $ok = false;
                    }

                    return '';
                case '#':
                    if ($value === null) {
                        $ok = false;
                    } elseif ($counts) {
                        $score += 2;
                        $informative = true;
                    }

                    return '';
                case '?':
                    if ($value === null) {
                        return '';
                    }
                    $score += $counts ? 1 : 0;
                    if ($prefix === '') {
                        return ' '.$value;
                    }

                    return (preg_match('/^[,;:]/', $prefix) ? $prefix : ' '.$prefix).' '.$value;
                default:
                    if ($value === null) {
                        $ok = false;

                        return '';
                    }
                    if ($counts) {
                        $score += 2;
                        $informative = true;
                    }

                    return ($m[4] ?? '') !== '' ? Wording::ucfirst($value) : $value;
            }
        }, $sentence);

        return $ok ? ['text' => trim(preg_replace('/\s+/u', ' ', $text)), 'score' => $score, 'informative' => $informative] : null;
    }

    /** Formal: no contractions, and "!" only where there is something to celebrate. Friendly: contractions. */
    private function inTone(string $text, string $tone, bool $celebrate): string
    {
        if ($tone === 'formal') {
            $text = Wording::expandContractions($text);

            return $celebrate ? $text : str_replace('!', '.', $text);
        }

        return $tone === 'friendly' ? Wording::contract($text) : $text;
    }

    /** After "Hi Sarah," on the same line the message goes on in small letters, unless it starts with I or a name */
    private function afterComma(string $text, array $slots): string
    {
        $first = preg_split('/[\s,]+/u', $text)[0] ?? '';
        $names = array_filter([$slots['person'] ?? null, $slots['name'] ?? null, $slots['sender'] ?? null]);
        foreach ($names as $name) {
            if (str_starts_with($text, $name)) {
                return $text;
            }
        }
        if (preg_match('/^I(?:\'|’|$)/u', $first) || preg_match('/^\p{Lu}{2,}/u', $first)) {
            return $text;
        }

        return Wording::lcfirst($text);
    }
}
