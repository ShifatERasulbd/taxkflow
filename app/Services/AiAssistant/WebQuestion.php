<?php

namespace App\Services\AiAssistant;

/**
 * What a general question asks, read by rules before anything is searched (WebResearch):
 *  - kind: acronym ("full meaning of HTM", "what does NASA stand for"), person ("who is …"), definition ("what is …",
 *    "meaning of …") or general
 *  - subject: the thing asked about ("HTM"): what is searched for
 *  - abbreviations: the subject's abbreviations as written. A page must name one of them, exactly ("HTM" is not
 *    "HTML", nor "HTMS"), to be about it.
 *  - terms: the subject's other words. A page must mention at least half of them.
 *  - keywords: every word in the question that carries meaning, for how much of the question a page covers
 *  - latin: written in the Latin alphabet. Other questions are put into English search words by the local model first.
 *  - about_assistant: asks about the assistant itself ("who are you?", "তুমি কে?"). Never searched.
 */
final class WebQuestion
{
    public const ACRONYM = 'acronym';

    public const PERSON = 'person';

    public const DEFINITION = 'definition';

    public const GENERAL = 'general';

    public const KINDS = [self::ACRONYM, self::PERSON, self::DEFINITION, self::GENERAL];

    private const THING = '(?<x>[\p{L}\d][\p{L}\d.&\/-]{0,14})';

    /** "full meaning of HTM", "abbreviation of UN", "what does NASA stand for", "HTM full form" */
    private const ACRONYM_PATTERNS = [
        '/\bfull\s*(?:meaning|form|name)s?\s+(?:of\s+)?(?:the\s+)?'.self::THING.'/iu',
        '/\b(?:abbreviation|acronym|expansion|initialism)\s+(?:of|for)\s+(?:the\s+)?'.self::THING.'/iu',
        '/\bwhat\s+(?:does|do|did|is)\s+(?:the\s+)?'.self::THING.'\s+(?:stands?|stood)\s+for\b/iu',
        '/'.self::THING.'\s+(?:full\s*(?:form|meaning|name)|stands?\s+for)\b/iu',
    ];

    /** How a question starts, which the search doesn't need: "please tell me what is the", "who was", "define" */
    private const LEAD = '/^\s*(?:(?:hi|hello|hey)\b[,!.\s]*)?(?:please\s+)?(?:(?:can|could|would|will)\s+(?:you|u)\s+)?(?:please\s+)?(?:(?:tell|explain\s+to|show)\s+me\s+)?(?:do\s+(?:you|u)\s+know\s+|i\s+(?:want|would\s+like|wanna)\s+to\s+know\s+)?(?:(?:what|who|whom|where|when|which)(?:\'s|’s|\s+(?:is|are|was|were|does|do|did))\s+(?:the\s+|a\s+|an\s+)?|(?:something\s+)?about\s+|define\s+|explain\s+|describe\s+|(?:the\s+)?(?:meaning|definition|history|origin)\s+of\s+(?:the\s+|a\s+|an\s+)?)/iu';

    /** How a question ends, which the search doesn't need either: "… mean?", "… please" */
    private const TAIL = '/\s*(?:\b(?:means?|meaning|please|exactly|actually)\b|[?.!।,;:]+)\s*$/iu';

    /** "hi, can you please tell me", "do you know": said before the question itself */
    private const COURTESY = '/^\s*(?:(?:hi|hello|hey)\b[,!.\s]*)?(?:please\s+)?(?:(?:can|could|would|will)\s+(?:you|u)\s+)?(?:please\s+)?(?:tell\s+me\s+(?=what|who|where|when|which|how)|do\s+(?:you|u)\s+know\s+|i\s+(?:want|would\s+like|wanna)\s+to\s+know\s+)?/iu';

    private const PERSON_LEAD = '/^\s*(?:.*?\b)?who\s+(?:is|was|are|were)\b/iu';

    private const DEFINITION_LEAD = '/^\s*(?:(?:please\s+)?(?:(?:can|could|would)\s+(?:you|u)\s+)?(?:tell\s+me\s+)?(?:what\s+(?:is|are|was|were)|what\'s|what’s|define|explain|describe|meaning\s+of|definition\s+of|tell\s+me\s+(?:something\s+)?about)\b|what\s+does\s+.+\s+mean\b)/iu';

