<?php

namespace App\Services\Writing;

/**
 * English helpers for Chat → Intelligence (ProfessionalWriter): the short forms people type, contractions,
 * numbers, articles, "-ing" forms and tidy sentences. Plain rules inside the app, no outside service.
 */
final class Wording
{
    /** Short forms and slips people type → the words they mean (topics and drafts alike) */
    public const SHORT_FORMS = [
        'tmrw' => 'tomorrow', 'tmr' => 'tomorrow', 'tmrow' => 'tomorrow', 'tmw' => 'tomorrow', 'tomorow' => 'tomorrow',
        'tommorow' => 'tomorrow', 'tommorrow' => 'tomorrow', 'tomorrw' => 'tomorrow', 'tomarrow' => 'tomorrow',
        'tomorro' => 'tomorrow', '2moro' => 'tomorrow', '2mrw' => 'tomorrow', '2morrow' => 'tomorrow',
        'tdy' => 'today', '2day' => 'today', 'tody' => 'today', 'yday' => 'yesterday', 'yesterdy' => 'yesterday',
        'mtg' => 'meeting', 'meetng' => 'meeting', 'meating' => 'meeting', 'meetting' => 'meeting', 'meting' => 'meeting',
        'pls' => 'please', 'plz' => 'please', 'plss' => 'please', 'plzz' => 'please', 'plez' => 'please', 'pleae' => 'please',
        'plse' => 'please', 'u' => 'you', 'ur' => 'your', 'urs' => 'yours', 'abt' => 'about', 'regd' => 'regarding',
        'msg' => 'message', 'msgs' => 'messages', 'info' => 'information', 'pic' => 'picture', 'pics' => 'pictures',
        'wfh' => 'work from home', 'ooo' => 'out of office', 'eod' => 'end of day', 'eow' => 'end of week',
        'eom' => 'end of month', 'cob' => 'close of business', 'asap' => 'as soon as possible', 'b4' => 'before',
        'thx' => 'thanks', 'thnx' => 'thanks', 'thanx' => 'thanks', 'tnx' => 'thanks', 'thnks' => 'thanks', 'tks' => 'thanks',
        'ty' => 'thank you', 'tysm' => 'thank you so much', 'bday' => 'birthday', 'bdy' => 'birthday', 'hbd' => 'happy birthday',
        'congrats' => 'congratulations', 'congo' => 'congratulations', 'congratz' => 'congratulations',
        'congratulation' => 'congratulations', 'congrates' => 'congratulations', 'congratulatons' => 'congratulations',
        'mgr' => 'manager', 'dept' => 'department', 'approx' => 'approximately', 'qty' => 'quantity', 'hrs' => 'hours',
        'mins' => 'minutes', 'wk' => 'week', 'wks' => 'weeks', 'yr' => 'year', 'yrs' => 'years',
        'bcz' => 'because', 'bcoz' => 'because', 'bcos' => 'because', 'coz' => 'because', 'cuz' => 'because', 'becoz' => 'because',
        'becuase' => 'because', 'becasue' => 'because', 'beacuse' => 'because', 'bcuz' => 'because',
        'schedual' => 'schedule', 'shedule' => 'schedule', 'scedule' => 'schedule', 'reschedual' => 'reschedule',
        'recieve' => 'receive', 'recieved' => 'received', 'receved' => 'received', 'appologize' => 'apologize',
        'appologise' => 'apologise', 'appologies' => 'apologies', 'absense' => 'absence', 'absance' => 'absence',
        'holyday' => 'holiday', 'hoilday' => 'holiday', 'vaccation' => 'vacation', 'vacaton' => 'vacation',
        'wanna' => 'want to', 'gonna' => 'going to', 'gotta' => 'have to', 'lemme' => 'let me', 'gimme' => 'give me',
        'dunno' => 'do not know', 'reqest' => 'request', 'requst' => 'request', 'reqeust' => 'request',
        'informaton' => 'information', 'availabe' => 'available', 'definately' => 'definitely', 'untill' => 'until',
        'adress' => 'address', 'accomodate' => 'accommodate', 'occured' => 'occurred', 'seperate' => 'separate',
        'wich' => 'which', 'beleive' => 'believe', 'calender' => 'calendar', 'neccessary' => 'necessary',
        'necesary' => 'necessary', 'sucess' => 'success', 'succesful' => 'successful', 'successfull' => 'successful',
        'immediatly' => 'immediately', 'recomend' => 'recommend', 'occassion' => 'occasion', 'payed' => 'paid',
        'shiped' => 'shipped', 'dispached' => 'dispatched', 'quatation' => 'quotation', 'qoutation' => 'quotation',
        'quotaion' => 'quotation', 'invoce' => 'invoice', 'paymnt' => 'payment', 'approvel' => 'approval',
        'aproval' => 'approval', 'aprove' => 'approve', 'teh' => 'the', 'wiht' => 'with', 'thier' => 'their',
        'recieving' => 'receiving', 'togather' => 'together', 'responce' => 'response', 'reponse' => 'response',
        'tommorows' => "tomorrow's", 'emergancy' => 'emergency',
        'emergeny' => 'emergency', 'docter' => 'doctor', 'feaver' => 'fever', 'fevar' => 'fever', 'i' => 'I',
    ];

