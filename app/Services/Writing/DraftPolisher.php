<?php

namespace App\Services\Writing;

/**
 * Chat → Intelligence → Improve my draft: makes the user's own message professional without changing what it
 * says. Writes out short forms (u, pls, tmrw), drops slang, turns orders into polite requests ("send the file" →
 * "Could you please send the file?"), fixes capitals and punctuation, and adds a greeting and closing that suit
 * the tone. Rules inside the app, no outside service.
 */
final class DraftPolisher
{
    /** Chat slang that has no place in a work message */
    private const SLANG = [
        'lol' => '', 'lmao' => '', 'rofl' => '', 'haha' => '', 'hahaha' => '', 'hahahaha' => '', 'hehe' => '', 'hehehe' => '',
        'bro' => '', 'dude' => '', 'yo' => '',
    ];

    /** Chat words → their professional form (professional and formal tones) */
    private const CASUAL = [
        'yeah' => 'yes', 'yea' => 'yes', 'ya' => 'yes', 'yep' => 'yes', 'yup' => 'yes', 'nope' => 'no', 'nah' => 'no',
        'okk' => 'okay', 'okey' => 'okay', 'k' => 'okay', 'kk' => 'okay', 'ok' => 'okay', 'oki' => 'okay',
        'you guys' => 'you', 'guys' => 'everyone', 'no worries' => 'no problem', 'np' => 'no problem', 'no prob' => 'no problem',
        'btw' => 'also', 'fyi' => 'for your information', 'imo' => 'in my opinion', 'imho' => 'in my opinion',
        'idk' => 'I am not sure', 'tbh' => 'to be honest', 'afaik' => 'as far as I know', 'thanks a lot' => 'thank you very much',
        'thanks so much' => 'thank you so much', 'thank u' => 'thank you', 'kinda' => 'somewhat', 'sorta' => 'somewhat',
        'gr8' => 'great', 'thnq' => 'thank you', 'tq' => 'thank you', 'sry' => 'sorry', 'srry' => 'sorry', 'soz' => 'sorry',
        'nvm' => 'never mind', 'ttyl' => 'talk to you later', 'brb' => 'I will be right back', 'omw' => 'on my way',
        'ppl' => 'people', 'tho' => 'though', 'thru' => 'through', 'cud' => 'could', 'wud' => 'would', 'shud' => 'should',
        'r u' => 'are you', 'wat' => 'what', 'wht' => 'what', 'dis' => 'this', 'dat' => 'that', 'gud' => 'good',
        'mrng' => 'morning', 'morng' => 'morning', 'nite' => 'night', 'tonite' => 'tonight', 'awesome' => 'great',
        'super excited' => 'very excited', 'hiya' => 'hello', 'cya' => 'see you',
    ];

    /** Phrases that read oddly in international business English → the usual wording */
    private const PHRASING = [
        'kindly do the needful' => 'please take the necessary action', 'do the needful' => 'take the necessary action',
        'kindly revert' => 'please get back to me', 'please revert' => 'please get back to me', 'revert back' => 'reply',
        'revert soon' => 'reply soon', 'prepone' => 'bring forward', 'preponed' => 'brought forward',
        'today itself' => 'today', 'tomorrow itself' => 'tomorrow', 'now itself' => 'right now',
        'discuss about' => 'discuss', 'discussed about' => 'discussed', 'discussing about' => 'discussing',
        'return back' => 'return', 'repeat again' => 'repeat', 'cope up with' => 'cope with', 'out of station' => 'out of town',
        'updation' => 'update', 'your good name' => 'your name', 'good name' => 'name', 'pass the message' => 'pass on the message',
        'i am having fever' => 'I have a fever', 'having fever' => 'have a fever', 'i have fever' => 'I have a fever',
        'reply me' => 'reply to me', 'explain me' => 'explain to me', 'request you to' => 'kindly ask you to',
        'same to you' => 'the same to you', 'what is the update' => 'is there an update',
    ];

