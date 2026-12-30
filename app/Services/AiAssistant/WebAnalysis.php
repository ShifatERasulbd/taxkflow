<?php

namespace App\Services\AiAssistant;

/**
 * Reads what a web search found before anything is answered from it (WebResearch, AssistantAnswerer). No network and
 * no model here, so all of it is tested on its own:
 *  - analyze(): each page scored for how much it is about the question (0-1). A page must name the question's
 *    abbreviation exactly ("HTM", not "HTML" or "HTMS") and at least half of its other words. Pages that pass give the
 *    sentences that answer the question best; a list of pages of the same name ("HTM may refer to: …") gives its
 *    meanings. Then how sure the findings are: high, medium, low, or none.
 *  - notes(): the findings as the model reads them, each source numbered
 *  - check(): the model's answer, checked against the findings before anyone sees it
 *  - summary(): an answer written from the findings alone, when the model is off or its answer did not hold up
 */
final class WebAnalysis
{
    public const HIGH = 'high';

    public const MEDIUM = 'medium';

    public const LOW = 'low';

    public const NONE = 'none';

    /** A page scored lower than this is left out */
    public const RELEVANT = 0.4;

    /** At most this many pages are read for an answer */
    private const MAX_USED = 3;

    /** Sentences taken from each page */
    private const FACTS = 2;

    private const MAX_MEANINGS = 8;

    /** "The notes do not say", "I couldn't find": the model says the findings did not answer the question */
    private const UNSURE = '/\b(?:notes|results|sources|search(?:es)?|information)\b[^.]{0,40}\b(?:do(?:es)?\s*n[o\'’]t|did\s*n[o\'’]t|not)\s+(?:say|mention|answer|contain|include|provide|specify|give)|\bI\s+(?:could\s*n[o\'’]t|can\s*n[o\'’]t|cannot|was\s+unable\s+to|am\s+unable\s+to|do\s*n[o\'’]t)\s+(?:find|know|have)\b|\bno\s+(?:information|mention|details)\b|\bnot\s+(?:explicitly\s+|clearly\s+|directly\s+)?(?:stated|mentioned|given|specified|clear)\b/iu';

    /**
     * "I am an AI assistant of …": the model talking about itself instead of the question. "আমি" ends in a vowel sign,
     * after which \b finds no word boundary, hence the lookahead.
     */
    private const SELF_TALK = '/^(?:(?:hi|hello)\b[^.]{0,20}[,.!]\s*)?(?:i\s+am\b|i\'m\b|i’m\b|আমি(?=\s)).{0,120}?(?:assistant|chatbot|অ্যাসিস্ট্যান্ট|অ্যাসিস্টেন্ট|সহকারী)/iu';

    /**
     * $pages: [{ title, description, summary, url, disambiguation, text? }], best first as the search ranked them.
     *
     * @return array{sources: list<array>, relevant: list<array>, meanings: list<array{name: string, about: string}>, confidence: string}
     */
    public static function analyze(array $question, array $pages): array
    {
        $sources = [];
        $count = max(1, count($pages));
        foreach (array_values($pages) as $i => $page) {
            $page += ['title' => '', 'description' => '', 'summary' => '', 'url' => '', 'disambiguation' => false, 'text' => ''];
            $exact = self::isNamed((string) $page['title'], $question);

            if ($page['disambiguation']) {
                // A list of pages of the same name: its meanings answer "what does HTM stand for?"
                $meanings = $exact ? self::meanings((string) $page['text']) : [];
                $sources[] = self::source($page, $meanings !== [] ? 1.0 : 0.0, [], $meanings, $i, $exact);

                continue;
            }

            $score = self::score($question, $page, $i, $count, $exact);
            $sources[] = self::source($page, $score, $score > 0 ? self::facts($question, $page, $exact) : [], [], $i, $exact);
        }

        usort($sources, fn (array $a, array $b) => [$b['score'], $a['rank']] <=> [$a['score'], $b['rank']]);

        // What the question asks beyond what it is about: "people", "live" in "how many people live in Dhaka"
        $named = array_map('mb_strtolower', [...($question['abbreviations'] ?? []), ...($question['terms'] ?? [])]);
        $beyond = array_values(array_filter($question['keywords'] ?? [], fn (string $word) => ! in_array($word, $named, true)));

        $relevant = [];
        foreach ($sources as $k => $source) {
            if ($source['score'] < self::RELEVANT || ($source['facts'] === [] && $source['meanings'] === []) || count($relevant) >= self::MAX_USED) {
                continue;
            }
            // After the best page, another one is read only when it adds something the question asks, or (when no
            // page is named what is asked about) when it is nearly as much about it ("Stories by Rabindranath
            // Tagore" adds nothing to "Rabindranath Tagore")
            if ($relevant !== []) {
                $mentioned = count(array_filter($beyond, fn (string $word) => self::mentions(implode(' ', $source['facts']), $word)));
                $adds = $beyond !== [] && $mentioned >= max(1, (int) ceil(count($beyond) / 2));
                $close = ! $relevant[0]['exact'] && $source['score'] >= $relevant[0]['score'] - 0.12;
                if (! $adds && ! $close) {
                    continue;
                }
            }
            $sources[$k]['n'] = count($relevant) + 1;
            $relevant[] = $sources[$k];
        }

        $meanings = [];
        foreach ($relevant as $source) {
            if ($source['meanings'] !== []) {
                $meanings = $source['meanings'];
                break;
            }
        }

        return [
            'sources' => $sources,
            'relevant' => $relevant,
            'meanings' => $meanings,
            'confidence' => self::confidence($relevant),
        ];
    }