    /** Contractions typed without their apostrophe (when polishing a draft) */
    public const APOSTROPHES = [
        'im' => "I'm", 'ive' => "I've", 'dont' => "don't", 'cant' => "can't", 'didnt' => "didn't", 'doesnt' => "doesn't",
        'isnt' => "isn't", 'arent' => "aren't", 'wasnt' => "wasn't", 'werent' => "weren't", 'havent' => "haven't",
        'hasnt' => "hasn't", 'couldnt' => "couldn't", 'shouldnt' => "shouldn't", 'wouldnt' => "wouldn't", 'wont' => "won't",
        'youre' => "you're", 'theyre' => "they're", 'thats' => "that's", 'whats' => "what's", 'theres' => "there's",
        'youll' => "you'll", 'theyll' => "they'll", 'aint' => "isn't", 'yall' => 'everyone',
    ];

    /** Topic-only: what people usually mean in a topic, though the word is fine in a finished message */
    public const TOPIC_FORMS = [
        'remainder' => 'reminder', 'remaind' => 'remind', 'reminde' => 'remind', 'yest' => 'yesterday', 'reg' => 'regarding',
        're' => 'regarding', 'abt' => 'about', 'tom' => 'tomorrow', 'w/' => 'with', 'mgmt' => 'management',
    ];