    /** Asks about the assistant itself: "who are you", "what is your name", "are you a bot", "তুমি কে?" */
    private const ABOUT_ASSISTANT = '/\b(?:who|what)\s+(?:are|r)\s+(?:you|u)\b|\byour\s+(?:name|purpose|job|creator|owner|model|age)\b|\bwho\s+(?:made|created|built|developed|trained|owns)\s+(?:you|u)\b|\bare\s+(?:you|u)\s+(?:an?\s+)?(?:ai|bot|chatbot|human|robot|real|person|machine)\b|\bwhat\s+can\s+(?:you|u)\s+do\b|\bintroduce\s+yourself\b/iu';

    private const ABOUT_ASSISTANT_BN = '/^\s*(?:তুমি|আপনি|তুই)\s+(?:কে|কী|কি)\s*[?।!.]*\s*$|(?:তোমার|আপনার|তোর)\s+নাম|(?:তোমাকে|আপনাকে)\s+কে\s+(?:বানিয়েছে|বানিয়েছে|তৈরি)|(?:তুমি|আপনি)\s+কি\s+(?:এআই|রোবট|মানুষ|বট)/u';

    /** Words that carry no meaning of their own in a question */
    private const STOP = [
        'what', 'who', 'whom', 'whose', 'where', 'when', 'which', 'why', 'how', 'the', 'and', 'for', 'with', 'this', 'that',
        'these', 'those', 'your', 'you', 'are', 'was', 'were', 'is', 'does', 'did', 'can', 'could', 'would', 'should',
        'please', 'about', 'into', 'have', 'has', 'had', 'there', 'their', 'them', 'they', 'its', 'tell', 'let', 'get',
        'any', 'some', 'want', 'need', 'know', 'full', 'meaning', 'means', 'mean', 'form', 'stand', 'stands', 'define',
        'definition', 'explain', 'describe', 'abbreviation', 'acronym', 'expansion', 'history', 'something', 'give',
        'info', 'information', 'details', 'from', 'not', 'all', 'also', 'like', 'just', 'really', 'exactly', 'actually',
        'called', 'name', 'named', 'mean', 'meant', 'say', 'said', 'thing', 'things', 'kind', 'type', 'way', 'much',
    ];

    /** Pronouns: "what does it stand for" names nothing to search */
    private const PRONOUNS = ['it', 'this', 'that', 'they', 'them', 'he', 'she', 'these', 'those', 'you', 'u', 'i', 'we'];

    /**
     * @return array{kind: string, subject: string, abbreviations: list<string>, terms: list<string>, keywords: list<string>, latin: bool, about_assistant: bool}
     */
    public static function parse(string $question): array
    {
        $question = trim((string) preg_replace('/\s+/u', ' ', $question));
        $kind = self::GENERAL;
        $subject = '';

        foreach (self::ACRONYM_PATTERNS as $pattern) {
            if (preg_match($pattern, $question, $m) === 1 && ! in_array(mb_strtolower($m['x']), self::PRONOUNS, true)) {
                $kind = self::ACRONYM;
                $subject = self::asAbbreviation($m['x']);
                break;
            }
        }

        if ($subject === '') {
            $subject = self::subjectOf($question);
            $asked = (string) preg_replace(self::COURTESY, '', $question);
            if (preg_match(self::PERSON_LEAD, $asked) === 1) {
                $kind = self::PERSON;
            } elseif (preg_match(self::DEFINITION_LEAD, $asked) === 1) {
                // "what is HTM?": a lone abbreviation asked about is asked to be spelled out
                $kind = self::isAbbreviation($subject) ? self::ACRONYM : self::DEFINITION;
            }
        }

        return self::shape($question, $subject, $kind);
    }

    /**
     * The local model's reading of a question it put into English (a question in another language, or one the rules
     * found nothing for): the same shape as parse(), with the subject it named.
     */
    public static function fromPlan(string $question, string $subject, string $kind): array
    {
        $subject = trim((string) preg_replace('/\s+/u', ' ', $subject), " \t\"'“”‘’.,;:!?");
        $kind = in_array($kind, self::KINDS, true) ? $kind : self::GENERAL;
        if ($kind === self::ACRONYM) {
            $subject = self::asAbbreviation($subject);
        }
        $shape = self::shape($subject, $subject, $kind);
        $shape['latin'] = self::isLatin($question);
        $shape['about_assistant'] = self::aboutAssistant($question);

        return $shape;
    }

    /** The words of a question written mostly in another script that are in the Latin alphabet ("HTM" in "HTM মানে কি") */
    public static function latinWords(string $question): string
    {
        preg_match_all('/[\p{Latin}\d][\p{Latin}\d.&\/-]*/u', $question, $m);

        return trim(implode(' ', $m[0]), ' .-/');
    }

