<?php

namespace App\Services\Writing;

use App\Services\Subtasks\Text;

/**
 * Reads a chat topic ("sick leave tomorrow", "meeting at 3pm about the new collection", "please send the sales
 * report by friday") into what the message is for (an Intents key) and the details to write it with: when,
 * how long, by when, why, who, and what it is about. Typos and short forms are allowed.
 */
final class TopicReader
{
    private const MAX = 500;

    /** Intents whose messages use the deadline ("… by Friday?") */
    private const USES_DEADLINE = ['request', 'assign', 'help', 'approval', 'feedback', 'follow_up', 'quotation', 'issue', 'reminder', 'invitation', 'training', 'received', 'extension'];

    /** Intents whose messages don't name a subject */
    private const NO_SUBJECT = [
        'leave', 'sick_leave', 'late', 'early_leave', 'wfh', 'out_of_office', 'birthday', 'festival_greeting', 'farewell',
        'farewell_self', 'resignation', 'condolence', 'get_well', 'introduce_self', 'inform', 'awareness',
    ];

    /** Intents that stay what they are when the topic is written as a sentence ("I cannot come tomorrow") */
    private const KEEP_OVER_SENTENCE = [
        'leave', 'sick_leave', 'late', 'early_leave', 'wfh', 'out_of_office', 'apology', 'apology_late_reply', 'birthday',
        'festival_greeting', 'condolence', 'get_well', 'thanks', 'congrats', 'welcome', 'farewell_self', 'resignation',
    ];

    /** Intents whose message is mostly about leave, and so counts the days */
    private const AWAY = ['leave', 'sick_leave', 'wfh', 'out_of_office'];

    /** Words that start a topic but say nothing about it ("write a message about …") */
    private const LEAD = '(?:please|kindly|with|can\s+you|could\s+you|would\s+you|will\s+you|i\s+want\s+to|i\s+would\s+like\s+to|i\s+need\s+to|i\s+need|i\s+want|we\s+need|we\s+want|need\s+to|want\s+to|like\s+to|need|needs|write|writing|make|create|draft|compose|generate|give|a|an|some|professional|formal|polite|nice|short|long|brief|quick|small|proper|good|text|message|messages|mail|email|e-mail|note|letter|post|reply|response|chat|to|for|about|regarding|concerning|on|of|that|tell|telling|inform|informing|let|know|saying|say|so|and|but|also|just|me|us|is|are|was|will|be|it\s+is|there\s+is|there\s+are|the\s+topic\s+of|topic|subject|request|requesting|asking|ask|everyone|everybody|all\s+staff|(?:the\s+|my\s+|our\s+)?team(?=\s+(?:to|about|for|that|on)\b))';

    /** Words that end a topic but say nothing about it */
    private const TRAIL = '(?:please|thanks|thank\s+you|as\s+soon\s+as\s+possible|urgently|urgent|now|soon|for\s+me|to\s+me|a|an|the|and|or|of|for|to|with|on|in|at|by|from|about|regarding|it|that|this|is|are|was|be|everyone|all|message|text|right\s+away|immediately|again|too|also|as\s+well|request|so|me|is\s+due|due)';

    /** People a topic is addressed to rather than about ("tell the team", "for my boss") */
    private const AUDIENCE = '(?:team|teams|everyone|everybody|all|staff|employees|colleagues|members|guys|boss|manager|management|supervisor|hr|sir|madam|him|her|them|you|us)';

    /** What a problem word says about the thing that has it: [one, more than one] */
    private const PROBLEMS = [
        'not working' => ['is not working', 'are not working'], 'broken' => ['is broken', 'are broken'],
        'damaged' => ['is damaged', 'are damaged'], 'damage' => ['is damaged', 'are damaged'],
        'defective' => ['is faulty', 'are faulty'], 'defect' => ['is faulty', 'are faulty'], 'faulty' => ['is faulty', 'are faulty'],
        'missing' => ['is missing', 'are missing'], 'wrong' => ['is incorrect', 'are incorrect'], 'incorrect' => ['is incorrect', 'are incorrect'],
        'crashed' => ['keeps crashing', 'keep crashing'], 'crashing' => ['keeps crashing', 'keep crashing'],
        'error' => ['is showing an error', 'are showing an error'], 'is down' => ['is down', 'are down'],
        'failed' => ['has failed', 'have failed'], 'mismatch' => ['does not match', 'do not match'], 'shortage' => ['is running short', 'are running short'],
    ];

    /** Things people ask for, which take "the" after the verb ("send report" → "send the report") */
    private const OBJECT_WORDS = [
        'report', 'file', 'document', 'presentation', 'slides', 'sheet', 'spreadsheet', 'list', 'data', 'stock', 'order',
        'shipment', 'sample', 'samples', 'design', 'designs', 'photo', 'photos', 'picture', 'pictures', 'details', 'information',
        'budget', 'plan', 'schedule', 'payment', 'link', 'contract', 'agreement', 'proposal', 'quotation', 'quote', 'price',
        'catalogue', 'catalog', 'brief', 'draft', 'website', 'page', 'summary', 'minutes', 'agenda', 'receipt', 'bill',
        'account', 'form', 'application', 'ticket', 'task', 'project', 'product', 'products', 'listing', 'listings', 'inventory',
        'label', 'labels', 'box', 'parcel', 'package', 'delivery', 'tracking', 'size', 'artwork', 'logo', 'fabric', 'trims',
        'pattern', 'tech', 'invoice', 'invoices', 'timesheet', 'timesheets', 'attendance', 'salary', 'payroll', 'meeting',
        'sales', 'monthly', 'weekly', 'daily', 'final', 'updated', 'latest', 'revised', 'full', 'complete', 'pending',
        'current', 'new', 'old', 'last', 'purchase', 'production', 'packing', 'shipping', 'courier', 'address', 'files',
        'documents', 'reports', 'issue', 'problem', 'error', 'system', 'software', 'app', 'printer', 'computer', 'email',
        'mail', 'banner', 'post', 'video', 'images', 'image', 'content', 'copy', 'measurements', 'specs', 'specification',
        'costing', 'cost', 'estimate', 'target', 'targets', 'results', 'figures', 'numbers', 'records', 'accounts',
    ];