    /** Orders that become polite requests ("send the file" → "Could you please send the file?") */
    private const POLITE_VERBS = [
        'send', 'give', 'share', 'check', 'call', 'do', 'update', 'reply', 'confirm', 'fix', 'look', 'prepare', 'forward',
        'submit', 'finish', 'complete', 'review', 'bring', 'come', 'arrange', 'provide', 'make', 'inform', 'find', 'print',
        'upload', 'add', 'remove', 'change', 'correct', 'approve', 'sign', 'pay', 'transfer', 'book', 'order', 'collect',
        'contact', 'email', 'mail', 'resend', 'join', 'attend', 'explain', 'clarify', 'handle', 'start', 'stop', 'delete',
    ];

    private const QUESTION_WORDS = ['can', 'could', 'would', 'will', 'shall', 'should', 'may', 'do', 'does', 'did', 'is', 'are', 'was', 'were', 'have', 'has', 'what', 'when', 'where', 'why', 'how', 'who', 'which', 'whom', 'whose', 'any'];

    /**
     * @return array{text: string, changes: list<string>}
     */
    public function polish(string $draft, WritingContext $ctx, string $tone, string $length, int $variant): array
    {
        $changes = [];
        $text = trim(str_replace(["\r\n", "\r"], "\n", $draft));

        // ALL CAPS reads as shouting
        $letters = preg_replace('/[^\p{L}]/u', '', $text);
        $upper = preg_replace('/[^\p{Lu}]/u', '', $letters);
        if (mb_strlen($letters) >= 8 && mb_strlen($upper) / max(1, mb_strlen($letters)) > 0.6) {
            $text = mb_strtolower($text);
            $changes[] = 'Turned off all capitals';
        }

        [$text, $greeting] = $this->takeGreeting($text);
        [$text, $hadSignoff] = $this->takeSignoff($text, $ctx);

        $text = Wording::replaceWords($text, Wording::APOSTROPHES, $apostrophes);
        $text = Wording::replaceWords($text, Wording::SHORT_FORMS, $short);
        $text = Wording::replaceWords($text, self::SLANG, $slang);
        $casual = 0;
        if ($tone !== 'friendly') {
            $text = Wording::replaceWords($text, self::CASUAL, $casual);
        }
        $text = Wording::replaceWords($text, self::PHRASING, $phrasing);
        if ($short + $apostrophes > 0) {
            $changes[] = 'Wrote out '.($short + $apostrophes).' short '.($short + $apostrophes === 1 ? 'form' : 'forms');
        }
        if ($slang + $casual > 0) {
            $changes[] = 'Replaced casual words';
        }
        if ($phrasing > 0) {
            $changes[] = 'Smoothed the phrasing';
        }

        [$text, $polite] = $this->politeness($text, $tone);
        if ($polite > 0) {
            $changes[] = $polite === 1 ? 'Made the request polite' : "Made {$polite} requests polite";
        }

        $before = $text;
        $text = $this->punctuation($text, $tone);
        $text = $this->sentences($text);
        if ($tone === 'formal') {
            $text = Wording::expandContractions($text);
        }
        if (preg_replace('/\s+/u', ' ', $before) !== preg_replace('/\s+/u', ' ', $text)) {
            $changes[] = 'Fixed capitals and punctuation';
        }

        // Greeting, closing and sign-off
        $body = Wording::tidy($text);
        if ($body === '') {
            return ['text' => trim($draft), 'changes' => ['Nothing to improve yet']];
        }
        $out = $body;
        $hasClosing = (bool) preg_match('/\b(?:thank\s+you|thanks|regards|appreciate|cheers|grateful)\b[^\n]*$/iu', $body);
        // A one-line reply ("Okay, I will do it.") needs no closing line
        if ($length !== 'short' && ! $hasClosing && str_word_count($body) >= 6) {
            $asks = preg_match('/\?|\bplease\b|\bcould\s+you\b|\bkindly\b/iu', $body);
            $close = match ($tone) {
                'formal' => $asks ? 'Thank you for your time and assistance.' : 'Thank you for your understanding.',
                'friendly' => $asks ? 'Thanks so much!' : 'Thanks!',
                default => 'Thank you.',
            };
            $out .= "\n\n".$close;
            $changes[] = 'Added a closing line';
        }

        if ($greeting['kind'] === 'salam') {
            $out = $greeting['line']."\n\n".$out;
        } elseif ($greeting['kind'] !== null || $length !== 'short') {
            $line = Courtesy::greeting($ctx, $tone, $variant, $greeting['name']);
            $out = $length === 'short' ? $line.' '.$this->lowerAfterGreeting($out) : $line."\n\n".$out;
            if ($greeting['kind'] === null) {
                $changes[] = 'Added a greeting';
            }
        }
        if ($signoff = Courtesy::signoff($ctx, $tone, $length, $variant, null, $hadSignoff)) {
            $out .= "\n\n".$signoff;
            if (! $hadSignoff) {
                $changes[] = 'Added a sign-off';
            }
        }

        return ['text' => Wording::tidy($out), 'changes' => $changes ?: ['Your message already reads well']];
    }