    public static function aboutAssistant(string $question): bool
    {
        return preg_match(self::ABOUT_ASSISTANT, $question) === 1 || preg_match(self::ABOUT_ASSISTANT_BN, $question) === 1;
    }

    /** Written mostly in the Latin alphabet (English and the like) */
    public static function isLatin(string $text): bool
    {
        $letters = preg_match_all('/\p{L}/u', $text);
        if ($letters === 0) {
            return true;
        }

        return preg_match_all('/\p{Latin}/u', $text) >= 0.6 * $letters;
    }

    /** "HTM", "UN", "COVID-19", "B.Sc": two or more capitals (or a capital and digits), at most ten characters */
    public static function isAbbreviation(string $word): bool
    {
        return mb_strlen($word) <= 10 && preg_match('/^[\p{Lu}\d][\p{Lu}\d&.\/-]*$/u', $word) === 1
            && preg_match('/\p{Lu}.*[\p{Lu}\d]|\d.*\p{Lu}/u', $word) === 1;
    }

    /** What the search looks for: the question without how it starts and ends */
    public static function subjectOf(string $question): string
    {
        $subject = $question;
        for ($i = 0; $i < 3; $i++) {
            $before = $subject;
            $subject = (string) preg_replace(self::LEAD, '', $subject);
            $subject = (string) preg_replace(self::TAIL, '', $subject);
            if ($subject === $before) {
                break;
            }
        }
        // "what does HTM mean" leaves "does HTM"
        $subject = (string) preg_replace('/^(?:does|do|did|is|are)\s+/iu', '', $subject);

        return trim($subject, " \t\"'“”‘’.,;:!?");
    }

    private static function shape(string $question, string $subject, string $kind): array
    {
        [$abbreviations, $terms] = self::termsOf($subject, $question);
        if ($abbreviations === [] && $terms === []) {
            // "what does it stand for": nothing named to look for
            $subject = '';
        }

        return [
            'kind' => $kind,
            'subject' => $subject,
            'abbreviations' => $abbreviations,
            'terms' => $terms,
            'keywords' => self::keywords($question.' '.$subject),
            'latin' => self::isLatin($question),
            'about_assistant' => self::aboutAssistant($question),
        ];
    }

    /**
     * [abbreviations, terms] of the subject. In a long general question the names in it are what a page must
     * mention ("how many people live in Dhaka" → dhaka), else all its words.
     *
     * @return array{0: list<string>, 1: list<string>}
     */
    private static function termsOf(string $subject, string $question): array
    {
        preg_match_all('/[\p{L}\d][\p{L}\p{M}\d&\'’.\/-]*/u', $subject, $m);
        $abbreviations = [];
        $words = [];
        $names = [];
        foreach ($m[0] as $i => $word) {
            $word = rtrim($word, ".'’-/");
            // A Roman numeral after a name ("World War II") is part of the name, not an abbreviation
            if (self::isAbbreviation($word) && ! ($i > 0 && preg_match('/^[IVXL]+$/', $word) === 1)) {
                $abbreviations[] = $word;

                continue;
            }
            $lower = mb_strtolower($word);
            if (in_array($lower, self::STOP, true) || in_array($lower, self::PRONOUNS, true) || (mb_strlen($word) < 3 && ! ctype_digit($word))) {
                continue;
            }
            $words[] = $lower;
            // A capitalised word that does not start the question is a name
            if ($i > 0 && preg_match('/^\p{Lu}/u', $word) === 1) {
                $names[] = $lower;
            }
        }
        $words = array_values(array_unique($words));
        if ($names !== [] && count($words) > 3) {
            $words = array_values(array_unique($names));
        }

        return [array_values(array_unique($abbreviations)), array_slice($words, 0, 6)];
    }

    /** The question's words that carry meaning: lower case, three letters or more (numbers of two digits or more) */
    private static function keywords(string $text): array
    {
        preg_match_all('/[\p{L}\p{M}]{3,}|\d{2,}/u', mb_strtolower($text), $m);

        return array_values(array_unique(array_filter($m[0], fn (string $w) => ! in_array($w, self::STOP, true))));
    }

    /** An abbreviation as it is written: "htm" → "HTM" (short and lower case only); a longer word is left as it is */
    private static function asAbbreviation(string $word): string
    {
        $word = trim($word, " \t\"'“”‘’.,;:!?");

        return mb_strlen($word) <= 6 && preg_match('/^[\p{Ll}\d&.]+$/u', $word) === 1 ? mb_strtoupper($word) : $word;
    }
}