    private string $firstWord = '';

    /** Where in the topic each intent's first matching word is (0 = the first word) */
    private array $firstAt = [];

    public function __construct(private readonly WritingContext $ctx)
    {
    }

    /**
     * @return array{intent: string, third: bool, greet_name: ?string, slots: array<string, string>, understood: list<string>}
     */
    public function read(string $topic, int $variant = 0): array
    {
        $text = $this->normalize($topic);
        $lower = mb_strtolower($text);
        $this->firstWord = preg_split('/\s+/u', $text)[0] ?? '';

        $when = (new WhenFinder($this->ctx->now()))->find($text);
        $rest = $when['rest'];

        // "as soon as possible" is a deadline of its own
        $urgent = false;
        $rest = preg_replace_callback('/\b(?:as\s+soon\s+as\s+possible|urgently|urgent|immediately|right\s+away|today\s+itself)\b/iu', function () use (&$urgent) {
            $urgent = true;

            return ' ';
        }, $rest) ?? $rest;

        $reason = $this->reason($rest);
        $rest = $reason['rest'];
        $person = $this->person($rest);
        $rest = $person['rest'];

        $action = $this->askedAction($rest);
        [$intent, $hits, $scores] = $this->intent($lower, $action);
        $theme = $this->theme($lower);
        $festival = $this->festival($lower);
        $matched = $intent;

        // Second thoughts on the winner. A topic written as a sentence ("the new machines will arrive next week")
        // is passed on as it is, unless a strong match says what it is for
        $statement = $this->statement($text);
        if ($statement !== null && $intent !== null && ! in_array($intent, self::KEEP_OVER_SENTENCE, true) && (
            ($scores[$intent] ?? 0) < 4
            || (preg_match('/\bwill\b/iu', $text) && in_array($intent, ['order_delivered', 'order_shipped', 'completed', 'received'], true))
        )) {
            $intent = null;
        }
        if ($theme && ($intent === null || in_array($intent, ['reminder', 'feedback', 'status_update', 'meeting'], true) || ($scores[$intent] ?? 0) < 4)) {
            $intent = 'awareness';
        }
        $ill = $reason['illness'] !== null || $reason['sick'];
        if ($ill && ! $reason['family'] && in_array($intent, [null, 'leave', 'out_of_office'], true)) {
            $intent = 'sick_leave';
            $statement = null;
        }
        if ($intent === 'sick_leave' && $reason['family']) {
            $intent = 'leave';
        }
        if ($intent === 'introduction' && $person['name'] === null) {
            $intent = isset($scores['launch']) ? 'launch' : 'announcement';
        }
        if ($intent === 'festival_greeting' && $festival === null && ! str_contains($lower, 'greet')) {
            $intent = 'holiday_notice';
        }
        // "sorry I missed the meeting": what happened, in the user's own words
        if ($intent === 'apology' && preg_match('/\b(?:sorry|apologi[sz]e|apologies)\b\s*(?:that\s+|for\s+(?=(?:i|we)\b))?(?<c>(?:i|we|my|our|it|the)\b.{3,})$/iu', $text, $m)) {
            $statement = $this->clause($m['c']);
        }
        if ($intent !== null) {
            $statement = $intent === 'apology' ? $statement : null;
        } else {
            $intent = match (true) {
                $statement !== null => 'inform',
                $action !== null => 'request',
                default => 'general',
            };
        }
        if ($intent === 'reminder') {
            [$remindAction, $remindStatement] = $this->reminderParts($rest, $text);
            $action = $remindAction ?? $action;
            $statement = $remindStatement;
        }

        // What the message is about (the messages about leave, greetings and the like don't say)
        $subject = null;
        if (! in_array($intent, self::NO_SUBJECT, true)) {
            $subject = $this->subject(
                $rest,
                $hits[$intent] ?? [],
                $action !== null && in_array($intent, ['request', 'assign', 'reminder'], true),
                in_array($intent, ['meeting', 'meeting_reminder', 'reschedule', 'cancel_meeting'], true),
            );
        }
        if ($subject !== null && in_array($intent, ['request', 'assign', 'reminder', 'general'], true) && $action === null && $this->startsWithVerb($subject, $intent)) {
            $action = $subject;
            $subject = null;
        }
        if ($action !== null && ! in_array($intent, ['request', 'assign', 'reminder'], true)) {
            $action = null;
        }
        if ($action !== null) {
            $action = $this->objectArticle($this->trimEdges($action));
            // An action starts with what to do; "love letter" left on its own is what it's about
            if (! in_array(Wording::words($action)[0] ?? '', Wording::ACTION_VERBS, true)) {
                $subject = $action !== '' && $subject === null ? $this->withArticle($action, $intent, false) : $subject;
                $action = null;
                if ($intent === 'request') {
                    $intent = 'general';
                }
            } else {
                $subject = null;
            }
        }

        if ($intent === 'apology' && $statement !== null) {
            $subject = null;
        }

        $third = $person['name'] !== null && in_array($intent, Intents::ABOUT_SOMEONE, true);
        // "Rahim, please prepare the slides" in a group: the message greets Rahim and asks them
        $greetName = $person['name'] !== null && $this->ctx->group && in_array($intent, ['request', 'assign', 'help', 'feedback', 'approval', 'follow_up'], true)
            ? preg_split('/\s+/u', $person['name'])[0]
            : null;
        if ($subject !== null) {
            if ($person['isRecipient']) {
                $subject = preg_replace('/\b(?:his|her|their)\b/iu', 'your', $subject);
            }
            $subject = $this->withArticle($subject, $intent, $third);
        }

        $slots = $this->slots($intent, $when, $reason, $person, $subject, $action, $statement, $urgent, $theme, $festival, $hits[$intent] ?? [], $variant, $third);

        // Sure of what the topic is for: it starts with it ("sick leave …", "meeting …", "please send …"), the match
        // is strong, or a clear sign settled it (an illness, a single theme word). Otherwise it is a guess, and
        // the AI model reads the topic itself ("motivate the team before the busy Eid season" isn't an Eid greeting).
        $wordCount = count(Wording::words($text));
        $confident = match (true) {
            in_array($intent, ['general', 'inform'], true) => false,
            $intent === 'awareness' => $wordCount <= 3,
            $intent !== $matched => in_array($intent, ['sick_leave', 'leave'], true),
            default => ($scores[$intent] ?? 0) >= 5.5 || ($this->firstAt[$intent] ?? PHP_INT_MAX) <= 1,
        };

        return [
            'intent' => $intent,
            'confident' => $confident,
            'third' => $third,
            'greet_name' => $greetName,
            'slots' => $slots,
            'understood' => $this->understood($intent, $slots, $reason, $person['name']),
            'tip' => preg_match('/[^\p{Latin}\p{Common}\p{Inherited}]/u', $text)
                ? 'Some words were not recognised. For the best result, write the topic in English.'
                : null,
        ];
    }

