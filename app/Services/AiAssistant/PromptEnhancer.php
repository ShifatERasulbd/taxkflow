<?php

namespace App\Services\AiAssistant;

use App\Services\Writing\LocalModelWriter;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * AI Assistant's prompt writer: turns a short idea ("summer dress banner") into a rich prompt for the image model,
 * in the chosen style and with what the person's taste has taught it (TasteProfile), or rewrites a prompt with a
 * change ("make it brighter"). The local model (Ollama, config services.local_ai, the same one Chat Intelligence
 * uses) writes it, so this text stays on your machine; when that model isn't there, too slow, or gives an answer
 * that drops the idea's subject, the app's own rules write it instead. `engine` in the result says which wrote it.
 */
class PromptEnhancer
{
    /** Most characters a prompt keeps (it travels in the image service's URL) */
    public const MAX_PROMPT = 1200;

    /** Most seconds the model may take, leaving the rest of PHP's time limit for the image */
    private const MODEL_SECONDS = 45;

    private const MIN_SECONDS = 8;

    private const SYSTEM = <<<'TXT'
        You write prompts for an AI image generator. The user gives a short idea; you turn it into one rich, specific prompt that produces a beautiful, well-composed image of exactly that idea.
        Rules:
        - Keep the idea's subject, people, objects, colours, words and setting exactly as given. Never replace the subject or add a different main subject.
        - Describe, in this order: the main subject with concrete visual details; the setting or background; the lighting, colours and mood; the style or medium; the camera angle or composition.
        - If the idea asks for words in the image (a headline, a sign, a brand name), put those exact words in double quotes. Otherwise add no written words or letters.
        - If the idea is not in English, translate it into English first.
        - Write one paragraph of 40 to 80 words: a comma-separated visual description in plain English.
        - Write only the prompt. No title, no "Here is", no notes, no lists, no line breaks.
        TXT;

    /** One worked example: it shows a small model the shape of the answer better than rules alone */
    private const EXAMPLE = [
        "Idea: a cup of coffee on a desk\nStyle: photorealistic photograph, natural light, shallow depth of field\nWrite the prompt.",
        'A steaming ceramic cup of black coffee on a tidy oak desk, an open notebook and a pen beside it, morning sunlight through a nearby window, warm natural light and soft shadows, calm and cosy mood, photorealistic photograph, eye-level close-up, shallow depth of field, sharp focus on the cup',
    ];

    private const REFINE_SYSTEM = <<<'TXT'
        You edit prompts for an AI image generator. You get the current prompt and a change the user wants. Rewrite the prompt so the image shows that change, and keep everything else as it was: the same subject, setting, style and composition, unless the change is about them.
        Rules:
        - Make the change clearly visible: describe it concretely in the prompt. Remove anything the change says to remove; do not just add "without" for it unless there is no other way.
        - Add nothing that was not asked for: no new objects, people or details beyond the change.
        - If the change is not in English, translate it into English.
        - Write one paragraph of 40 to 90 words, a comma-separated visual description in plain English.
        - Write only the new prompt. No title, no "Here is", no notes, no line breaks.
        TXT;

    /** Words that say nothing about what the image shows ("a picture of the …") */
    private const FILLER = ['the', 'and', 'with', 'for', 'from', 'into', 'onto', 'that', 'this', 'there', 'their', 'some', 'very', 'image', 'picture', 'photo', 'make', 'create', 'show', 'showing', 'please', 'want', 'need', 'like', 'about', 'design', 'style', 'nice', 'beautiful', 'good', 'great'];

    public function __construct(private readonly LocalModelWriter $local)
    {
    }

    /** { engine: ai|rules, model }: loads the local model into memory, so the first prompt doesn't wait for it */
    public function status(): array
    {
        $ready = $this->local->warm();

        return ['engine' => $ready ? 'ai' : 'rules', 'model' => $ready ? $this->local->modelName() : null];
    }