    /**
     * Takes the greeting off the start ("hi rahim,", "hello team") so a toned one can replace it; "Assalamu
     * Alaikum" stays as written.
     *
     * @return array{0: string, 1: array{kind: ?string, name: ?string, line: ?string}}
     */
    private function takeGreeting(string $text): array
    {
        if (preg_match('/^(?<line>(?:assalamu?\s*(?:o|a)?\s*alaikum|assalamualaikum|asalamualaikum|salam|salaam)(?:\s+wa\s+rahmatullah\w*)?(?:\s+\p{L}+)?)\s*[,.!]*\s*/iu', $text, $m)) {
            $line = Wording::ucfirst(preg_replace('/^(assalamu?)\s*(?:o|a)?\s*(alaikum)/iu', 'Assalamu Alaikum', trim($m['line'])));

            return [mb_substr($text, mb_strlen($m[0])), ['kind' => 'salam', 'name' => null, 'line' => Wording::ensureEnd($line, ',')]];
        }
        if (preg_match('/^(?:hi+|hello+|hey+|hlw|helo|hallo|dear|good\s+(?:morning|afternoon|evening)|greetings)\b(?:\s+(?<name>(?!there\b|all\b|team\b|everyone\b|guys\b|sir\b|madam\b)\p{L}[\p{L}\'’-]*))?(?:\s+(?:there|all|team|everyone|guys|sir|madam))?\s*[,.!:]*\s*(?:\n+|(?=\p{L}))/iu', $text, $m)) {
            $name = isset($m['name']) && $m['name'] !== '' ? Wording::ucfirst($m['name']) : null;
            if ($name !== null && in_array(mb_strtolower($name), array_merge(Wording::ACTION_VERBS, ['i', 'can', 'could', 'please', 'how', 'are', 'is', 'just', 'hope', 'thanks', 'thank', 'good', 'we']), true)) {
                // "hi can you …": no name, and the rest of the line is the message
                $rest = preg_replace('/^(?:hi+|hello+|hey+|hlw|helo|hallo|dear|good\s+(?:morning|afternoon|evening)|greetings)\b\s*[,.!:]*\s*/iu', '', $text);

                return [$rest, ['kind' => 'hi', 'name' => null, 'line' => null]];
            }

            return [mb_substr($text, mb_strlen($m[0])), ['kind' => 'hi', 'name' => $name, 'line' => null]];
        }

        return [$text, ['kind' => null, 'name' => null, 'line' => null]];
    }

    /** Takes a sign-off line off the end ("Thanks,\nAnik", "Regards") so a toned one can replace it */
    private function takeSignoff(string $text, WritingContext $ctx): array
    {
        $first = preg_quote($ctx->senderFirst(), '/');
        $pattern = '/\n+\s*(?:best\s+regards|kind\s+regards|warm\s+regards|regards|best|cheers|sincerely|yours\s+sincerely|br|rgds|thanks|thank\s+you|thx)\s*[,.!]*\s*(?:\n+\s*(?:'.$first.'|[\p{L} .]{2,40}))?\s*$/iu';
        if (preg_match($pattern, $text, $m)) {
            return [mb_substr($text, 0, mb_strlen($text) - mb_strlen($m[0])), true];
        }
        if (preg_match('/\n+\s*(?:-\s*)?'.$first.'\s*$/iu', $text, $m)) {
            return [mb_substr($text, 0, mb_strlen($text) - mb_strlen($m[0])), true];
        }

        return [$text, false];
    }

