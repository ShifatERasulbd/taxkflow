<?php

namespace App\Services\Writing;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Chat → Intelligence with a real language model on your own machine (Ollama, config services.local_ai): this
 * server, or another machine of yours where this server can't run it (shared hosting). It can write any topic in
 * natural language, and no text goes to an outside AI company. Returns null whenever it can't help (Ollama not
 * installed or not reachable, the model not downloaded, too slow for PHP's time limit, an unusable answer), and
 * ProfessionalWriter then uses its own rules instead. `php artisan intelligence:setup` checks and sets it up.
 */
class LocalModelWriter
{
    /** After a failed connection, messages don't try again for this long (each try would make the user wait) */
    private const DOWN_SECONDS = 60;

    private const DOWN_KEY = 'chat-intelligence:ai-down';

    /** Seconds kept back from PHP's time limit, so the rules can still write the message */
    private const SPARE_SECONDS = 4;

    /** Less time left than this, and the model isn't asked at all */
    private const MIN_SECONDS = 8;
    private const TONES = [
        'professional' => 'professional tone (polite, clear and warm)',
        'formal' => 'formal tone (courteous, no contractions, no emoji)',
        'friendly' => 'friendly tone (warm and relaxed but right for work, at most one emoji)',
    ];

    /** For a free topic: "professional tone" makes the model turn anything (a love letter) into a work message */
    private const FREE_TONES = [
        'professional' => 'polished and well-written, in a tone that suits the topic',
        'formal' => 'formal and courteous, in a tone that suits the topic (no contractions, no emoji)',
        'friendly' => 'warm and friendly, in a tone that suits the topic (at most one emoji)',
    ];

    private const LENGTHS = [
        'short' => 'one or two sentences',
        'standard' => 'three to five sentences',
        'detailed' => 'six to nine sentences in two or three short paragraphs',
    ];

    /** Most words a message may take, by length (a token is about three quarters of a word) */
    private const MAX_TOKENS = ['short' => 140, 'standard' => 300, 'detailed' => 520];

    public function enabled(): bool
    {
        return (bool) config('services.local_ai.enabled', true) && (string) config('services.local_ai.url') !== '';
    }

    public function model(): string
    {
        return (string) config('services.local_ai.model', 'llama3.2:3b');
    }

    /** A readable name for the model ("llama3.2:3b" → "Llama 3.2 3B") */
    public function modelName(): string
    {
        $model = $this->model();
        if (preg_match('/^([a-z]+)([\d.]*)(?::(\d+(?:\.\d+)?)b)?/i', $model, $m)) {
            return trim(ucfirst($m[1]).' '.$m[2].(isset($m[3]) && $m[3] !== '' ? ' '.$m[3].'B' : ''));
        }

        return $model;
    }

    /**
     * Loads the model into memory (the first message after a while otherwise waits for it), and says whether
     * it is ready.
     */
    public function warm(): bool
    {
        if (! $this->enabled()) {
            return false;
        }
        $seconds = min(60, $this->secondsLeft());
        if ($seconds < self::MIN_SECONDS) {
            return false;
        }
        try {
            $response = $this->http($seconds)->post($this->url('/api/generate'), ['model' => $this->model(), 'keep_alive' => $this->keepAlive()]);
            // Found it again: messages may use it at once
            $this->remember(fn () => Cache::forget(self::DOWN_KEY));

            return $response->successful();
        } catch (Throwable $e) {
            $this->noteFailure($e);

            return false;
        }
    }

    /**
     * A request to Ollama: with the token when there is one (a machine reached over the internet checks it),
     * and the app's CA bundle for an https URL when PHP has no CA store (resources/certs/cacert.pem).
     */
    public function http(int $timeout): PendingRequest
    {
        $request = Http::connectTimeout(3)->timeout(max(1, $timeout))->acceptJson();
        if ($token = $this->token()) {
            $request = $request->withToken($token);
        }
        if ($bundle = $this->caBundle()) {
            $request = $request->withOptions(['verify' => $bundle]);
        }

        return $request;
    }

    public function token(): ?string
    {
        return (string) config('services.local_ai.token') ?: null;
    }