    /** Common Bangla and Banglish (Bangla in English letters) topic words → English, so "আগামীকাল ছুটি" or "kal chuti" works */
    public const BANGLA = [
        'আগামীকাল' => 'tomorrow', 'আগামী কাল' => 'tomorrow', 'কাল' => 'tomorrow', 'আজকে' => 'today', 'আজ' => 'today',
        'গতকাল' => 'yesterday', 'পরশু' => 'the day after tomorrow', 'ছুটি' => 'leave', 'অসুস্থ' => 'sick', 'জ্বর' => 'fever',
        'দেরি' => 'late', 'দেরী' => 'late', 'মিটিং' => 'meeting', 'সভা' => 'meeting', 'ধন্যবাদ' => 'thank you',
        'অভিনন্দন' => 'congratulations', 'শুভ জন্মদিন' => 'happy birthday', 'জন্মদিন' => 'birthday', 'ঈদ মোবারক' => 'eid mubarak',
        'ঈদ' => 'eid', 'রিপোর্ট' => 'report', 'পাঠিয়ে দিন' => 'please send', 'পাঠান' => 'please send', 'পাঠাও' => 'please send',
        'দুঃখিত' => 'sorry', 'স্বাগতম' => 'welcome', 'অফিস বন্ধ' => 'office closed', 'বাসা থেকে কাজ' => 'work from home',
        'পেমেন্ট' => 'payment', 'ইনভয়েস' => 'invoice', 'অর্ডার' => 'order', 'ডেলিভারি' => 'delivery', 'সমস্যা' => 'problem',
        'আসতে পারব না' => 'cannot come', 'আসব না' => 'cannot come', 'দিন' => 'days', 'দিনের' => 'days', 'সকাল' => 'morning',
        'বিকাল' => 'afternoon', 'বিকেল' => 'afternoon', 'সন্ধ্যা' => 'evening', 'সোমবার' => 'monday', 'মঙ্গলবার' => 'tuesday',
        'বুধবার' => 'wednesday', 'বৃহস্পতিবার' => 'thursday', 'শুক্রবার' => 'friday', 'শনিবার' => 'saturday', 'রবিবার' => 'sunday',
        'জরুরি' => 'urgent', 'জরুরী' => 'urgent', 'আপডেট' => 'update', 'প্রজেক্ট' => 'project', 'কাজ' => 'work',
        'আমি' => 'I', 'আমার' => 'my', 'অফিসে' => 'to the office', 'অফিস' => 'office', 'লাগবে' => 'need', 'দরকার' => 'need',
        'kal' => 'tomorrow', 'lagbe' => 'need', 'dorkar' => 'need',
        'agamikal' => 'tomorrow', 'ajke' => 'today', 'aaj' => 'today', 'gotokal' => 'yesterday', 'chuti' => 'leave',
        'chhuti' => 'leave', 'osustho' => 'sick', 'oshustho' => 'sick', 'deri' => 'late', 'dhonnobad' => 'thank you',
        'dhonyobad' => 'thank you', 'ovinondon' => 'congratulations', 'abhinandan' => 'congratulations',
        'shuvo jonmodin' => 'happy birthday', 'subho jonmodin' => 'happy birthday', 'jonmodin' => 'birthday',
        'pathiye den' => 'please send', 'pathan' => 'please send', 'pathao' => 'please send', 'dukkhito' => 'sorry',
        'shagotom' => 'welcome', 'ashte parbo na' => 'cannot come', 'aste parbo na' => 'cannot come', 'asbo na' => 'cannot come',
        'ashbo na' => 'cannot come', 'office bondho' => 'office closed', 'basha theke kaj' => 'work from home',
        'bashay theke kaj' => 'work from home', 'shomossha' => 'problem', 'somossa' => 'problem', 'shokal' => 'morning',
        'bikal' => 'afternoon', 'bikel' => 'afternoon', 'shondha' => 'evening',
    ];

    /** Verbs a request or an instruction starts with ("send the report", "please check the stock") */
    public const ACTION_VERBS = [
        'add', 'arrange', 'attend', 'book', 'bring', 'buy', 'call', 'change', 'check', 'clean', 'collect', 'come',
        'complete', 'confirm', 'contact', 'correct', 'create', 'deliver', 'design', 'do', 'download', 'draft', 'edit',
        'email', 'finalise', 'finalize', 'find', 'finish', 'fix', 'follow', 'forward', 'give', 'help', 'inform', 'join',
        'keep', 'let', 'look', 'mail', 'make', 'order', 'organise', 'organize', 'pack', 'pay', 'pick', 'post', 'prepare',
        'print', 'process', 'provide', 'purchase', 'put', 'reply', 'report', 'resend', 'respond', 'return', 'review',
        'revise', 'run', 'schedule', 'send', 'set', 'share', 'ship', 'sign', 'start', 'submit', 'take', 'talk', 'tell',
        'test', 'transfer', 'update', 'upload', 'verify', 'visit', 'write',
    ];