    /**
     * Requests worded politely: "send the report" → "Could you please send the report?", "can you check" →
     * "Could you please check", "I want" → "I would like". Friendly keeps it lighter ("Please send …").
     *
     * @return array{0: string, 1: int}
     */
    private function politeness(string $text, string $tone): array
    {
        $count = 0;
        $verbs = implode('|', self::POLITE_VERBS);
        $lines = preg_split('/\n/u', $text) ?: [];
        foreach ($lines as &$line) {
            $parts = preg_split('/(?<=[.!?])\s+/u', $line) ?: [];
            foreach ($parts as &$sentence) {
                $s = trim($sentence);
                if ($s === '' || preg_match('/^[-*•\d]/u', $s)) {
                    continue;
                }
                $end = preg_match('/[.!?]$/u', $s) ? mb_substr($s, -1) : '';
                $core = rtrim($s, '.!? ');

                // "can you send" / "can u pls send" / "will you check"
                if (preg_match('/^(?:can|will|would|could)\s+you\s+(?:please\s+|kindly\s+|pls\s+)?(?<rest>.+)$/iu', $core, $m)) {
                    if (! preg_match('/^could\s+you\s+please\b/iu', $core) && $tone !== 'friendly') {
                        $sentence = 'Could you please '.$m['rest'].'?';
                        $count++;
                    } elseif ($end !== '?') {
                        $sentence = $core.'?';
                    }

                    continue;
                }
                // "I need you to send" → "Could you please send"
                if ($tone !== 'friendly' && preg_match('/^(?:i|we)\s+(?:need|want)\s+you\s+to\s+(?<rest>.+)$/iu', $core, $m)) {
                    $sentence = 'Could you please '.$m['rest'].'?';
                    $count++;

                    continue;
                }
                // "tell me …" → "Please let me know …"; "let me know" → "Please let me know"
                if (preg_match('/^(?:tell|inform)\s+me\b\s*(?<rest>.*)$/iu', $core, $m)) {
                    $sentence = ($tone === 'friendly' ? 'Let me know' : 'Please let me know').($m['rest'] !== '' ? ' '.$m['rest'] : '').'.';
                    $count++;

                    continue;
                }
                if (preg_match('/^let\s+me\s+know\b/iu', $core) && $tone !== 'friendly') {
                    $sentence = 'Please '.Wording::lcfirst($core).($end === '?' ? '.' : ($end ?: '.'));
                    $count++;

                    continue;
                }
                // An order: "send the file", "check this asap"
                if (preg_match('/^(?<verb>'.$verbs.')\b\s+(?<rest>\S.*)$/iu', $core, $m)) {
                    $verb = mb_strtolower($m['verb']);
                    $rest = $m['rest'];
                    if ($tone === 'formal' && $verb === 'give' && preg_match('/^me\b/iu', $rest)) {
                        $verb = 'provide';
                        $rest = preg_replace('/^me\b/iu', 'me with', $rest);
                    }
                    $sentence = $tone === 'friendly' ? "Please {$verb} {$rest}." : "Could you please {$verb} {$rest}?";
                    $count++;

                    continue;
                }
                // "please send …" stays an instruction in a friendly or professional tone; a question in a formal one
                if ($tone === 'formal' && preg_match('/^please\s+(?<rest>(?:'.$verbs.')\b.+)$/iu', $core, $m)) {
                    $sentence = 'Could you please '.$m['rest'].'?';
                    $count++;

                    continue;
                }
                if ($tone !== 'friendly') {
                    $replaced = preg_replace(
                        ['/^(I|we)\s+want\s+to\b/iu', '/^(I|we)\s+want\b/iu', '/^sorry\s+for\b/iu', '/^sorry\b(?!\s+to)/iu', '/^thanks\b/iu', '/^no\s+problem\b/iu'],
                        $tone === 'formal'
                            ? ['$1 would like to', '$1 would like', 'I apologise for', 'I apologise', 'Thank you', 'That is no problem at all']
                            : ['$1 would like to', '$1 would like', 'Apologies for', 'Sorry', 'Thank you', 'No problem'],
                        $core,
                    );
                    if ($replaced !== $core) {
                        $sentence = $replaced.($end ?: '');
                        if (! preg_match('/^(?:Thank you|No problem|Sorry)$/u', $replaced)) {
                            $count += preg_match('/would like/u', $replaced) ? 1 : 0;
                        }
                    }
                }
            }
            unset($sentence);
            $line = implode(' ', $parts);
            // One "please" is enough: "Could you please send it and please check …" → "… and check …"
            $line = preg_replace_callback('/\b(could you please|please)\b(.*?)(?=[.!?]|$)/iu', function (array $m) {
                return $m[1].preg_replace('/\s+(?:please|kindly|pls)\b/iu', '', $m[2]);
            }, $line) ?? $line;
        }
        unset($line);

        return [implode("\n", $lines), $count];
    }