    /** How much a page is about the question, 0-1: 0 when it doesn't name what is asked about */
    public static function score(array $question, array $page, int $rank, int $count, bool $exact): float
    {
        $title = (string) $page['title'];
        $text = $title.' '.$page['description'].' '.$page['summary'];
        $abbreviations = $question['abbreviations'] ?? [];
        $terms = $question['terms'] ?? [];

        $inTitle = 0;
        $inText = 0;
        $abbreviationsFound = 0;
        foreach ($abbreviations as $abbreviation) {
            $inTitle += self::names($title, $abbreviation) ? 1 : 0;
            $found = self::names($text, $abbreviation);
            $inText += $found ? 1 : 0;
            $abbreviationsFound += $found ? 1 : 0;
        }
        if ($abbreviations !== [] && $abbreviationsFound === 0) {
            return 0.0;
        }

        $termsFound = 0;
        foreach ($terms as $term) {
            $inTitle += self::mentions($title, $term) ? 1 : 0;
            $found = self::mentions($text, $term);
            $inText += $found ? 1 : 0;
            $termsFound += $found ? 1 : 0;
        }
        if ($abbreviations === [] && $terms !== [] && $termsFound < count($terms) / 2) {
            return 0.0;
        }
        if ($abbreviations === [] && $terms === []) {
            return 0.0;
        }

        $all = max(1, count($abbreviations) + count($terms));
        $keywords = $question['keywords'] ?? [];
        $covered = $keywords === [] ? $inText / $all
            : count(array_filter($keywords, fn (string $word) => self::mentions($text, $word))) / count($keywords);

        // "July 2016 Dhaka attack" names Dhaka, but is mostly about something else
        preg_match_all('/[\p{L}\d]+/u', self::bare($title), $titleWords);
        $focus = min(1.0, $all / max(1, count($titleWords[0])));
        $titled = ($inTitle / $all) * (0.5 + 0.5 * $focus);

        $score = 0.35 * $titled + 0.25 * ($inText / $all) + 0.2 * $covered + 0.1 * (1 - $rank / $count) + ($exact ? 0.3 : 0);

        return round(min(1.0, $score), 2);
    }