    /**
     * An idea → { prompt, engine: ai|rules }. $likes: qualities the person's taste adds (TasteProfile::forPrompt);
     * $avoid: qualities they turned down. $variant > 0 ("try another wording") gives a different, repeatable text.
     */
    public function enhance(string $idea, string $style, array $likes = [], array $avoid = [], int $variant = 0): array
    {
        $idea = self::squash($idea);
        $preset = StyleVocabulary::style($style)['prompt'];
        $user = implode("\n", array_filter([
            'Idea: '.$idea,
            $preset !== '' ? 'Style: '.self::withoutQualities($preset, $avoid) : null,
            $likes ? 'This person likes: '.implode(', ', $likes).'. Use these where they suit the idea.' : null,
            $avoid ? 'This person dislikes: '.implode(', ', $avoid).'. Do not use these.' : null,
            'Write the prompt.',
        ]));

        $prompt = $this->ask(self::SYSTEM, $user, $variant, true, fn (string $text) => self::keepsSubject($idea, $text));
        if ($prompt !== null) {
            return ['prompt' => $prompt, 'engine' => 'ai'];
        }

        return ['prompt' => $this->ruleEnhance($idea, $style, $likes, $avoid), 'engine' => 'rules'];
    }

    /** A prompt with a change made ("make it brighter", "add a city behind her") → { prompt, engine } */
    public function refine(string $prompt, string $instruction, array $avoid = []): array
    {
        $instruction = self::squash($instruction);
        $user = implode("\n", array_filter([
            'Current prompt: '.$prompt,
            'Change: '.$instruction,
            $avoid ? 'This person dislikes: '.implode(', ', $avoid).'. Do not add these unless the change asks for them.' : null,
            'Write the new prompt.',
        ]));

        $new = $this->ask(self::REFINE_SYSTEM, $user, 0, false, fn (string $text) => self::squash($text) !== self::squash($prompt)
            && self::keepsSubject($prompt, $text, 0.4));
        if ($new !== null) {
            return ['prompt' => $new, 'engine' => 'ai'];
        }

        return ['prompt' => $this->ruleRefine($prompt, $instruction), 'engine' => 'rules'];
    }

    /**
     * The model's answer, cleaned up; null when it can't help (off, unreachable, too slow, refused, or failed
     * $accept twice), so the rules write the prompt.
     */
    private function ask(string $system, string $user, int $variant, bool $example, callable $accept): ?string
    {
        if (! $this->local->enabled() || $this->local->knownDown()) {
            return null;
        }
        $messages = [['role' => 'system', 'content' => $system]];
        if ($example) {
            $messages[] = ['role' => 'user', 'content' => self::EXAMPLE[0]];
            $messages[] = ['role' => 'assistant', 'content' => self::EXAMPLE[1]];
        }
        $messages[] = ['role' => 'user', 'content' => $user];

        try {
            foreach ([0, 1] as $attempt) {
                $seconds = min(self::MODEL_SECONDS, $this->local->secondsLeft());
                if ($seconds < self::MIN_SECONDS) {
                    return null;
                }
                $response = $this->local->http($seconds)->post($this->local->url('/api/chat'), [
                    'model' => $this->local->model(),
                    'stream' => false,
                    'keep_alive' => $this->local->keepAlive(),
                    'messages' => $messages,
                    'options' => [
                        'temperature' => $attempt ? 0.3 : ($variant > 0 ? 0.9 : 0.7),
                        'top_p' => 0.9,
                        'seed' => 1000 + $variant * 7919 + $attempt,
                        'num_predict' => 220,
                        'num_ctx' => 2048,
                    ],
                ]);
                if (! $response->successful()) {
                    Log::warning('AI Assistant: the local AI model answered '.$response->status(), ['body' => mb_substr($response->body(), 0, 300)]);

                    return null;
                }
                $text = self::clean((string) $response->json('message.content', ''));
                if ($text === null || self::refuses($text)) {
                    return null;
                }
                if ($accept($text)) {
                    return $text;
                }
                Log::info('AI Assistant: the local AI model\'s prompt lost the idea; '.($attempt ? 'using the rules instead.' : 'trying again.'), ['prompt' => mb_substr($text, 0, 300)]);
            }

            return null;
        } catch (Throwable $e) {
            $this->local->noteFailure($e);
            Log::info('AI Assistant: the local AI model is not available ('.class_basename($e).': '.mb_substr($e->getMessage(), 0, 160).').');

            return null;
        }
    }