    /** Words that already start a noun phrase, so no "the" goes before them */
    public const DETERMINERS = [
        'the', 'a', 'an', 'my', 'our', 'your', 'his', 'her', 'their', 'its', 'this', 'that', 'these', 'those', 'each',
        'every', 'all', 'some', 'any', 'no', 'both', 'another', 'other', 'it', 'them', 'him', 'me', 'us', 'you', 'everyone',
        'everything', 'anything', 'something', 'nothing', 'what', 'how', 'why', 'when', 'where', 'whether', 'who',
        'today', 'tomorrow', 'yesterday', 'tonight', 'last', 'next', 'several', 'many', 'much', 'more', 'most', 'few',
        'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten',
    ];

    /** "-ing" words that are things (the meeting, the shipping cost), so they still take "the" */
    public const ING_NOUNS = [
        'meeting', 'building', 'wedding', 'morning', 'evening', 'clothing', 'marketing', 'shipping', 'packaging', 'pricing',
        'training', 'booking', 'listing', 'posting', 'setting', 'settings', 'painting', 'printing', 'offering', 'opening',
        'ending', 'beginning', 'branding', 'budgeting', 'costing', 'sourcing', 'stitching', 'washing', 'dyeing', 'finishing',
        'sampling', 'billing', 'accounting', 'planning', 'hiring', 'onboarding', 'recruiting', 'banking', 'parking',
        'warning', 'filing', 'staffing', 'ranking', 'rating', 'reading', 'recording', 'heading', 'timing', 'funding',
        'spending', 'engineering', 'programming', 'testing', 'tracking', 'editing', 'manufacturing', 'ordering',
        'processing', 'purchasing', 'reporting', 'scheduling', 'shopping', 'invoicing', 'labelling', 'labeling', 'picking',
        'packing', 'cutting', 'sewing', 'knitting', 'dispatching', 'housekeeping', 'catering', 'lighting', 'flooring',
        'networking', 'hosting', 'something', 'nothing', 'everything', 'anything', 'thing', 'king', 'ring', 'spring',
        'string', 'swing', 'ceiling', 'during', 'evening', 'gathering', 'briefing', 'outing', 'fitting', 'lining',
        'interlining', 'stuffing', 'trimming', 'trimmings', 'embroidery', 'learning', 'understanding', 'feeling',
        'saving', 'savings', 'earning', 'earnings', 'handling', 'drawing', 'clearing', 'boarding', 'casting', 'coating',
        'servicing', 'leasing', 'wiring', 'plumbing', 'roofing', 'warehousing', 'proofing', 'mapping', 'routing',
    ];

    /** Verbs whose last letter doubles before "-ing" (plan → planning) */
    private const DOUBLES = [
        'plan', 'stop', 'ship', 'set', 'put', 'get', 'run', 'cut', 'sit', 'begin', 'chat', 'drop', 'shop', 'swim',
        'admit', 'commit', 'submit', 'refer', 'prefer', 'permit', 'forget', 'regret', 'upset', 'map', 'tap', 'tag',
        'log', 'jog', 'skip', 'slip', 'plug', 'fit', 'hit', 'let', 'win', 'travel', 'cancel', 'label', 'model', 'signal',
        'control', 'patrol', 'occur', 'transfer', 'equip', 'wrap', 'step', 'grab', 'scan', 'pin', 'dig',
    ];

    private const NUMBER_WORDS = [
        1 => 'one', 2 => 'two', 3 => 'three', 4 => 'four', 5 => 'five', 6 => 'six', 7 => 'seven', 8 => 'eight',
        9 => 'nine', 10 => 'ten', 11 => 'eleven', 12 => 'twelve',
    ];