    /** The CA bundle for an https URL, when PHP has no CA store of its own; null when none is needed */
    public function caBundle(): ?string
    {
        if (! str_starts_with((string) config('services.local_ai.url'), 'https://')) {
            return null;
        }
        $bundle = (string) config('services.local_ai.ca_bundle') ?: resource_path('certs/cacert.pem');
        $hasStore = (string) ini_get('curl.cainfo') !== '' || (string) ini_get('openssl.cafile') !== '';

        return ! $hasStore && is_file($bundle) ? $bundle : null;
    }

    public function url(string $path): string
    {
        return rtrim((string) config('services.local_ai.url'), '/').$path;
    }

    /**
     * Seconds this request may still wait for the model: the configured timeout, but never past PHP's own time
     * limit (often 30 seconds on shared hosting), which would end the request with an error instead of the
     * rules' message.
     */
    public function secondsLeft(): int
    {
        $timeout = max(10, (int) config('services.local_ai.timeout', 90));
        $limit = (int) ini_get('max_execution_time');
        if ($limit <= 0) {
            return $timeout;
        }
        $started = defined('LARAVEL_START') ? LARAVEL_START : (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true));

        return (int) min($timeout, floor($limit - (microtime(true) - $started) - self::SPARE_SECONDS));
    }

    /** Couldn't connect at all: skip the model for a minute. (Slow isn't down, so a timeout doesn't count.) */
    public function noteFailure(Throwable $e): void
    {
        // "Operation timed out" is a slow answer; "Connection timed out" / refused / unresolved is a machine not there
        if ($e instanceof ConnectionException && ! str_contains(strtolower($e->getMessage()), 'operation timed out')) {
            $this->remember(fn () => Cache::put(self::DOWN_KEY, true, self::DOWN_SECONDS));
        }
    }

    public function knownDown(): bool
    {
        return (bool) $this->remember(fn () => Cache::get(self::DOWN_KEY), false);
    }

    /** The cache only saves a wait: when it isn't usable (no cache table yet on a new server), messages go on */
    private function remember(callable $use, mixed $otherwise = null): mixed
    {
        try {
            return $use();
        } catch (Throwable) {
            return $otherwise;
        }
    }

    /** How the model writes: the same for every message, so it stays in its memory between messages */
    private const SYSTEM = <<<'TXT'
        You write chat messages for the sender, ready to send to the person or group in "To". Most are about work; some are personal. The sender gives a topic; you write the message itself, in the first person, as the sender.
        The topic says what the message is about or what kind of message it is. Write exactly that kind of message: for "sick leave tomorrow", the message asking for sick leave; for "love letter", a romantic love letter; for "a poem for my mother", the poem itself; for "thank the team for the quick dispatch", the thank-you message.
        Write from the sender's side: a topic is about the sender, unless it names someone else. "Sick leave tomorrow" means the sender is unwell and asks for leave; it does not approve anyone's leave.
        Rules:
        - Write only the message. No subject line, no title, no notes, no quotation marks, nothing like "Here is".
        - Use only the facts in the topic and the details. Never claim anything the sender did not say: no "I have prepared a presentation", no "it was due last week", no places, documents, numbers, names or reasons that you were not given.
        - Never give a reason the sender did not give.
        - Refer to other people by name or as "they"; never guess "he" or "she".
        - Never write placeholders such as [Name] or [Date]. If a detail is missing, keep that part general.
        - Write dates as they are given in the details.
        - Clear, natural, correct English.
        TXT;

    /** Worked examples: they show the model the kind of answer wanted better than rules alone */
    private const EXAMPLES = [
        [
            "To: Sarah (a direct chat)\nTopic: sick leave\nPurpose: the sender is unwell and asks for sick leave.\nWrite it: professional tone; three to five sentences; start with \"Hi Sarah,\"; no sign-off.",
            "Hi Sarah,\n\nI'm not feeling well and won't be able to come to work. I'd like to take a sick day to rest and recover. I'll keep an eye on my messages in case anything urgent comes up.\n\nThank you for understanding.",
        ],
        [
            "To: everyone in the group chat\nTopic: thank the warehouse team for the quick dispatch\nPurpose: the sender thanks the warehouse team.\nWrite it: friendly tone; three to five sentences; start with \"Hi everyone,\"; no sign-off.",
            "Hi everyone,\n\nA big thank you to the warehouse team for getting the orders dispatched so quickly! Your speed and care made a real difference, and it hasn't gone unnoticed. Thanks for always going the extra mile.",
        ],
    ];

    /**
     * What a message the app's rules recognised is for, from the sender's side (TopicReader's intents), so a small
     * model doesn't get it backwards ("sick leave tomorrow" is asking for leave, not granting it).
     */
    private const PURPOSES = [
        'leave' => 'the sender asks for leave', 'sick_leave' => 'the sender is unwell and asks for sick leave',
        'late' => 'the sender lets them know the sender will be late', 'early_leave' => 'the sender asks to leave early',
        'wfh' => 'the sender asks to work from home', 'out_of_office' => 'the sender lets them know the sender will be away',
        'meeting' => 'the sender invites them to a meeting', 'meeting_reminder' => 'the sender reminds them about a meeting',
        'reschedule' => 'the sender asks to move a meeting to another time', 'cancel_meeting' => 'the sender cancels a meeting',
        'reminder' => 'the sender reminds them about something', 'follow_up' => 'the sender follows up and asks for an update',
        'status_update' => 'the sender shares a progress update', 'completed' => 'the sender reports that the work is done',
        'delay' => 'the sender warns that something will be late', 'extension' => 'the sender asks for more time',
        'apology' => 'the sender apologises', 'apology_late_reply' => 'the sender apologises for replying late',
        'thanks' => 'the sender thanks {who}', 'congrats' => 'the sender congratulates {who}',
        'birthday' => 'the sender wishes {who} a happy birthday', 'welcome' => 'the sender welcomes {who} to the team',
        'farewell' => 'the sender says goodbye to {who}, who is leaving', 'farewell_self' => 'the sender is leaving and says goodbye',
        'resignation' => 'the sender resigns from their job', 'request' => 'the sender asks them to do something',
        'help' => 'the sender asks for their help', 'approval' => 'the sender asks for their approval',
        'feedback' => 'the sender asks for their feedback', 'announcement' => 'the sender announces news',
        'launch' => 'the sender announces a launch', 'holiday_notice' => 'the sender announces that the office will be closed',
        'festival_greeting' => 'the sender sends festival greetings', 'issue' => 'the sender reports a problem',
        'payment' => 'the sender reminds them about a payment', 'order_update' => 'the sender gives an update on an order',
        'order_shipped' => 'the sender lets them know an order has been shipped', 'order_delivered' => 'the sender lets them know an order has been delivered',
        'received' => 'the sender confirms that they received something', 'confirmation' => 'the sender confirms something',
        'introduction' => 'the sender introduces {who}', 'introduce_self' => 'the sender introduces themselves',
        'invitation' => 'the sender invites them to an event', 'training' => 'the sender invites them to a training session',
        'handover' => 'the sender hands over their work', 'assign' => 'the sender gives them a task',
        'quotation' => 'the sender asks for a price quotation', 'condolence' => 'the sender offers condolences',
        'get_well' => 'the sender wishes {who} a quick recovery', 'awareness' => 'the sender shares a short message with the team about the topic',
    ];

    /** The purpose of a recognised message ("the sender is unwell and asks for sick leave"); null to let the model decide */
    public static function purpose(string $intent, ?string $person = null): ?string
    {
        $purpose = self::PURPOSES[$intent] ?? null;

        return $purpose === null ? null : str_replace('{who}', $person ?? 'them', $purpose);
    }

    /**
     * A message about a topic. $facts: what the app worked out for sure (dates written out), one per line;
     * $purpose: what the message is for, when the app's rules recognised it.
     */
    public function write(string $topic, WritingContext $ctx, string $tone, string $length, int $variant, array $facts = [], ?string $purpose = null): ?string
    {
        $user = implode("\n", array_filter([
            'From: '.$ctx->sender.($ctx->department ? " ({$ctx->department} department)" : ''),
            'To: '.$this->audience($ctx),
            'Today: '.$ctx->now()->format('l, j F Y'),
            $facts ? "Details:\n- ".implode("\n- ", $facts) : null,
            'Topic: '.$topic,
            $purpose ? 'Purpose: '.$purpose.'.' : null,
            'Write it: '.$this->instructions($ctx, $tone, $length, free: true).'.',
        ]));

        // Without the work examples: they pull a free topic ("love letter") back into a work message
        return $this->ask($user, $ctx, $tone, $length, $variant, 0.4, examples: false);
    }

    /**
     * A message the app's rules drafted for a topic they recognised, rewritten in natural words. The draft fixes
     * the facts and who asks what, so the model only has to make it read well.
     */
    public function rewrite(string $draft, string $topic, WritingContext $ctx, string $tone, string $length, int $variant, ?string $purpose = null): ?string
    {
        $user = implode("\n", array_filter([
            'To: '.$this->audience($ctx),
            'Topic: '.$topic,
            $purpose ? 'Purpose: '.$purpose.'.' : null,
            'Task: below is a draft of this message. Rewrite it in natural, fluent words, so it sounds like a real person wrote it. Keep every fact exactly as it is (dates, times, names, numbers, reasons) and keep who asks for what. Add nothing new: no date, day, time or number that is not in the draft.',
            'Draft:',
            $draft,
            'Write it: '.$this->instructions($ctx, $tone, $length).'.',
        ]));

        return $this->ask($user, $ctx, $tone, $length, $variant, 0.4);
    }

    /** The user's own draft, rewritten to read professionally without changing what it says */
    public function improve(string $draft, WritingContext $ctx, string $tone, string $length, int $variant): ?string
    {
        $salam = (bool) preg_match('/^\s*(?:assalamu?\s*(?:o|a)?\s*alaikum|assalamualaikum|asalamualaikum|salam|salaam)\b/iu', $draft);
        $user = implode("\n", [
            'To: '.$this->audience($ctx),
            'Task: rewrite this draft so it reads well and professionally. Keep its meaning and every fact in it, and add nothing new. Fix the grammar, spelling, short forms and punctuation, and word any request politely.',
            'Draft:',
            $draft,
            'Write it: '.$this->instructions($ctx, $tone, $length, improving: true, keepGreeting: $salam).'.',
        ]);

        return $this->ask($user, $ctx, $tone, $length, $variant, 0.2, keepGreeting: $salam);
    }

    /** "professional tone; three to five sentences; start with "Hi Sarah,"; no sign-off" */
    private function instructions(WritingContext $ctx, string $tone, string $length, bool $improving = false, bool $keepGreeting = false, bool $free = false): string
    {
        $greeting = Courtesy::greeting($ctx, $tone, 0);
        $signoff = Courtesy::signoff($ctx, $tone, $length, 0);
        $tones = $free ? self::FREE_TONES : self::TONES;

        return implode('; ', [
            $tones[$tone] ?? $tones['professional'],
            $improving && $length === 'standard' ? 'about as long as the draft' : (self::LENGTHS[$length] ?? self::LENGTHS['standard']),
            $keepGreeting ? 'keep the draft\'s greeting' : 'start with "'.$greeting.'"'.($length === 'short' ? ' and go on in the same line' : ''),
            $signoff ? 'end with "'.str_replace("\n", ' ', $signoff).'"' : 'no sign-off',
        ]);
    }

    private function ask(string $user, WritingContext $ctx, string $tone, string $length, int $variant, float $temperature, bool $keepGreeting = false, bool $examples = true): ?string
    {
        // Off, or found unreachable a moment ago: the rules write it at once
        if (! $this->enabled() || $this->knownDown()) {
            return null;
        }
        $messages = [['role' => 'system', 'content' => self::SYSTEM]];
        foreach ($examples ? self::EXAMPLES : [] as [$asked, $answer]) {
            $messages[] = ['role' => 'user', 'content' => $asked];
            $messages[] = ['role' => 'assistant', 'content' => $answer];
        }
        $messages[] = ['role' => 'user', 'content' => $user];

        try {
            // A second try when the answer makes up a date or a number, if PHP's time limit leaves room for it;
            // after that the rules' message is used
            foreach ([0, 1] as $attempt) {
                $seconds = $this->secondsLeft();
                if ($seconds < self::MIN_SECONDS) {
                    Log::info('Chat Intelligence: not enough time left in this request for the local AI model.');

                    return null;
                }
                $response = $this->http($seconds)
                    ->post($this->url('/api/chat'), [
                        'model' => $this->model(),
                        'stream' => false,
                        'keep_alive' => $this->keepAlive(),
                        'messages' => $messages,
                        'options' => [
                            'temperature' => $attempt ? 0.2 : ($variant > 0 ? min(0.95, $temperature + 0.15) : $temperature),
                            'top_p' => 0.9,
                            // "Try another" gives a different, but repeatable, message
                            'seed' => 42 + $variant * 7919 + $attempt,
                            'num_predict' => self::MAX_TOKENS[$length] ?? 300,
                            'num_ctx' => 2048,
                        ],
                    ]);
                if (! $response->successful()) {
                    Log::warning('Chat Intelligence: the local AI model answered '.$response->status(), ['body' => mb_substr($response->body(), 0, 300)]);

                    return null;
                }

                $text = $this->clean((string) $response->json('message.content', ''), $ctx, $tone);
                if ($text === null || self::refuses($text)) {
                    return null;
                }
                if (! self::invents($text, $user."\n".$ctx->sender."\n".($ctx->recipient ?? ''))) {
                    return $this->shape($text, $ctx, $tone, $length, $keepGreeting);
                }
                Log::info('Chat Intelligence: the local AI model made up a date or a number; '.($attempt ? 'using the rules instead.' : 'trying again.'), ['answer' => mb_substr($text, 0, 400)]);
            }

            return null;
        } catch (Throwable $e) {
            // Not running, not reachable or too slow: the rules write the message instead
            $this->noteFailure($e);
            Log::info('Chat Intelligence: the local AI model is not available ('.class_basename($e).': '.mb_substr($e->getMessage(), 0, 160).').');

            return null;
        }
    }

    /** "I cannot write that…": the model declined, so the rules write the message */
    private static function refuses(string $text): bool
    {
        return (bool) preg_match('/^\s*(?:I\s+(?:cannot|can\'t|can’t|won\'t|won’t|am\s+(?:not\s+able|unable))|I\'m\s+(?:sorry|not\s+able|unable)|I’m\s+(?:sorry|not\s+able|unable)|Sorry,\s+(?:I|but)|I\s+apologi[sz]e,?\s+but|As\s+an\s+AI)\b/iu', $text);
    }

    /**
     * Whether the answer names a day, a month or a number that the request didn't give it (a small model may
     * add "as of next Monday, 4th December" on its own). Dates and numbers are where a made-up detail does harm.
     */
    public static function invents(string $text, string $source): bool
    {
        $src = mb_strtolower($source);
        $txt = mb_strtolower($text);

        foreach (['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'] as $day) {
            if (str_contains($txt, $day) && ! str_contains($src, $day)) {
                return true;
            }
        }
        $months = ['january', 'february', 'march', 'april', 'june', 'july', 'august', 'september', 'october', 'november', 'december'];
        foreach ($months as $month) {
            if (preg_match('/\b'.substr($month, 0, 3).'(?:'.substr($month, 3).')?\b/u', $txt) && ! preg_match('/\b'.substr($month, 0, 3).'/u', $src)) {
                return true;
            }
        }
        // Numbers: "5%", "27th", "3:00 PM" (an hour on the clock may be written "3" or "15" in the topic)
        preg_match_all('/\d+/u', $src, $given);
        $given = array_map('intval', $given[0]);
        preg_match_all('/(?<![\p{L}])(\d+)(?::(\d{2}))?/u', $txt, $found, PREG_SET_ORDER);
        foreach ($found as $m) {
            $n = (int) $m[1];
            $hour = isset($m[2]) && $m[2] !== '';
            if (! in_array($n, $given, true) && ! ($hour && in_array($n + 12, $given, true)) && ! in_array($n, [0, 1], true)) {
                return true;
            }
        }

        return false;
    }

    /** The answer as a message: without lead-ins, subject lines, markdown and placeholders */
    private function clean(string $text, WritingContext $ctx, string $tone): ?string
    {
        $t = str_replace(["\r\n", "\r"], "\n", trim($text));
        $t = preg_replace('/^(?:(?:sure|certainly|of course)[^\n]*\n+)?(?:here(?:\'s| is)[^\n]*:\s*\n+)/iu', '', $t) ?? $t;
        $t = preg_replace('/^\s*subject\s*:[^\n]*\n+/imu', '', $t) ?? $t;
        $t = preg_replace('/\*\*(.+?)\*\*|__(.+?)__/u', '$1$2', $t) ?? $t;
        $t = trim($t, " \t\n\"“”");
        $t = preg_replace('/\[(?:your\s+name|name|sender(?:\'s)?\s+name|your\s+full\s+name)\]/iu', $ctx->sender, $t) ?? $t;
        // A line with a placeholder left in it says nothing true: it goes
        $t = preg_replace('/^[^\n]*\[[^\]\n]{2,40}\][^\n]*\n?/mu', '', $t) ?? $t;
        // "Note: …" written to us, not to the reader
        $t = preg_replace('/\n+\s*\(?(?:note|explanation)\s*:[^\n]*$/iu', '', $t) ?? $t;
        if ($tone === 'formal') {
            $t = preg_replace('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}\x{200D}]/u', '', $t) ?? $t;
        }
        $t = trim(preg_replace("/\n{3,}/", "\n\n", $t) ?? $t);

        return mb_strlen($t) >= 8 ? mb_substr($t, 0, 5000) : null;
    }

    /**
     * The same greeting and sign-off as every other Intelligence message (Courtesy), whatever the model wrote for
     * them: a short message greets on its line, a longer one on a line of its own.
     */
    private function shape(string $t, WritingContext $ctx, string $tone, string $length, bool $keepGreeting): string
    {
        // Its sign-off: "Best regards,\nAnik" (or one on the last line), "Thanks,\nAnik", or the name alone
        $sender = preg_quote($ctx->sender, '/');
        $first = preg_quote($ctx->senderFirst(), '/');
        // (on a line of its own, or after a full stop: "we'll do our best." keeps its "best")
        $t = preg_replace('/(?:\n+|(?<=[.!?])\s+)\s*(?:best\s+regards|kind\s+regards|warm(?:est)?\s+regards|regards|best\s+wishes|best|cheers|sincerely|yours\s+(?:sincerely|truly|faithfully))\s*[,.!]?\s*(?:\n+\s*[^\n]{1,40}|[ \t]*(?:'.$sender.'|'.$first.'))?\s*$/iu', '', $t) ?? $t;
        $t = preg_replace('/\n+\s*(?:thanks|thank\s+you|many\s+thanks)\s*,\s*\n+\s*[^\n]{1,40}\s*$/iu', '', $t) ?? $t;
        $t = preg_replace('/\n+\s*[-–—]?\s*(?:'.$sender.'|'.$first.')\s*$/iu', '', $t) ?? $t;
        $t = rtrim($t);

        if (! $keepGreeting) {
            $greeting = Courtesy::greeting($ctx, $tone, 0);
            $t = preg_replace('/^\s*(?:hi|hello|hey|dear|good\s+(?:morning|afternoon|evening)|greetings)\b[^\n,!.:]{0,40}[,!.:]?[ \t]*/iu', '', $t, 1, $greeted) ?? $t;
            $body = ltrim($t);
            if ($length === 'short') {
                // "Hi Sarah, I'm …": the rest goes on in small letters, unless it starts with I or a name
                $body = preg_replace('/\s*\n+\s*/u', ' ', $body) ?? $body;
                $firstWord = preg_split('/[\s,]+/u', $body)[0] ?? '';
                $keepCapital = preg_match('/^I(?:\'|’|$)/u', $firstWord) || preg_match('/^\p{Lu}{2,}/u', $firstWord)
                    || in_array($firstWord, array_filter([$ctx->recipient, ...$ctx->people]), true);
                $t = $greeting.' '.($keepCapital ? $body : Wording::lcfirst($body));
            } else {
                $t = $greeting."\n\n".Wording::ucfirst($body);
            }
        }

        $signoff = Courtesy::signoff($ctx, $tone, $length, 0);

        return trim(preg_replace("/\n{3,}/", "\n\n", $t) ?? $t).($signoff ? "\n\n".$signoff : '');
    }

    private function audience(WritingContext $ctx): string
    {
        if (! $ctx->group) {
            return ($ctx->recipient ?? 'a colleague').' (a direct chat)';
        }
        $names = $ctx->people ? ' ('.implode(', ', array_slice($ctx->people, 0, 8)).(count($ctx->people) > 8 ? ', and others' : '').')' : '';

        return 'everyone in the group chat'.($ctx->groupName ? ' "'.$ctx->groupName.'"' : '').$names;
    }

    public function keepAlive(): string
    {
        return (string) config('services.local_ai.keep_alive', '30m');
    }
}