    /** The idea, in the style, with the person's taste and a few words every good image needs */
    public function ruleEnhance(string $idea, string $style, array $likes = [], array $avoid = []): string
    {
        $parts = [rtrim(self::squash($idea), '.!? ')];
        $preset = StyleVocabulary::style($style)['prompt'];
        if ($preset !== '') {
            $parts[] = self::withoutQualities($preset, $avoid);
        }
        $parts = [...$parts, ...$likes];
        if ($preset === '' && $likes === []) {
            $parts[] = 'well composed, natural lighting, rich detail';
        }
        $parts[] = 'high quality, sharp focus';

        return self::limit(implode(', ', array_filter($parts)));
    }

    /**
     * The rules' way of making a change: what it turns down goes from the prompt (with its opposite added: "too
     * dark" → bright and airy), what it asks for is added, and any other words of the request go on the end.
     */
    public function ruleRefine(string $prompt, string $instruction): string
    {
        $signals = StyleVocabulary::signals($instruction, request: true);
        $down = array_keys(array_filter($signals, fn (int $s) => $s < 0));
        $up = array_keys(array_filter($signals, fn (int $s) => $s > 0));
        foreach ($down as $quality) {
            if (($opposite = StyleVocabulary::opposite($quality)) && ! in_array($opposite, $up, true)) {
                $up[] = $opposite;
            }
        }

        // The rest of the request, each part in plain words: "too dark, add a city skyline behind her" → "a city
        // skyline behind her" ("too dark" is said by the qualities)
        $added = [];
        $removed = [];
        foreach (preg_split('/\s*(?:[,;.!?]|\band\b|\bthen\b)\s*/iu', $instruction) ?: [] as $part) {
            if (($words = self::requestWords($part)) !== null) {
                $added[] = $words;
                $removed = [...$removed, ...self::removedWords($words)];
            }
        }

        // What goes: the qualities turned down, any a wanted one clashes with ("cool tones" when "warmer" is asked
        // for), and the parts naming what is to be removed. The first part, the subject, always stays.
        $rest = array_map('trim', explode(',', $prompt));
        $subject = array_shift($rest);
        $drop = StyleVocabulary::segmentsAbout(implode(',', $rest), [...$down, ...array_filter(array_map(
            fn (string $q) => StyleVocabulary::opposite($q),
            $up,
        ))]);
        $rest = array_filter($rest, fn (string $s) => $s !== '' && ! in_array($s, $drop, true)
            && ! array_filter($removed, fn (string $w) => preg_match('/\b'.preg_quote($w, '/').'/iu', $s)));
        $segments = [$subject, ...$rest];

        $present = StyleVocabulary::extract(implode(', ', $segments));
        foreach ($up as $quality) {
            if (! in_array($quality, $present, true)) {
                $segments[] = $quality;
            }
        }

        return self::limit(implode(', ', array_unique([...$segments, ...$added])));
    }

    /**
     * One part of a request as words for a prompt, or null when it only speaks of qualities the rules already
     * handled ("make it warmer"): "add a sleeping cat" → "a sleeping cat", "remove the people" → "without the people"
     */
    private static function requestWords(string $part): ?string
    {
        $part = trim($part);
        $text = preg_replace('/^(?:please\s+|can\s+you\s+|could\s+you\s+|i\s+(?:want|would\s+like|\'d\s+like)\s+(?:to\s+)?)?/iu', '', $part) ?? $part;
        $text = preg_replace('/^(?:make\s+(?:it|the\s+(?:image|picture|photo))\s+|add(?:ing)?\s+|include\s+|put\s+|show\s+|with\s+)/iu', '', $text) ?? $text;
        $text = preg_replace('/^(?:remove|delete|drop|get\s+rid\s+of)\s+/iu', 'without ', $text) ?? $text;

        // Left once its qualities and small words go: anything to say?
        $leftover = StyleVocabulary::withoutQualityWords($text);
        $leftover = preg_replace('/\b(?:a|an|the|it|is|its|bit|little|lot|much|more|less|too|very|so|quite|really|slightly|make|look|looks|feel|feels|no|not|without|some|and|or|in|on|of|with|er|ish|light(?:er)?|colou?rs?)\b/iu', ' ', $leftover) ?? $leftover;
        if (! preg_match('/\p{L}{3,}/u', $leftover)) {
            return null;
        }

        return trim($text, " \t\n.!?") ?: null;
    }