    /**
     * Replaces whole words from a map (longest first, so "thank you so much" beats "thank you"), keeping a
     * capital first letter. $count gets how many words were replaced. Words inside links and emails stay.
     */
    public static function replaceWords(string $text, array $map, ?int &$count = null): string
    {
        $count = 0;
        if (! $map) {
            return $text;
        }
        $keys = array_keys($map);
        usort($keys, fn ($a, $b) => strlen((string) $b) <=> strlen((string) $a));
        $alternatives = implode('|', array_map(fn ($k) => preg_quote((string) $k, '/'), $keys));
        // \p{M}: Bangla vowel signs are marks, and belong to the word they are in
        $pattern = '/(?<![\p{L}\p{M}\p{N}\'’@\/._-])('.$alternatives.')(?![\p{L}\p{M}\p{N}\'’@\/_-])/iu';

        $lower = [];
        foreach ($map as $key => $value) {
            $lower[mb_strtolower((string) $key)] = $value;
        }

        return preg_replace_callback($pattern, function (array $m) use ($lower, &$count) {
            $to = $lower[mb_strtolower($m[1])] ?? null;
            if ($to === null || $to === $m[1]) {
                return $m[1];
            }
            $count++;
            if ($to !== '' && preg_match('/^\p{Lu}/u', $m[1]) && mb_strlen($m[1]) > 1 && ! preg_match('/^\p{Lu}/u', $to)) {
                $to = self::ucfirst($to);
            }

            return $to;
        }, $text) ?? $text;
    }

    /** "can't" → "cannot", "I'm" → "I am", "won't" → "will not", "it's" → "it is" (a capital stays a capital) */
    public static function expandContractions(string $text): string
    {
        $rules = [
            '/\b(c)an[\'’]t\b/iu' => '$1annot',
            '/\b(w)on[\'’]t\b/iu' => '$1ill not',
            '/\b(s)han[\'’]t\b/iu' => '$1hall not',
            '/\b(a)in[\'’]t\b/iu' => '$1re not',
            '/\b(\w+)n[\'’]t\b/iu' => '$1 not',
            '/\b(I)[\'’]m\b/iu' => 'I am',
            '/\b(\w+)[\'’]re\b/iu' => '$1 are',
            '/\b(\w+)[\'’]ll\b/iu' => '$1 will',
            '/\b(I|you|we|they|who)[\'’]ve\b/iu' => '$1 have',
            '/\b(I|you|we|they|he|she|who)[\'’]d\b/iu' => '$1 would',
            '/\b(l)et[\'’]s\b/iu' => '$1et us',
            '/\b(it|that|there|what|here|who|where|how|he|she)[\'’]s\b/iu' => '$1 is',
        ];

        return preg_replace(array_keys($rules), array_values($rules), $text) ?? $text;
    }

    /** The everyday contractions, for a friendly tone ("I am" → "I'm", "do not" → "don't") */
    public static function contract(string $text): string
    {
        $pairs = [
            'I am' => "I'm", 'I will' => "I'll", 'I would' => "I'd", 'you are' => "you're", 'we are' => "we're",
            'they are' => "they're", 'we will' => "we'll", 'you will' => "you'll", 'it will' => "it'll",
            'do not' => "don't", 'does not' => "doesn't", 'did not' => "didn't", 'is not' => "isn't", 'are not' => "aren't",
            'was not' => "wasn't", 'cannot' => "can't", 'will not' => "won't", 'would not' => "wouldn't",
            'could not' => "couldn't", 'should not' => "shouldn't", 'have not' => "haven't", 'has not' => "hasn't",
            'let us' => "let's", 'there is' => "there's", 'here is' => "here's", 'that is' => "that's", 'it is' => "it's",
            'what is' => "what's",
        ];
        foreach ($pairs as $long => $short) {
            // Not at the end of a sentence ("Yes, it is."), where the long form is the natural one
            $text = preg_replace_callback(
                '/\b'.str_replace(' ', '\s+', preg_quote($long, '/')).'\b(?=\s+[\p{L}\p{N}(])/u'.($long === 'I am' || str_starts_with($long, 'I ') ? '' : 'i'),
                function (array $m) use ($short) {
                    return preg_match('/^\p{Lu}/u', $m[0]) ? self::ucfirst($short) : $short;
                },
                $text,
            ) ?? $text;
        }

        return $text;
    }