    /**
     * The sentences of a page that answer the question best, in page order. Its first sentence, which says what the
     * thing is, counts extra. On a page named what is asked about, its first sentences are about it even when they
     * say "he" or "it" ("In 1913 he won the Nobel Prize"), so they count too, and one more sentence is taken.
     */
    public static function facts(array $question, array $page, bool $exact = false): array
    {
        $text = self::readable(trim((string) ($page['summary'] ?: $page['description'])));
        if ($text === '') {
            return [];
        }
        $sentences = preg_split('/(?<=[.!?])\s+(?=[\p{Lu}\d"“(\[])/u', $text) ?: [$text];

        $scored = [];
        foreach (array_slice($sentences, 0, 12) as $i => $sentence) {
            $sentence = trim($sentence);
            if (mb_strlen($sentence) < 15) {
                continue;
            }
            $score = ($i === 0 ? 1.5 : 0) + ($exact ? max(0, 1 - 0.25 * $i) : 0);
            foreach ($question['abbreviations'] ?? [] as $abbreviation) {
                $score += self::names($sentence, $abbreviation) ? 2 : 0;
            }
            foreach ($question['terms'] ?? [] as $term) {
                $score += self::mentions($sentence, $term) ? 1.5 : 0;
            }
            foreach ($question['keywords'] ?? [] as $word) {
                $score += self::mentions($sentence, $word) ? 1 : 0;
            }
            if ($score > 0) {
                $scored[] = ['i' => $i, 'score' => $score - (mb_strlen($sentence) > 350 ? 1 : 0), 'text' => self::cut($sentence, 320)];
            }
        }
        usort($scored, fn (array $a, array $b) => [$b['score'], $a['i']] <=> [$a['score'], $b['i']]);
        $best = array_slice($scored, 0, self::FACTS + ($exact ? 1 : 0));
        usort($best, fn (array $a, array $b) => $a['i'] <=> $b['i']);

        return array_column($best, 'text');
    }

    /**
     * The meanings a list of pages of the same name gives: [{ name, about }], from lines like "Hierarchical temporal
     * memory, a machine learning model". Its "See also" part is left out.
     */
    public static function meanings(string $text): array
    {
        $meanings = [];
        foreach (preg_split('/\n+/u', $text) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || preg_match('/\bmay\s+(?:also\s+)?(?:refer|stand|mean)\b|\bcan\s+(?:refer|stand)\b/iu', $line) === 1) {
                continue;
            }
            if (preg_match('/^=+\s*(.*?)\s*=+$/u', $line, $heading) === 1) {
                if (preg_match('/^(?:see\s+also|references|external\s+links)$/iu', $heading[1]) === 1) {
                    break;
                }

                continue;
            }
            $parts = preg_split('/,\s+|\s+[–—-]\s+/u', $line, 2) ?: [$line];
            $name = self::cut(rtrim(trim($parts[0]), '.…'), 80);
            $about = self::cut(rtrim(trim($parts[1] ?? ''), '.…'), 140);
            if ($name !== '' && mb_strlen($name) >= 2) {
                $meanings[] = ['name' => $name, 'about' => $about];
            }
            if (count($meanings) >= self::MAX_MEANINGS) {
                break;
            }
        }