    /**
     * What the app can tell for sure from a topic, for the AI model to use as it is: dates written out
     * ("tomorrow (Monday, 23 November)"), times, deadlines, how long. Lines for the model, labels for the user,
     * and the topic with its short forms written out (and Bangla words in English).
     *
     * @return array{lines: list<string>, labels: list<string>, topic: string}
     */
    public function facts(string $topic): array
    {
        $text = $this->normalize($topic);
        $when = (new WhenFinder($this->ctx->now()))->find($text);
        $lines = [];
        $labels = [];
        $add = function (string $line, string $label) use (&$lines, &$labels) {
            $lines[] = $line;
            $labels[] = Wording::ucfirst($label);
        };
        if ($when['when'] !== null) {
            $add('When: '.$when['when'], $when['when_np'] ?? $when['when']);
        }
        if ($when['time'] !== null) {
            $add('Time: '.$when['time'], $when['time_np'] ?? $when['time']);
        }
        if ($when['deadline'] !== null) {
            $add('Deadline: '.$when['deadline'], $when['deadline']);
        }
        if ($when['duration'] !== null) {
            $add('How long: '.$when['span'], $when['span']);
        } elseif (($when['days'] ?? 0) > 1 && $when['end'] !== null) {
            $add('How long: '.Wording::number($when['days']).' days', Wording::number($when['days']).' days');
        }
        if ($when['delay_by'] !== null) {
            $add('Delayed '.$when['delay_by'], 'Delayed '.$when['delay_by']);
        }

        return ['lines' => $lines, 'labels' => $labels, 'topic' => $text];
    }

    /* ---------------- the text ---------------- */