    /** 2 → "two" (up to twelve), larger numbers stay digits */
    public static function number(float|int $n): string
    {
        if ((float) $n === (float) (int) $n && isset(self::NUMBER_WORDS[(int) $n])) {
            return self::NUMBER_WORDS[(int) $n];
        }

        return rtrim(rtrim(number_format((float) $n, 1, '.', ''), '0'), '.');
    }

    /** "make" → "making", "plan" → "planning", "tie" → "tying" */
    public static function gerund(string $verb): string
    {
        $v = mb_strtolower($verb);
        if (in_array($v, self::DOUBLES, true)) {
            return $v.substr($v, -1).'ing';
        }
        if (str_ends_with($v, 'ie')) {
            return substr($v, 0, -2).'ying';
        }
        if (str_ends_with($v, 'e') && ! preg_match('/(?:ee|ye|oe)$/', $v) && $v !== 'be') {
            return substr($v, 0, -1).'ing';
        }

        return $v.'ing';
    }

    public static function ucfirst(string $s): string
    {
        return $s === '' ? $s : mb_strtoupper(mb_substr($s, 0, 1)).mb_substr($s, 1);
    }

    public static function lcfirst(string $s): string
    {
        return $s === '' ? $s : mb_strtolower(mb_substr($s, 0, 1)).mb_substr($s, 1);
    }

    /** @return list<string> */
    public static function words(string $text): array
    {
        return preg_split('/[^\p{L}\p{N}\'’]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /** A word that names more than one ("items", "boxes"), roughly: for "is" or "are" after it */
    public static function isPlural(string $phrase): bool
    {
        // The head of "the items in order 1234" is "items": the last word before of / in / for / from / with / on
        $head = preg_split('/\s+(?:of|in|for|from|with|on|at|to|by)\s+/iu', trim($phrase))[0] ?? $phrase;
        $words = self::words($head);
        $last = end($words) ?: '';

        return in_array($last, ['people', 'staff', 'goods', 'clothes', 'children', 'men', 'women', 'samples', 'they', 'we'], true)
            || (strlen($last) > 3 && str_ends_with($last, 's') && ! preg_match('/(?:ss|us|is|ics|news|status|series)$/', $last));
    }

    /** A sentence with a full stop, unless it already ends with one (or ? ! :) */
    public static function ensureEnd(string $sentence, string $mark = '.'): string
    {
        $sentence = rtrim($sentence);
        if ($sentence === '' || preg_match('/[.!?:…]["\')\]]?$|\p{So}$/u', $sentence)) {
            return $sentence;
        }

        return rtrim($sentence, ',;').$mark;
    }

    /**
     * Spaces and capitals put right, line by line: one space between words, none before a comma or full stop, one
     * after; every sentence starts with a capital letter.
     */
    public static function tidy(string $text): string
    {
        $lines = preg_split('/\R/u', $text) ?: [];
        $lines = array_map(function (string $line) {
            $line = preg_replace('/[ \t\x{00A0}]+/u', ' ', trim($line));
            $line = preg_replace('/\s+([,.!?;:)])/u', '$1', $line);
            $line = preg_replace('/([(])\s+/u', '$1', $line);
            $line = preg_replace('/([,;])(?=[\p{L}])/u', '$1 ', $line);
            $line = preg_replace('/([.!?])(?=\p{Lu}\p{Ll})/u', '$1 ', $line);
            $line = preg_replace('/,{2,}/u', ',', $line);
            $line = preg_replace('/(?<!\.)\.\.(?!\.)/u', '.', $line);
            $line = preg_replace('/[.,]([!?])/u', '$1', $line);
            $line = preg_replace('/([!?])\./u', '$1', $line);
            // A capital after each sentence's end, and at the start of the line
            $line = preg_replace_callback('/(^|[.!?]\s+)(\p{Ll})/u', fn ($m) => $m[1].mb_strtoupper($m[2]), $line);

            return $line;
        }, $lines);

        return trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)));
    }
}
