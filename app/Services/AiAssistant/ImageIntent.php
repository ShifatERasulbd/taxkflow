<?php

namespace App\Services\AiAssistant;

use App\Models\AiImage;
use App\Services\Writing\LocalModelWriter;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Reads a chat message about pictures with the local model (Ollama, the same one the rest of the assistant uses, so
 * nothing leaves this server) and says what the person wants:
 *  - draw: a new picture, with what it shows written as a clean English description (spelling fixed, chatter and
 *    style words left out, translated when needed), the main subject first: that is what Stable Diffusion draws best
 *  - change: the picture in this chat changed, written as the whole new picture ("in the sea" → "a sunset over the sea")
 *  - ask: a picture is wanted but not said what ("can you make an image if I guide you?"): never drawn as such
 *  - complaint: the last picture was wrong, with nothing said about what to change
 *  - other: not about pictures
 * A small model is good at telling these apart and at writing the scene, and unreliable with the finer parts, so
 * ImageRequest's rules keep the style, the shape, what to leave out and the words to set; ImagePlanner joins the two.
 * Null when the model is off, slow or gives an unusable answer: the rules then decide alone.
 */
final class ImageIntent
{
    public const DRAW = 'draw';

    public const CHANGE = 'change';

    public const ASK = 'ask';

    public const COMPLAINT = 'complaint';

    public const OTHER = 'other';

    /** A reading takes 3-10 s; while the image engine is drawing (the CPU is busy) it can take longer */
    private const MODEL_SECONDS = 25;

    private const MIN_SECONDS = 6;

    private const SYSTEM = <<<'TXT'
        You read one chat message sent to a picture-making assistant and work out what the person wants. Reply with JSON only.

        action:
        - "draw": they say what a NEW picture should show (a message that only describes a scene counts too).
        - "change": they want the picture already in this chat changed (background, colour, add or remove something, "make it ...", "update it ...").
        - "ask": they want a picture but have not said what it should show ("can you make an image?", "can I guide you?", "as I instruct you", "follow my instructions"). Never invent a subject.
        - "complaint": they say the picture was wrong or not what they wanted, and do not say what to change.
        - "other": not about pictures (questions about tasks or the app, facts, small talk, writing text or code).

        words: exact text to be written on the picture: a brand or shop name, a headline, a name in quotes. A made-up name like "Zentaro" or "4ever" is words, never a thing to draw. Empty if none.
        picture: for draw and change, what the picture shows, in plain English (translate if needed): the main subject first, then its details, the setting, the colours. Keep every detail they gave and add nothing. Fix spelling. Leave out style words (photo, sketch, watercolour, logo) and the words to write. For change: the whole previous picture with the change made. Empty when there is nothing to show but words.
        TXT;

    /** Worked examples: a small model follows the shape of an answer better than rules alone */
    private const EXAMPLES = [
        ["PICTURE IN THIS CHAT: none\nMESSAGE: can i tell you what to draw?", '{"action":"ask","words":"","picture":""}'],
        ["PICTURE IN THIS CHAT: none\nMESSAGE: an old man reading newspapper on a park bench in autumn, realistic photo", '{"action":"draw","words":"","picture":"an old man reading a newspaper on a park bench, autumn leaves on the ground"}'],
        ["PICTURE IN THIS CHAT: none\nMESSAGE: make a wide banner with the text Grand Opening, balloons and confetti, no people", '{"action":"draw","words":"Grand Opening","picture":"colourful balloons and confetti"}'],
        ["PICTURE IN THIS CHAT: none\nMESSAGE: typography of Zentaro in silver", '{"action":"draw","words":"Zentaro","picture":""}'],
        ["PICTURE IN THIS CHAT: a red bicycle leaning on a stone wall (style: photo)\nMESSAGE: make the bicycle blue and put snow on the ground", '{"action":"change","words":"","picture":"a blue bicycle leaning on a stone wall, snow on the ground"}'],
        ["PICTURE IN THIS CHAT: a cat sleeping on a sofa (style: illustration)\nMESSAGE: this is not what i asked for", '{"action":"complaint","words":"","picture":""}'],
        ["PICTURE IN THIS CHAT: a cat sleeping on a sofa (style: illustration)\nMESSAGE: write a leave application for tomorrow", '{"action":"other","words":"","picture":""}'],
    ];

    private const SCHEMA = [
        'type' => 'object',
        'properties' => [
            'action' => ['type' => 'string', 'enum' => [self::DRAW, self::CHANGE, self::ASK, self::COMPLAINT, self::OTHER]],
            'words' => ['type' => 'string'],
            'picture' => ['type' => 'string'],
        ],
        'required' => ['action', 'words', 'picture'],
    ];

    /** For a change: the picture as it is now and the change → the picture as it should be (one focused job does better) */
    private const CHANGE_SYSTEM = <<<'TXT'
        You change the description of a picture. You get what the picture shows now and the change the person asked for. Write what the picture shows after the change, as one short line of plain English: the main subject first.
        Rules:
        - Make the change, and keep everything else as it was.
        - Remove what they say to remove. Replace what they say to replace (a lake by the sea becomes the sea).
        - Add nothing they did not ask for. No style words (photo, watercolour, sketch), no picture shape (wide, square).
        - Reply with JSON only: {"picture": "..."}
        TXT;