        return $meanings;
    }

    /** How sure the findings are: by the best page's score */
    public static function confidence(array $relevant): string
    {
        $top = (float) ($relevant[0]['score'] ?? 0);

        return match (true) {
            $relevant === [] => self::NONE,
            $top >= 0.75 => self::HIGH,
            $top >= 0.5 => self::MEDIUM,
            default => self::LOW,
        };
    }

    /** The findings as the model reads them: what is asked, then each source with its number, best first */
    public static function notes(array $research): string
    {
        $question = $research['question'];
        $lines = ['ASKED ABOUT: '.($question['subject'] !== '' ? $question['subject'] : 'see the question').' ('.self::kindWords($question['kind']).')'];
        foreach ($research['relevant'] as $source) {
            $lines[] = '';
            $lines[] = '['.$source['n'].'] '.$source['title'];
            if ($source['meanings'] !== []) {
                $lines[] = 'Meanings of "'.$question['subject'].'":';
                foreach ($source['meanings'] as $meaning) {
                    $lines[] = '- '.$meaning['name'].($meaning['about'] !== '' ? ': '.$meaning['about'] : '');
                }
            }
            foreach ($source['facts'] as $fact) {
                $lines[] = $fact;
            }
        }
        if (self::severalMeanings($research)) {
            $lines[] = '';
            $lines[] = 'ANSWER AS: start with "'.$question['subject'].' can stand for several things:", then every meaning above on its own line. Do not pick only one.';
        }

        return implode("\n", $lines);
    }

    /** An abbreviation asked about that has several meanings: the answer must give them, not pick one */
    private static function severalMeanings(array $research): bool
    {
        return $research['question']['kind'] === WebQuestion::ACRONYM && count($research['meanings'] ?? []) >= 2;
    }

    /** How many of the meanings an answer names (by the first two words of each: "Hierarchical temporal") */
    private static function meaningsNamed(string $text, array $meanings): int
    {
        $lower = mb_strtolower($text);
        $named = 0;
        foreach ($meanings as $meaning) {
            preg_match_all('/[\p{L}\d.]+/u', mb_strtolower($meaning['name']), $words);
            $start = implode(' ', array_slice($words[0], 0, 2));
            $named += $start !== '' && str_contains($lower, $start) ? 1 : 0;
        }

        return $named;
    }

    /**
     * The model's answer checked against the findings: { ok, text, cited, unsure, reason }. Not ok when it talks
     * about itself instead of the question, has a number none of the sources has, names nothing the sources are
     * about, or says the sources don't answer when they clearly do. text is the answer without any sources list
     * the model wrote and with only citations of real sources; cited are the numbers of the sources it used.
     */
    public static function check(string $answer, array $research, string $asked): array
    {
        $text = (string) preg_replace('/\n+\s*(?:\*\*)?(?:sources?|references?|links?)(?:\*\*)?\s*:.*$/isu', '', $answer);
        $text = (string) preg_replace('/^\s*#+\s*/mu', '', str_replace('**', '', $text));
        $numbers = array_column($research['relevant'], 'n');
        $text = (string) preg_replace_callback('/\s?\[(\d+)\]/u', fn ($m) => in_array((int) $m[1], $numbers, true) ? $m[0] : '', $text);
        $text = trim($text);

        $notes = self::notes($research);
        $result = ['ok' => true, 'text' => $text, 'cited' => [], 'unsure' => preg_match(self::UNSURE, $text) === 1, 'reason' => null];

        if ($text === '') {
            return ['ok' => false, 'reason' => 'empty'] + $result;
        }
        if (preg_match(self::SELF_TALK, $text) === 1) {
            return ['ok' => false, 'reason' => 'talked about itself'] + $result;
        }
        if (($number = self::madeUpNumber($text, $notes.' '.$asked)) !== null) {
            return ['ok' => false, 'reason' => "made up \"{$number}\""] + $result;
        }
        if (WebQuestion::isLatin($text) && ! self::namesFindings($text, $research)) {
            return ['ok' => false, 'reason' => 'named nothing the sources are about'] + $result;
        }
        if ($result['unsure'] && in_array($research['confidence'], [self::HIGH, self::MEDIUM], true)) {
            return ['ok' => false, 'reason' => 'said the sources did not answer'] + $result;
        }
        if (self::severalMeanings($research) && WebQuestion::isLatin($text)
            && self::meaningsNamed($text, $research['meanings']) < min(3, count($research['meanings']))) {
            return ['ok' => false, 'reason' => 'gave one meaning of several'] + $result;
        }

        preg_match_all('/\[(\d+)\]/u', $text, $m);
        $cited = array_values(array_unique(array_map('intval', $m[1])));
        if ($cited === []) {
            $lower = mb_strtolower($text);
            foreach ($research['relevant'] as $source) {
                $name = mb_strtolower(self::bare($source['title']));
                if ($name !== '' && str_contains($lower, $name)) {
                    $cited[] = $source['n'];
                }
            }
        }
        $result['cited'] = $cited !== [] ? $cited : array_slice($numbers, 0, 1);
        sort($result['cited']);

        return $result;
    }

    /**
     * An answer written from the findings alone: the meanings of an abbreviation, or the best sentences of each
     * source, each with its source's number. '' when nothing relevant was found.
     */
    public static function summary(array $research): string
    {
        $question = $research['question'];
        $subject = $question['subject'] !== '' ? $question['subject'] : 'this';
        $parts = [];

        $list = null;
        foreach ($research['relevant'] as $source) {
            if ($source['meanings'] !== []) {
                $list = $source;
                break;
            }
        }
        $articles = array_values(array_filter($research['relevant'], fn (array $s) => $s['facts'] !== []));

        if ($list !== null && ($question['kind'] === WebQuestion::ACRONYM || $articles === [])) {
            $lines = array_map(
                fn (array $m) => '• '.$m['name'].($m['about'] !== '' ? ' – '.$m['about'] : ''),
                array_slice($list['meanings'], 0, 6),
            );
            $parts[] = '"'.$subject.'" can stand for several things ['.$list['n']."]:\n".implode("\n", $lines);
            foreach (array_slice($articles, 0, 1) as $source) {
                $parts[] = $source['facts'][0].' ['.$source['n'].']';
            }
        } else {
            foreach ($articles as $i => $source) {
                $facts = $i === 0 ? $source['facts'] : array_slice($source['facts'], 0, 1);
                $parts[] = implode(' ', $facts).' ['.$source['n'].']';
            }
            if ($parts !== [] && count($articles) > 1) {
                $about = $question['kind'] === WebQuestion::GENERAL ? '' : ' about '.$subject;
                $parts[0] = 'Here is what I found'.$about.":\n".$parts[0];
            }
        }
        if ($parts === []) {
            return '';
        }
        if ($research['confidence'] === self::LOW) {
            $parts[] = 'These sources may not fully answer your question.';
        }

        return implode("\n\n", $parts);
    }

    /** "[1] HTM – https://…" for each source cited */
    public static function sourceLines(array $research, array $cited): string
    {
        $lines = [];
        foreach ($research['relevant'] as $source) {
            if (in_array($source['n'], $cited, true)) {
                $lines[] = '['.$source['n'].'] '.$source['title'].' – '.$source['url'];
            }
        }

        return $lines === [] ? '' : "Sources:\n".implode("\n", $lines);
    }

    /** The question kind in words, for the model */
    private static function kindWords(string $kind): string
    {
        return match ($kind) {
            WebQuestion::ACRONYM => 'what an abbreviation stands for',
            WebQuestion::PERSON => 'who someone is',
            WebQuestion::DEFINITION => 'what something is',
            default => 'a general question',
        };
    }

    private static function source(array $page, float $score, array $facts, array $meanings, int $rank, bool $exact): array
    {
        return [
            'n' => null,
            'title' => (string) $page['title'],
            'url' => (string) $page['url'],
            'score' => $score,
            'rank' => $rank,
            'exact' => $exact,
            'facts' => $facts,
            'meanings' => $meanings,
        ];
    }

    /** The page is named what is asked about: the subject, its abbreviation, or the names in it ("Dhaka" for "how many people live in Dhaka") */
    private static function isNamed(string $title, array $question): bool
    {
        if (self::sameName($title, (string) $question['subject'])) {
            return true;
        }
        foreach ($question['abbreviations'] ?? [] as $abbreviation) {
            if (self::sameName($title, $abbreviation)) {
                return true;
            }
        }

        return ($question['terms'] ?? []) !== [] && self::sameName($title, implode(' ', $question['terms']));
    }

    /**
     * A page's text without what only gets in the way of reading it: pronunciations ("DAH-kə", "[ˈɖʱaka]") and
     * spellings in other scripts ("Bengali: ঢাকা, romanized: Ḍhākā")
     */
    public static function readable(string $text): string
    {
        $text = (string) preg_replace('/\[[^\]]*[ˈˌəɪʊɔæɛɾʰ̪ʈʃʒθðŋ][^\]]*\]/u', '', $text);
        $text = (string) preg_replace('/\b(?:Bengali|Bangla|Hindi|Urdu|Arabic|Sanskrit|Persian|Chinese|Japanese|Korean|Greek|Russian|Hebrew)\s*:\s*[^;,()]*[;,]?/u', '', $text);
        $text = (string) preg_replace('/\b(?:romanized|romanised|lit\.|pronounced|listen)\s*:?\s*[^;,()]*[;,]?/iu', '', $text);
        $text = (string) preg_replace('/\b\p{Lu}{2,}-[\p{L}ə-]+(?:\s+or\s+\p{Lu}{2,}-[\p{L}ə-]+)?\s*[;,]?/u', '', $text);
        $text = (string) preg_replace('/\(\s*[;,]?\s*/u', '(', $text);
        $text = (string) preg_replace('/\s*[;,]\s*\)/u', ')', $text);
        $text = (string) preg_replace('/\s*\(\s*\)/u', '', $text);

        return trim((string) preg_replace('/\s{2,}/u', ' ', $text));
    }

    /** The abbreviation as a word of its own, capitals as written: "HTM" in "HTM Personenvervoer" or "(HTM)", not in "HTML" */
    private static function names(string $text, string $abbreviation): bool
    {
        return preg_match('/(?<![\p{L}\d])'.preg_quote($abbreviation, '/').'(?![\p{L}\d])/u', $text) === 1;
    }

    /** A word in the text, any case, with its endings ("memory" in "memories") */
    private static function mentions(string $text, string $word): bool
    {
        $length = mb_strlen($word);
        $stem = $length > 5 ? mb_substr($word, 0, $length - 2) : $word;

        return preg_match('/(?<![\p{L}\d])'.preg_quote($stem, '/').'/iu', $text) === 1;
    }

    /** The page is named what is asked about ("Jamdani", "HTM", "Supreme (brand)") */
    private static function sameName(string $title, string $subject): bool
    {
        $plain = fn (string $s) => trim((string) preg_replace('/[^\p{L}\p{M}\d]+/u', ' ', mb_strtolower($s)));

        return $subject !== '' && $plain(self::bare($title)) === $plain($subject);
    }

    /** A title without what it adds in brackets: "Supreme (brand)" → "Supreme" */
    private static function bare(string $title): string
    {
        return trim((string) preg_replace('/\s*\([^)]*\)\s*$/u', '', $title));
    }

    /** A number of two digits or more in the answer that neither the sources nor the question has */
    private static function madeUpNumber(string $text, string $known): ?string
    {
        // "৩৬.৬" in a Bengali answer is the sources' "36.6"
        [$text, $known] = [self::westernDigits($text), self::westernDigits($known)];
        $text = (string) preg_replace('/\[\d+\]/u', '', $text);
        preg_match_all('/\d[\d,.]*\d/u', $text, $m);
        $digits = fn (string $s) => preg_replace('/\D/u', '', $s);
        $knownDigits = ' '.implode(' ', array_map($digits, preg_match_all('/\d[\d,.]*\d|\d/u', $known, $k) ? $k[0] : [])).' ';
        foreach ($m[0] as $number) {
            if (! str_contains($knownDigits, ' '.$digits($number).' ') && ! str_contains($known, $number)) {
                return $number;
            }
        }

        return null;
    }

    /** Digits of other scripts (Bengali ০-৯, Devanagari, Arabic) as 0-9 */
    private static function westernDigits(string $text): string
    {
        return (string) preg_replace_callback('/\p{Nd}/u', function (array $m): string {
            $code = mb_ord($m[0]);
            foreach ([0x30, 0x660, 0x6F0, 0x966, 0x9E6] as $zero) {
                if ($code >= $zero && $code <= $zero + 9) {
                    return (string) ($code - $zero);
                }
            }

            return $m[0];
        }, $text);
    }

    /** The answer names something the findings are about: the abbreviation, a word of the subject, or two of the sources' own words */
    private static function namesFindings(string $text, array $research): bool
    {
        $question = $research['question'];
        foreach ($question['abbreviations'] as $abbreviation) {
            if (self::names($text, $abbreviation)) {
                return true;
            }
        }
        foreach ($question['terms'] as $term) {
            if (self::mentions($text, $term)) {
                return true;
            }
        }

        $found = '';
        foreach ($research['relevant'] as $source) {
            $found .= ' '.$source['title'].' '.implode(' ', $source['facts']);
            foreach ($source['meanings'] as $meaning) {
                $found .= ' '.$meaning['name'].' '.$meaning['about'];
            }
        }
        preg_match_all('/\p{L}{5,}/u', mb_strtolower($found), $m);
        $shared = 0;
        foreach (array_unique($m[0]) as $word) {
            $shared += str_contains(mb_strtolower($text), $word) ? 1 : 0;
            if ($shared >= 2) {
                return true;
            }
        }

        return false;
    }

    private static function cut(string $text, int $max): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return mb_strlen($text) <= $max ? $text : rtrim(mb_substr($text, 0, $max - 1)).'…';
    }
}