    private function normalize(string $topic): string
    {
        $t = trim(preg_replace('/\s+/u', ' ', $topic) ?? $topic);
        $t = mb_substr($t, 0, self::MAX);
        // Bangla digits and words ("৩টায়" → "at 3", "আগামীকাল ছুটি" → "tomorrow leave")
        $t = strtr($t, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
        $t = preg_replace('/(\d{1,2})\s*টা(?:য়|য়)?/u', 'at $1', $t) ?? $t;
        $t = Wording::replaceWords($t, Wording::BANGLA);
        $t = Wording::expandContractions($t);
        $t = Wording::replaceWords($t, Wording::TOPIC_FORMS + Wording::SHORT_FORMS);
        $t = Wording::replaceWords($t, array_map(fn (string $c) => Wording::expandContractions($c), Wording::APOSTROPHES));
        $t = preg_replace('/^["\'“”‘’\s]+|["\'“”‘’.!?\s]+$/u', '', $t) ?? $t;

        return trim($t);
    }

    /* ---------------- why ---------------- */

    /**
     * @return array{rest: string, phrase: ?string, label: ?string, illness: ?string, sick: bool, family: bool}
     */
    private function reason(string $rest): array
    {
        $out = ['rest' => $rest, 'phrase' => null, 'label' => null, 'illness' => null, 'sick' => false, 'family' => false];
        $lower = mb_strtolower($rest);

        // A family member who is ill: "my son is sick"
        $family = implode('|', array_map(fn ($f) => preg_quote($f, '/'), Intents::FAMILY));
        if (preg_match('/\b(?:my\s+)?(?<who>'.$family.')\b[^.,;]{0,20}?\b(?:is\s+|are\s+|has\s+been\s+)?(?:sick|ill|unwell|not\s+well|in\s+(?:the\s+)?hospital|hospitali[sz]ed|admitted)\b/iu', $rest, $m)) {
            $who = mb_strtolower($m['who']);
            $out['phrase'] = in_array($who, ['parents'], true) ? 'as my parents are unwell' : "as my {$who} is unwell";
            $out['label'] = 'Family member unwell';
            $out['family'] = true;
            $out['rest'] = str_replace($m[0], ' ', $rest);
            $out['rest'] = preg_replace('/\b(?:because(?:\s+of)?|due\s+to|as|since)\s*$/iu', ' ', $out['rest']) ?? $out['rest'];

            return $out;
        }

        // Illness: "fever", "the flu"
        foreach (Intents::ILLNESSES as $phrase => $words) {
            foreach ($words as $word) {
                if (preg_match('/\b'.preg_quote($word, '/').'\b/iu', $lower)) {
                    $out['illness'] = $phrase;
                    break 2;
                }
            }
        }
        foreach (Intents::SICK_WORDS as $word) {
            if (preg_match('/\b'.preg_quote($word, '/').'\b/iu', $lower)) {
                $out['sick'] = true;
                break;
            }
        }

        // "because …", "due to …", "as I …"
        $clause = null;
        $pattern = '/\b(?<prep>because\s+of|because|due\s+to|owing\s+to|as\s+a\s+result\s+of|on\s+account\s+of|as(?=\s+(?:i|we|my|our|there)\b)|since(?=\s+(?:i|we|my|our|there)\b))\s+(?<clause>.+?)(?=\s*(?:[,.;!?]|\band\s+(?:i|we)\b|\bbut\b|\bso\b|$))/iu';
        if (preg_match($pattern, $rest, $m) && ! preg_match('/^(?:we\s+)?(?:discussed|agreed|mentioned|requested|usual|per)\b/iu', $m['clause'])) {
            $clause = trim($m['clause']);
            $prep = mb_strtolower(preg_replace('/\s+/', ' ', $m['prep']));
            $out['rest'] = str_replace($m[0], ' ', $rest);
        }

        $known = null;
        $searchIn = $clause !== null ? mb_strtolower($clause) : $lower;
        foreach (Intents::REASONS as $reason) {
            foreach ($reason['words'] as $word) {
                if (preg_match('/\b'.preg_quote($word, '/').'\b/iu', $searchIn)) {
                    $known = $reason;
                    break 2;
                }
            }
        }

        if ($clause !== null) {
            $isIll = $out['illness'] !== null || $out['sick'];
            if ($isIll && (str_word_count($clause) <= 5 || $known === null)) {
                // "because I have fever": the message says it in its own words
                $out['phrase'] = null;
            } elseif ($known !== null && str_word_count($clause) <= 5) {
                $out['phrase'] = $known['phrase'];
                $out['label'] = $known['label'];
            } else {
                $clause = preg_replace('/^(?:i|we)\s+(?:am|are)\s+having\b/iu', 'I have', $clause);
                $out['phrase'] = (in_array($prep, ['because', 'as', 'since'], true) ? 'as ' : 'due to ').$clause;
                $out['label'] = Wording::ucfirst($clause);
            }
        } elseif ($known !== null && ! ($out['illness'] !== null || $out['sick'])) {
            $out['phrase'] = $known['phrase'];
            $out['label'] = $known['label'];
            foreach ($known['words'] as $word) {
                $out['rest'] = preg_replace('/\b(?:for\s+(?:a\s+|my\s+|the\s+)?|of\s+)?'.preg_quote($word, '/').'\b/iu', ' ', $out['rest'], 1) ?? $out['rest'];
            }
        }
        if ($out['illness'] !== null || $out['sick']) {
            // (The illness stays in the text: the messages about being ill don't use what is left of it)
            $out['label'] ??= $out['illness'] !== null ? Wording::ucfirst($out['illness']) : 'Unwell';
        }

        return $out;
    }

    /* ---------------- who ---------------- */

    /**
     * Someone the topic names: a person in this chat ("Rahim"), or a name after welcome / thank / congratulate.
     *
     * @return array{rest: string, name: ?string, isRecipient: bool}
     */
    private function person(string $rest): array
    {
        $none = ['rest' => $rest, 'name' => null, 'isRecipient' => false];

        foreach ($this->ctx->people as $first) {
            if (mb_strlen($first) >= 3 && preg_match('/\b'.preg_quote($first, '/').'(?:[\'’]s)?\b/iu', $rest, $m)) {
                return $this->named($rest, $m[0], $first);
            }
        }

        $triggers = 'welcome|welcoming|congratulate|congratulating|congratulations\s+to|thank|thanks\s+to|thank\s+you\s+to|introduce|introducing|meet|farewell\s+to|goodbye\s+to|birthday\s+to|happy\s+birthday|wish|wishing|contact|hand\s+over\s+to|handover\s+to|handing\s+over\s+to|assign\s+(?:it\s+|this\s+)?to|with';
        if (preg_match_all('/\b(?<trigger>(?i:'.$triggers.'))\s+(?:(?i:mr|mrs|ms|miss|dr)\.?\s+)?(?<name>\p{L}[\p{L}\'’-]*(?:\s+\p{Lu}[\p{L}\'’-]+)?)/u', $rest, $all, PREG_SET_ORDER)) {
            foreach ($all as $m) {
                $name = $m['name'];
                $firstName = mb_strtolower(preg_split('/\s+/u', $name)[0]);
                // "with" only leads to a name written with a capital ("a meeting with John")
                $weak = mb_strtolower($m['trigger']) === 'with';
                if (in_array($firstName, Intents::NOT_NAMES, true) || mb_strlen($firstName) < 2 || ($weak && ! preg_match('/^\p{Lu}/u', $name))) {
                    continue;
                }
                if (in_array($firstName, Wording::ACTION_VERBS, true) || in_array($firstName, Wording::DETERMINERS, true) || $this->isCommonWord($firstName)) {
                    continue;
                }
                // A second word only when it is a capitalised name too
                $parts = preg_split('/\s+/u', $name);
                if (count($parts) > 1 && ! preg_match('/^\p{Lu}/u', $parts[1])) {
                    $name = $parts[0];
                }

                return $this->named($rest, $name, implode(' ', array_map(fn ($p) => Wording::ucfirst($p), preg_split('/\s+/u', $name))));
            }
        }

        return $none;
    }

    private function named(string $rest, string $found, string $name): array
    {
        $isRecipient = ! $this->ctx->group && $this->ctx->recipient !== null
            && mb_strtolower(preg_split('/\s+/u', $name)[0]) === mb_strtolower($this->ctx->recipient);
        $rest = preg_replace('/\b'.preg_quote($found, '/').'\b,?/u', ' ', $rest, 1) ?? $rest;

        return ['rest' => $rest, 'name' => $isRecipient ? null : $name, 'isRecipient' => $isRecipient];
    }

    /** Ordinary words that may follow "meet" or "wish" ("meet the deadline", "wish you luck") */
    private function isCommonWord(string $word): bool
    {
        return in_array($word, [
            'deadline', 'deadlines', 'target', 'targets', 'expectations', 'requirements', 'client', 'buyer', 'everyone',
            'happy', 'merry', 'eid', 'new', 'good', 'great', 'best', 'a', 'my', 'your', 'our', 'their', 'this', 'that',
            'regards', 'luck', 'all', 'up', 'later', 'soon', 'now', 'today', 'tomorrow', 'there', 'here', 'online', 'offline',
            'office', 'work', 'home', 'lunch', 'dinner', 'meeting', 'call', 'help', 'support', 'details', 'information',
        ], true);
    }

    /* ---------------- what for ---------------- */

    /**
     * The intent with the highest score (an earlier one wins a tie), the words that matched (taken out of the
     * topic later), and every intent's score.
     *
     * @return array{0: ?string, 1: array<string, list<string>>, 2: array<string, float>}
     */
    private function intent(string $lower, ?string $action): array
    {
        $words = Wording::words($lower);
        $scores = [];
        $hits = [];
        $firstAt = [];
        // What comes after "about" is the subject ("a meeting about the invoice" is a meeting, not a payment reminder),
        // and what the topic starts with weighs a little more ("reminder: …")
        $about = null;
        foreach ($words as $i => $word) {
            if (in_array($word, ['about', 'regarding', 'concerning', 're'], true)) {
                $about = $i;
                break;
            }
        }
        foreach (Intents::KEYS as $intent => $keys) {
            // Longer phrases first, and each word counts once: "leave request" scores as itself, not also as "leave"
            uksort($keys, fn ($a, $b) => substr_count($b, ' ') + substr_count($b, '+') <=> substr_count($a, ' ') + substr_count($a, '+') ?: $keys[$b] <=> $keys[$a]);
            $taken = [];
            foreach ($keys as $key => $weight) {
                $keep = str_starts_with($key, '=');
                $key = ltrim($key, '=');
                $matched = [];
                $positions = [];
                foreach (explode('+', $key) as $part) {
                    $phrase = explode(' ', $part);
                    $at = $this->findPhrase($words, $phrase);
                    if ($at === null) {
                        continue 2;
                    }
                    $positions = array_merge($positions, range($at, $at + count($phrase) - 1));
                    $matched[] = implode(' ', array_slice($words, $at, count($phrase)));
                }
                if (array_intersect($positions, $taken)) {
                    continue;
                }
                $taken = array_merge($taken, $positions);
                $start = min($positions);
                $firstAt[$intent] = min($firstAt[$intent] ?? PHP_INT_MAX, $start);
                if ($about !== null && $start > $about) {
                    $weight *= 0.4;
                } elseif ($start <= 1) {
                    $weight += 1;
                }
                $scores[$intent] = ($scores[$intent] ?? 0) + $weight;
                if (! $keep) {
                    $hits[$intent] = array_values(array_unique(array_merge($hits[$intent] ?? [], $matched)));
                }
            }
        }

        // "please send …", "can you check …": a request, unless something more specific scores higher
        if ($action !== null) {
            $scores['request'] = ($scores['request'] ?? 0) + 4.5;
            $firstAt['request'] = 0;
        }
        $this->firstAt = $firstAt;

        $best = null;
        $bestScore = 0.0;
        foreach (array_keys(Intents::KEYS) as $intent) {
            if (($scores[$intent] ?? 0) > $bestScore) {
                $best = $intent;
                $bestScore = $scores[$intent];
            }
        }

        return [$bestScore >= 1.5 ? $best : null, $hits, $scores];
    }

    /** Where a phrase starts among the words (with the usual endings and small typos allowed), or null */
    private function findPhrase(array $words, array $phrase): ?int
    {
        $n = count($phrase);
        for ($i = 0; $i + $n <= count($words); $i++) {
            for ($j = 0; $j < $n; $j++) {
                if (! $this->sameWord($words[$i + $j], $phrase[$j])) {
                    continue 2;
                }
            }

            return $i;
        }

        return null;
    }

    private function sameWord(string $word, string $key): bool
    {
        if ($word === $key) {
            return true;
        }
        $last = substr($key, -1);
        $stem = substr($key, 0, -1);
        $forms = [$key.'s', $key.'es', $key.'ed', $key.'d', $key.'ing', rtrim($key, 'e').'ing', $key.$last.'ing', $key.$last.'ed', $key.'er', $key.'ers'];
        if ($last === 'y') {
            array_push($forms, $stem.'ies', $stem.'ied');
        }
        if (in_array($word, $forms, true)) {
            return true;
        }

        // A typo keeps the first letter ("meetnig" ≈ "meeting"), which keeps "design" apart from "resign";
        // and one word inside the other is another form, not a typo ("arrive" isn't "arrived")
        return $word[0] === $key[0] && ! str_starts_with($word, $key) && ! str_starts_with($key, $word) && Text::nearlySame($word, $key);
    }

    /** The way-we-work topic it names ("teamwork", "punctuality"), if any */
    private function theme(string $lower): ?array
    {
        $words = Wording::words($lower);
        foreach (Intents::THEMES as $theme) {
            foreach ($theme['words'] as $phrase) {
                if ($this->findPhrase($words, explode(' ', $phrase)) !== null) {
                    return $theme;
                }
            }
        }

        return null;
    }

    private function festival(string $lower): ?array
    {
        foreach (Intents::FESTIVALS as $festival) {
            foreach ($festival['words'] as $phrase) {
                if (preg_match('/\b'.preg_quote($phrase, '/').'\b/iu', $lower)) {
                    return $festival;
                }
            }
        }

        return null;
    }

    /** "please send the report", "can you check the stock", "send me the invoice": what they are asked to do */
    private function askedAction(string $rest): ?string
    {
        $rest = trim($rest, " \t,.;:-");
        // "write a love letter", "make a notice about …": a message to write, not something to ask of someone
        if (preg_match('/^(?:please\s+|can\s+you\s+|could\s+you\s+)?(?:write|draft|compose|create|make|generate|prepare|give\s+me)\s+(?:me\s+)?(?:a|an|the|some)?\s*(?:\p{L}+\s+){0,2}?(?:letter|message|mail|email|e-mail|note|text|post|notice|announcement|reply|wish|wishes|greeting|greetings|speech|caption|description|essay|story|poem|paragraph|application|invitation|memo|statement)s?\b/iu', $rest)) {
            return null;
        }
        $verbs = implode('|', Wording::ACTION_VERBS);
        $asked = '/^(?:(?:hi|hello|dear)\b[^,]*,\s*)?(?:(?:can|could|would|will)\s+you\s+(?:please\s+|kindly\s+)?|please\s+|kindly\s+|i\s+(?:need|want|would\s+like)\s+you\s+to\s+|we\s+need\s+you\s+to\s+|need\s+you\s+to\s+|ask\s+\p{L}+\s+to\s+)(?<a>(?:'.$verbs.')\b.*)$/iu';
        if (preg_match($asked, $rest, $m)) {
            return trim($m['a']);
        }
        // An instruction: "check the stock levels"
        if (preg_match('/^(?<a>(?:'.$verbs.')\s+\S.*)$/iu', $rest, $m) && ! preg_match('/^(?:follow\s+up|help\b|let\s+me\b|update\s+on\b|call\s+off)/iu', $m['a'])) {
            return trim($m['a']);
        }

        return null;
    }

    /** "remind the team to submit timesheets" → the action; "… that the office is closed" → the statement */
    private function reminderParts(string $rest, string $text): array
    {
        $who = '(?:(?:the\s+|my\s+|our\s+|all\s+)?(?:'.self::AUDIENCE.'|\p{L}+)\s+)?';
        if (preg_match('/\bremind\w*\s+'.$who.'that\s+(?<s>.+)$/iu', $text, $m)) {
            return [null, $this->clause($m['s'])];
        }
        if (preg_match('/\bremind\w*\s+'.$who.'to\s+(?<a>.+)$/iu', $rest, $m)) {
            return [$this->trimEdges($m['a']), null];
        }

        return [null, null];
    }

    /** A topic written as a sentence ("the new machines will arrive next week"): the sentence, as a clause */
    private function statement(string $text): ?string
    {
        $who = '(?:the\s+|my\s+|our\s+|all\s+)?(?:'.self::AUDIENCE.'|\p{L}+)';
        $s = preg_replace(
            '/^(?:please\s+)?(?:(?:tell|inform|notify)\s+'.$who.'\s+(?:that\s+)?|let\s+'.$who.'\s+know\s+(?:that\s+)?|(?:write|send|make|draft)\s+(?:a\s+|an\s+)?(?:professional\s+|formal\s+|short\s+|polite\s+)?(?:message|text|note|mail|email)\s+(?:to\s+\S+\s+)?(?:saying\s+|that\s+|about\s+)?)/iu',
            '',
            $text,
        ) ?? $text;
        $words = Wording::words($s);
        if (count($words) < 3) {
            return null;
        }
        if (in_array($words[0], ['can', 'could', 'would', 'will', 'is', 'are', 'do', 'does', 'did', 'should', 'shall', 'may', 'what', 'when', 'where', 'why', 'how', 'who', 'which'], true)) {
            return null;
        }
        if (! preg_match('/\b(?:will|is|are|was|were|has|have|had|can|cannot|could|should|must|would|am|got|gets|did|does|starts?|begins?|arrives?|opens?|closes?|ends?|became|becomes|missed|forgot)\b/iu', $s)) {
            return null;
        }

        return $this->clause($s);
    }

    /** A sentence to go after "that": no full stop, and a small first letter unless it is "I" or a name */
    private function clause(string $s): string
    {
        $s = trim(rtrim(trim($s), '.!?'));
        $first = preg_split('/\s+/u', $s)[0] ?? '';
        $keep = $first === 'I' || preg_match('/^\p{Lu}{2,}$/u', $first) || $this->isPersonName($first);

        return $keep ? $s : Wording::lcfirst($s);
    }

    /* ---------------- about what ---------------- */

    private function subject(string $rest, array $hits, bool $hasAction, bool $meeting = false): ?string
    {
        if ($hasAction) {
            return null;
        }
        $s = ' '.$rest.' ';
        // Longest first, so "thank you" goes before "thank" could break it up
        usort($hits, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        foreach ($hits as $phrase) {
            $pattern = '/(?<![\p{L}\p{N}])'.implode('[\s\W]+', array_map(fn ($w) => preg_quote($w, '/'), explode(' ', $phrase))).'(?![\p{L}\p{N}])/iu';
            $s = preg_replace($pattern, ' ', $s, 1) ?? $s;
        }
        $s = preg_replace('/§\d+§/u', ' ', $s) ?? $s;
        $s = preg_replace('/\b(?:to|for|with|tell|telling|inform|informing|ask|asking)\s+(?:the\s+|my\s+|our\s+|all\s+(?:the\s+)?)?'.self::AUDIENCE.'(?=\s*$|\s+(?:about|regarding|on|that|to)\b)/iu', ' ', $s) ?? $s;
        if ($meeting) {
            // "reschedule the meeting": the meeting is what the message is about already
            $s = preg_replace('/\b(?:our\s+|the\s+|a\s+|this\s+)?(?:meeting|meetings|call|session)\b/iu', ' ', $s) ?? $s;
        }
        $s = $this->trimEdges($s);
        // A subject is a few words; a long one is cut to them
        $words = preg_split('/\s+/u', $s) ?: [];
        if (count($words) > 14) {
            $s = $this->trimEdges(implode(' ', array_slice($words, 0, 14)));
        }

        return preg_match('/\p{L}/u', $s) ? $s : null;
    }

    /** Takes the words that say nothing off both ends ("write a message about X please" → "X") */
    private function trimEdges(string $s): string
    {
        $s = preg_replace('/\s+/u', ' ', trim($s)) ?? $s;
        do {
            $before = $s;
            $s = trim($s, " \t,.;:!?-–—\"'“”‘’()");
            $s = preg_replace('/^'.self::LEAD.'(?:\s+|$)/iu', '', $s) ?? $s;
            $s = preg_replace('/(?:^|\s+)'.self::TRAIL.'$/iu', '', $s) ?? $s;
        } while ($s !== $before && $s !== '');

        return trim($s);
    }

    /** "prepare the slides", "submit timesheets": a subject that is really something to do */
    private function startsWithVerb(string $subject, string $intent): bool
    {
        $words = Wording::words($subject);
        if (! $words || ! in_array($words[0], Wording::ACTION_VERBS, true) || count($words) < 2) {
            return false;
        }

        return in_array($intent, ['request', 'assign', 'reminder'], true)
            || in_array($words[1], Wording::DETERMINERS, true)
            || in_array($words[1], self::OBJECT_WORDS, true);
    }

    /** "send report" → "send the report" (for the things people usually ask for) */
    private function objectArticle(string $action): string
    {
        $parts = preg_split('/\s+/u', $action);
        if (count($parts) < 2) {
            return $action;
        }
        $next = mb_strtolower($parts[1]);
        if (in_array($next, ['me', 'us', 'him', 'her', 'them'], true) && isset($parts[2])) {
            // "send me report" → "send me the report"
            $after = mb_strtolower($parts[2]);
            if (in_array($after, self::OBJECT_WORDS, true) || in_array(rtrim($after, 's'), self::OBJECT_WORDS, true)) {
                array_splice($parts, 2, 0, 'the');
            }

            return implode(' ', $parts);
        }
        if (in_array($next, self::OBJECT_WORDS, true) || in_array(rtrim($next, 's'), self::OBJECT_WORDS, true)) {
            array_splice($parts, 1, 0, 'the');
        }

        return implode(' ', $parts);
    }

    /** "the new collection", "your help", "invoice 1234", "missing the meeting" */
    private function withArticle(string $s, string $intent, bool $third): string
    {
        $words = preg_split('/\s+/u', trim($s));
        $first = $words[0];
        $lower = mb_strtolower($first);

        // A capital only because the topic starts with it
        if ($first === $this->firstWord && preg_match('/^\p{Lu}\p{Ll}*$/u', $first) && ! $this->isPersonName($first)) {
            $s = Wording::lcfirst($s);
            $first = Wording::lcfirst($first);
        }

        if (in_array($intent, ['thanks', 'congrats'], true)) {
            foreach (Intents::PERSONAL_NOUNS as $noun) {
                if (preg_match('/^'.preg_quote($noun, '/').'\b/iu', $s)) {
                    return ($third ? 'their ' : 'your ').$s;
                }
            }
        }
        if ($intent === 'holiday_notice' || (count($words) === 1 && in_array($intent, ['training', 'awareness'], true))) {
            // "closed for maintenance", "a training session on safety"
            return $s;
        }
        // "project Phoenix" → "Project Phoenix": a name, with no "the"
        if (count($words) >= 2 && preg_match('/^\p{Lu}/u', $words[1]) && in_array($lower, ['project', 'campaign', 'client', 'brand', 'store', 'shop', 'collection', 'branch', 'operation', 'team'], true)) {
            return Wording::ucfirst($s);
        }

        $noArticle = in_array($lower, Wording::DETERMINERS, true)
            || preg_match('/[\d#]/u', $first)
            || (isset($words[1]) && preg_match('/^[#\d]/u', $words[1]))
            || preg_match('/[\'’]s$/u', $first)
            || (str_ends_with($lower, 'ing') && mb_strlen($lower) > 5 && ! in_array($lower, Wording::ING_NOUNS, true))
            || $this->isPersonName($first)
            || (count($words) === 1 && preg_match('/^\p{Lu}/u', $first) && $first !== $this->firstWord)
            || preg_match('/^\p{Lu}{2,}$/u', $first) && count($words) === 1;

        return $noArticle ? $s : 'the '.$s;
    }

    private function isPersonName(string $word): bool
    {
        $w = mb_strtolower(preg_replace('/[\'’]s$/u', '', $word));
        foreach ($this->ctx->people as $first) {
            if (mb_strtolower($first) === $w) {
                return true;
            }
        }

        return false;
    }

    /* ---------------- the details, ready for the sentences ---------------- */

    private function slots(string $intent, array $when, array $reason, array $person, ?string $subject, ?string $action, ?string $statement, bool $urgent, ?array $theme, ?array $festival, array $hits, int $variant, bool $third): array
    {
        $ctx = $this->ctx;
        $s = [
            'name' => $ctx->group ? null : $ctx->recipient,
            'addressee' => $ctx->group ? 'everyone' : $ctx->recipient,
            'you' => $ctx->group ? 'everyone' : 'you',
            'you_all' => $ctx->group ? 'all of you' : 'you',
            'sender' => $ctx->sender,
            'department_team' => $ctx->department ? (preg_match('/\bteam$/iu', $ctx->department) ? $ctx->department : $ctx->department.' team') : null,
            'person' => $person['name'],
            'subject' => $subject,
            'action' => $action,
            'statement' => $statement,
            'because' => $reason['phrase'],
            'illness' => $intent === 'sick_leave' ? $reason['illness'] : null,
            'when' => $when['when'],
            'when_np' => $when['when_np'],
            'time' => $when['time'],
            'time_np' => $when['time_np'],
            'deadline' => $when['deadline'],
            'duration' => $when['duration'],
            'span' => $when['span'],
            'delay_by' => $when['delay_by'],
            'today' => $when['today'] ? 'yes' : null,
        ];

        // "running late this morning": the part of the day says when
        if ($intent === 'late' && $when['time_period']) {
            $s['when'] = trim(($s['when'] ?? '').' '.$s['time']);
            $s['time'] = null;
        }
        // A leave of several days from one date starts then
        if (in_array($intent, self::AWAY, true)) {
            if ($s['duration'] === null && $when['days'] !== null && $when['days'] > 1 && $when['end'] !== null) {
                $s['duration'] = 'for '.Wording::number($when['days']).' days';
            }
            if (($when['days'] ?? 0) > 1 && $when['when'] !== null && ! preg_match('/^(?:from|until|starting)\b/', $when['when'])) {
                $s['when'] = 'starting '.$when['when_np'];
            }
        }
        // By when: a deadline, or the date given
        if (in_array($intent, self::USES_DEADLINE, true)) {
            if ($s['deadline'] === null && in_array($when['time_pre'], ['by', 'before'], true)) {
                $s['deadline'] = $s['time'];
                $s['time'] = null;
            } elseif ($s['deadline'] !== null && $s['time'] !== null && ! $when['time_period'] && in_array($when['time_pre'], [null, 'at'], true)) {
                $s['deadline'] .= ' at '.$s['time_np'];
                $s['time'] = null;
            }
            if ($s['deadline'] === null && $urgent) {
                $s['deadline'] = 'as soon as possible';
            }
        }
        // When something is due: the deadline, or for reminders and delays the date given ("due friday")
        $dateIsDue = in_array($intent, ['reminder', 'delay', 'extension', 'payment', 'status_update'], true);
        $s['due'] = $s['deadline'] ?? ($dateIsDue ? ($when['until'] && $when['when_np'] ? 'by '.$when['when_np'] : $s['when']) : null);
        $s['due_np'] = $when['deadline_np'] ?? ($dateIsDue ? $when['when_np'] : null);
        if ($s['due_np'] === null && $s['deadline'] === 'as soon as possible') {
            $s['due_np'] = null;
        }

        // When and what time together: "tomorrow (Monday, 23 November) at 3:00 PM"
        $s['at'] = trim(($s['when'] ?? '').' '.($s['time'] ?? '')) ?: null;
        $s['at_np'] = trim(($s['when_np'] ?? '').' '.($s['time'] ?? '')) ?: null;
        if ($s['when_np'] === null && $s['time'] !== null) {
            $s['at_np'] = $when['time_period'] ? $s['time'] : $s['time_np'];
        }

        if ($intent === 'welcome') {
            $s['team'] = $subject ?? 'the team';
            $s['subject'] = null;
        }
        if ($intent === 'handover') {
            $s['handover_to'] = $person['name'] ?? ($ctx->group ? null : 'you');
        }
        if ($intent === 'issue' && $subject !== null) {
            foreach (self::PROBLEMS as $word => $forms) {
                foreach ($hits as $hit) {
                    if ($this->sameWord($hit, $word) || $hit === $word) {
                        $s['problem'] = $forms[Wording::isPlural($subject) ? 1 : 0];
                        break 2;
                    }
                }
            }
        }
        if ($intent === 'introduction' && $subject !== null) {
            // "introduce Sarah our new designer" → "Sarah, our new designer"
            $s['subject'] = preg_replace('/^the\s+/u', 'our ', $subject);
        }
        if ($intent === 'awareness' && $theme) {
            $s['subject'] = $theme['title'];
            $s['point1'] = $theme['points'][0];
            $s['point2'] = $theme['points'][1];
            $s['action_line'] = $theme['action'];
        }
        if ($intent === 'festival_greeting') {
            $festival ??= Intents::FESTIVALS['holidays'];
            $s['wish_open'] = $festival['wish'];
            $s['wish_line'] = $festival['lines'][$variant % count($festival['lines'])];
        }
        if ($intent === 'holiday_notice') {
            $s['festival_name'] = $festival && $festival['name'] !== 'holidays' ? $festival['name'] : null;
            $s['occasion'] = $s['festival_name'] ? 'the '.$s['festival_name'].' holiday' : $subject;
            $s['subject'] = null;
        }

        return array_filter($s, fn ($v) => $v !== null && $v !== '');
    }

    /** @return list<string> what was understood, shown as small labels under the text */
    private function understood(string $intent, array $slots, array $reason, ?string $person): array
    {
        $out = [Templates::label($intent)];
        if (isset($slots['when'])) {
            $out[] = Wording::ucfirst($slots['when_np'] ?? $slots['when']);
        }
        if (isset($slots['time'])) {
            $out[] = Wording::ucfirst($slots['time_np'] ?? $slots['time']);
        }
        if (isset($slots['duration'])) {
            $out[] = Wording::ucfirst(preg_replace('/^for\s+/', '', $slots['duration']));
        }
        if (isset($slots['deadline'])) {
            $out[] = Wording::ucfirst($slots['deadline']);
        }
        if ($reason['label'] !== null && (isset($slots['because']) || isset($slots['illness']))) {
            $out[] = 'Reason: '.$reason['label'];
        }
        if ($person !== null) {
            $out[] = $person;
        }
        if (isset($slots['action'])) {
            $out[] = 'Ask: '.$slots['action'];
        } elseif (isset($slots['subject']) && $intent !== 'awareness') {
            $out[] = 'About: '.$slots['subject'];
        } elseif (isset($slots['occasion'])) {
            $out[] = 'For: '.$slots['occasion'];
        } elseif ($intent === 'awareness' && isset($slots['subject'])) {
            $out[] = 'Theme: '.$slots['subject'];
        }

        return array_values(array_unique($out));
    }
}