    private const CHANGE_EXAMPLES = [
        ["NOW: a red bicycle leaning on a stone wall\nCHANGE: make the bicycle blue and put snow on the ground", '{"picture":"a blue bicycle leaning on a stone wall, snow on the ground"}'],
        ["NOW: a cat sleeping on a sofa in a living room\nCHANGE: put it in a garden instead", '{"picture":"a cat sleeping on a sofa in a garden"}'],
    ];

    public function __construct(private readonly LocalModelWriter $local)
    {
    }

    /**
     * What the picture shows after the change: "a sunset over a calm lake" + "put it in the sea" → "a sunset over the
     * sea". '' when the model can't say (the change is then added to the old prompt, as before).
     */
    public function rewrite(string $now, string $change): string
    {
        $messages = [['role' => 'system', 'content' => self::CHANGE_SYSTEM]];
        foreach (self::CHANGE_EXAMPLES as [$question, $answer]) {
            $messages[] = ['role' => 'user', 'content' => $question];
            $messages[] = ['role' => 'assistant', 'content' => $answer];
        }
        $messages[] = ['role' => 'user', 'content' => 'NOW: '.self::tidy($now, 400)."\nCHANGE: ".self::tidy($change, 400)];

        $json = $this->ask($messages, ['type' => 'object', 'properties' => ['picture' => ['type' => 'string']], 'required' => ['picture']], 120);
        $data = $json !== null ? json_decode($json, true) : null;

        return is_array($data) ? self::tidy((string) ($data['picture'] ?? ''), 400) : '';
    }

    /**
     * What the message wants: { action, picture, words }, or null when the model can't say (off, slow, unusable).
     * $image: the picture made last in this chat, if any.
     *
     * @return array{action: string, picture: string, words: string}|null
     */
    public function read(string $message, ?AiImage $image): ?array
    {
        $messages = [['role' => 'system', 'content' => self::SYSTEM]];
        foreach (self::EXAMPLES as [$question, $answer]) {
            $messages[] = ['role' => 'user', 'content' => $question];
            $messages[] = ['role' => 'assistant', 'content' => $answer];
        }
        $messages[] = ['role' => 'user', 'content' => 'PICTURE IN THIS CHAT: '.self::describe($image)."\nMESSAGE: ".mb_substr(trim($message), 0, 600)];

        $json = $this->ask($messages, self::SCHEMA, 160);

        return $json !== null ? self::parse($json) : null;
    }

    /** The model's answer to $messages, kept to the JSON $schema and decoded; null when it can't answer in time */
    public function json(array $messages, array $schema, int $tokens): ?array
    {
        $json = $this->ask($messages, $schema, $tokens);
        $data = $json !== null ? json_decode(trim($json), true) : null;

        return is_array($data) ? $data : null;
    }

    /** The model's JSON answer (Ollama keeps it to $schema), or null when it can't answer in time */
    private function ask(array $messages, array $schema, int $tokens): ?string
    {
        if (! $this->local->enabled() || $this->local->knownDown()) {
            return null;
        }
        $seconds = min(self::MODEL_SECONDS, $this->local->secondsLeft());
        if ($seconds < self::MIN_SECONDS) {
            return null;
        }

        try {
            $response = $this->local->http($seconds)->post($this->local->url('/api/chat'), [
                'model' => $this->local->model(),
                'stream' => false,
                'keep_alive' => $this->local->keepAlive(),
                'format' => $schema,
                'messages' => $messages,
                // The same context size as the other assistant features, so the model is not reloaded between them
                'options' => ['temperature' => 0, 'num_predict' => $tokens, 'num_ctx' => 2048],
            ]);
        } catch (Throwable $e) {
            $this->local->noteFailure($e);
            Log::info('AI Assistant: the local model could not read a picture request ('.class_basename($e).').');

            return null;
        }

        if (! $response->successful()) {
            Log::warning('AI Assistant: the local model answered '.$response->status().' to a picture request.');

            return null;
        }

        return (string) $response->json('message.content', '');
    }

    /** The model's JSON as { action, picture, words }, or null when it is not usable */
    public static function parse(string $json): ?array
    {
        $data = json_decode(trim($json), true);
        if (! is_array($data)) {
            return null;
        }
        $action = strtolower(trim((string) ($data['action'] ?? '')));
        if (! in_array($action, [self::DRAW, self::CHANGE, self::ASK, self::COMPLAINT, self::OTHER], true)) {
            return null;
        }

        return [
            'action' => $action,
            'picture' => self::tidy((string) ($data['picture'] ?? ''), 400),
            'words' => self::tidy((string) ($data['words'] ?? ''), 80),
        ];
    }

    /** The picture in this chat, as the model is told about it: "a sunset over a lake (style: watercolour), words on it: …" */
    public static function describe(?AiImage $image): string
    {
        if ($image === null || $image->status === AiImage::FAILED) {
            return 'none';
        }
        $what = trim((string) $image->idea) !== '' ? (string) $image->idea : (string) $image->prompt;
        $text = mb_substr(self::tidy($what, 300), 0, 300).' (style: '.($image->style ?: 'auto').')';
        if (is_array($image->lettering) && ($image->lettering['text'] ?? '') !== '') {
            $text .= ', words on it: "'.$image->lettering['text'].'"';
        }

        return $text;
    }

    private static function tidy(string $text, int $max): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text), " \t\n.\"'");

        return mb_substr($text, 0, $max);
    }
}