    private function punctuation(string $text, string $tone): string
    {
        $text = preg_replace(['/!{2,}/u', '/\?{2,}/u', '/[!?]{2,}/u', '/\.{4,}/u', '/,{2,}/u'], ['!', '?', '?', '...', ','], $text);
        // "its urgent" → "it's urgent" (where "its" can't be "belonging to it")
        $text = preg_replace_callback(
            '/\b(i)ts\b(?=\s+(?:urgent|important|done|ready|okay|ok|fine|not|been|a|an|the|very|really|so|too|going|already|still|just|getting|late|possible|over|time|alright|all|my|your|our|working|broken|down|up|here|there|true|correct|wrong|good|great|confirmed|approved|pending|available|due|raining|ok)\b)/iu',
            fn ($m) => $m[1]."t's",
            $text,
        ) ?? $text;
        // "Okay I will" → "Okay, I will"
        $text = preg_replace('/(^|[.!?]\s+|\n)(okay|yes|no|sure|thanks|well|also|sorry|noted|alright|understood)\s+(?=\p{L})(?!(?:problem|worries|one|thank|you|doubt|longer|more|need|way|matter)\b)/iu', '$1$2, ', $text) ?? $text;
        // "…, really appreciated" → "… I really appreciate it."
        $text = preg_replace('/,\s*(?:really\s+|much\s+|very\s+much\s+|highly\s+|truly\s+)?appreciated\s*([.!]?)\s*$/imu', '. I really appreciate it$1', $text) ?? $text;
        if ($tone === 'formal') {
            $text = preg_replace('/(^|[.!?]\s+|\n)okay,\s*/iu', '$1Certainly, ', $text) ?? $text;
        }
        if ($tone === 'formal') {
            // No emoji or smileys in a formal message
            $text = preg_replace('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}\x{200D}]/u', '', $text);
            $text = preg_replace('/(?<!\S)[:;=8][\-o\*\']?[\)\]\(\[dDpP\/\\\\|@3](?!\S)/u', '', $text);
            $text = str_replace('!', '.', $text);
        }

        return $text;
    }

    /** Every sentence starts with a capital and ends with a full stop, or a question mark when it asks */
    private function sentences(string $text): string
    {
        $lines = preg_split('/\n/u', $text) ?: [];
        foreach ($lines as &$line) {
            $line = trim(preg_replace('/[ \t]+/u', ' ', $line));
            if ($line === '') {
                continue;
            }
            // List items keep their own ending
            if (preg_match('/^(?:[-*•]|\d+[.)])\s/u', $line)) {
                $line = preg_replace_callback('/^((?:[-*•]|\d+[.)])\s+)(\p{Ll})/u', fn ($m) => $m[1].mb_strtoupper($m[2]), $line);

                continue;
            }
            $parts = preg_split('/(?<=[.!?])\s+/u', $line) ?: [];
            foreach ($parts as &$sentence) {
                $sentence = Wording::ucfirst(trim($sentence));
                $firstWord = mb_strtolower(preg_split('/[\s,]+/u', $sentence)[0] ?? '');
                $sentence = Wording::ensureEnd($sentence, in_array($firstWord, self::QUESTION_WORDS, true) ? '?' : '.');
            }
            unset($sentence);
            $line = implode(' ', $parts);
        }
        unset($line);

        return implode("\n", $lines);
    }

    private function lowerAfterGreeting(string $text): string
    {
        $first = preg_split('/[\s,]+/u', $text)[0] ?? '';

        return preg_match('/^I(?:\'|’|$)/u', $first) || preg_match('/^\p{Lu}{2,}/u', $first) ? $text : Wording::lcfirst($text);
    }
}