    /** The words a "without …" part names ("without the people" → people) */
    private static function removedWords(string $part): array
    {
        if (! preg_match('/^without\s+(.+)$/iu', $part, $m)) {
            return [];
        }
        preg_match_all('/\p{L}{3,}/u', mb_strtolower($m[1]), $words);

        return array_values(array_diff($words[0], ['the', 'any', 'all', 'some', 'and']));
    }

    /**
     * Whether $text still shows what $source is about: most of its content words are there (or, for an idea
     * not written in English, which the model translates, any answer goes).
     */
    public static function keepsSubject(string $source, string $text, float $share = 0.5): bool
    {
        if (preg_match('/[^\x00-\x7F]/', $source) && ! preg_match('/[a-z]{3}/i', $source)) {
            return true;
        }
        preg_match_all('/[a-z][a-z\']{2,}/i', mb_strtolower($source), $m);
        $words = array_values(array_unique(array_diff($m[0], self::FILLER)));
        if ($words === []) {
            return true;
        }
        $haystack = mb_strtolower($text);
        $kept = array_filter($words, fn (string $w) => str_contains($haystack, mb_strlen($w) > 5 ? mb_substr($w, 0, 5) : rtrim($w, 's')));

        return count($kept) / count($words) >= $share;
    }

    /** The answer as one prompt: no lead-ins, labels, quotes, markdown or line breaks */
    private static function clean(string $text): ?string
    {
        $t = str_replace(["\r\n", "\r"], "\n", trim($text));
        $t = preg_replace('/^(?:(?:sure|certainly|of course|okay)[^\n]*\n+)?(?:here(?:\'s| is)[^\n:]*:\s*)/iu', '', $t) ?? $t;
        $t = preg_replace('/^\s*(?:new\s+)?(?:image\s+)?prompt\s*:\s*/iu', '', $t) ?? $t;
        // A note after the prompt is written to us, not to the image model
        $t = preg_replace('/\n+\s*\(?(?:note|explanation|this prompt)\b[^\n]*$/iu', '', $t) ?? $t;
        $t = preg_replace('/\*\*(.+?)\*\*|__(.+?)__|`/u', '$1$2', $t) ?? $t;
        $t = preg_replace('/^\s*[-*•]\s+/mu', '', $t) ?? $t;
        $t = self::squash(str_replace("\n", ', ', $t));
        $t = trim(preg_replace('/(?:,\s*){2,}/u', ', ', $t) ?? $t, " \t\"“”'");

        return mb_strlen($t) >= 15 ? self::limit($t) : null;
    }

    private static function refuses(string $text): bool
    {
        return (bool) preg_match('/^\s*(?:I\s+(?:cannot|can\'t|can’t|won\'t|won’t|am\s+(?:not\s+able|unable))|I\'m\s+(?:sorry|not\s+able|unable)|I’m\s+(?:sorry|not\s+able|unable)|Sorry,|I\s+apologi[sz]e|As\s+an\s+AI)\b/iu', $text);
    }

    /** A style preset without its words for qualities the person turned down */
    private static function withoutQualities(string $preset, array $avoid): string
    {
        if ($avoid === []) {
            return $preset;
        }
        $drop = StyleVocabulary::segmentsAbout($preset, $avoid);

        return implode(', ', array_filter(array_map('trim', explode(',', $preset)), fn (string $s) => ! in_array($s, $drop, true)));
    }

    private static function squash(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    /** At most MAX_PROMPT characters, cut after a whole phrase */
    private static function limit(string $prompt): string
    {
        if (mb_strlen($prompt) <= self::MAX_PROMPT) {
            return $prompt;
        }
        $cut = mb_substr($prompt, 0, self::MAX_PROMPT);
        $comma = mb_strrpos($cut, ',');

        return rtrim($comma !== false && $comma > self::MAX_PROMPT / 2 ? mb_substr($cut, 0, $comma) : $cut, ', ');
    }
}
