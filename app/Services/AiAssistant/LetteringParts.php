<?php

namespace App\Services\AiAssistant;

/**
 * Letters that look different from the rest of the words: outlined letters ("not filled", "hollow", "outline the
 * Co") and part of the words in its own colour ("make the Co gold", "the 1971 in black"). These are read from a
 * request or a change, kept in the lettering plan, and used by Lettering when it sets the words:
 *  - outline: bool, all the letters are outlined
 *  - parts: list of { text, at, ink: ?hex, outline: ?bool }: part of the words ("Co" in "1971Co", starting at
 *    letter `at`). It is found again by its letters when the words change ("all caps"). null means the part looks
 *    like the rest of the words.
 */
final class LetteringParts
{
    private const MAX_PARTS = 4;

    private const QUOTES = " \t\"'“”‘’";

    /** Letters drawn as outlines only: "not filled", "unfilled", "hollow", "outlined", "in outline", "no fill", "stroke only" */
    private const OUTLINED = 'not[\s-]+(?:be\s+)?filled(?:\s+in)?|un[\s-]?filled|non[\s-]?filled|(?:without|with\s+no)\s+(?:any\s+|a\s+|the\s+)?fill(?:ing|s)?|no[\s-]+fill(?:ing)?|hollow(?:ed)?(?:\s+inside)?|outlined(?:\s+only)?|(?:in\s+|as\s+)?(?:an?\s+)?outlines?(?:\s+only)?|only\s+(?:the\s+)?(?:outlines?|borders?|edges?|strokes?)|(?:borders?|edges?)\s+only|stroked|strokes?\s+only|empty(?:\s+inside)?|see[\s-]?through|transparent(?:\s+inside)?';

    /** Letters filled in again: "filled", "solid", "not hollow", "no outline" */
    private const FILLED = 'not\s+(?:be\s+)?(?:hollow|outlined?|empty)|no\s+(?:more\s+)?outlines?|without\s+(?:an?\s+|the\s+)?outlines?|filled(?:\s+in)?|solid|fill(?:ed)?\s+in';

    /** Where a clause starts: the start, a comma, "and", "with", ... (taken out with it), or any word */
    private const LEAD = '(?<lead>^|[,;]|\s+(?:and|with|but|where|while|having|plus|then|also)(?=\s)|(?<=\s))';

    /** A part named by the words around it: "part", "letters" ("the Co part", "the 1971 letters") */
    private const PART_WORD = '(?:\s+(?:part|letters?|word|characters?|section|portion|bit))?';

    /** What a style word is followed by: "outlined letters", "hollow font", "solid text" */
    private const NOUNS = 'letters?|text|font|type(?:face)?|style|lettering|characters?|words?|numbers?|digits?|numerals?|version|look|logo|typography|wordmark|design';

    /** Targets that mean all the words */
    private const WHOLE = ['', 'it', 'them', 'all', 'everything', 'whole', 'text', 'name', 'letters', 'letter', 'words', 'word', 'logo', 'design', 'typography', 'lettering', 'font', 'type', 'image', 'picture', 'one', 'this', 'that', 'wordmark', 'title', 'characters', 'style', 'version', 'look'];

    private const COUNTS = ['one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5];

    /**
     * [the text without what it says about outlined letters, the changes it asks for]: "1971Co, Co not filled" →
     * ["1971Co", [{target: Co, outline: true}]]. $words: the words that are set. When given, only clauses that name
     * something in them are taken out ("a hollow tree" stays in the picture).
     *
     * $keepTargets, for a new request, where the name is still to be found: a name said only in the clause is the
     * name itself ("typography of Arbella outlined"). It stays in the text, and all of it is outlined. A part said
     * again ("1971Co, Co not filled") is only that part.
     *
     * @return array{0: string, 1: list<array{target: string, outline: ?bool, ink: ?string}>}
     */
    public static function outlines(string $text, ?string $words = null, bool $keepTargets = false): array
    {
        $changes = [];
        foreach ([self::verbFirst(), self::styleFirst(), self::targetFirst(), self::bare()] as $pattern) {
            $text = (string) preg_replace_callback($pattern, function (array $m) use (&$changes, $words, $keepTargets, $text) {
                $target = self::group($m, 't');
                if ($words !== null && self::resolve($target, $words) === null) {
                    return $m[0];
                }
                $bare = trim($target, self::QUOTES);
                $keep = $keepTargets && self::isName($target) && mb_substr_count(mb_strtolower($text), mb_strtolower($bare)) < 2;
                $verb = self::group($m, 'v');
                $changes[] = [
                    'target' => $keep ? '' : $target,
                    'outline' => $verb !== '' ? preg_match('/^fill/iu', $verb) !== 1 : self::group($m, 'out') !== '',
                    'ink' => self::group($m, 'c') !== '' ? Lettering::hex(self::group($m, 'c')) : null,
                ];

                return (preg_match('/^\s*[,;]/u', $m[0]) === 1 ? ',' : '').($keep ? ' '.$bare.' ' : ' ');
            }, $text);
        }

        return [self::squash($text), $changes];
    }

    /**
     * [the text without the clauses that colour part of $words, their changes]: "make 1971 black and Co gold".
     * $strict, for a new request: only a part said apart from the name ("with the Co in gold", ", Co in gold"). In
     * "a logo for Sweet Crumbs in pink", all the words are pink.
     *
     * @return array{0: string, 1: list<array{target: string, outline: ?bool, ink: ?string}>}
     */
    public static function colours(string $text, string $words, bool $strict = false): array
    {
        $changes = [];
        $text = (string) preg_replace_callback(self::partColour(), function (array $m) use (&$changes, $words, $strict) {
            $found = self::resolve(self::group($m, 't'), $words);
            $apart = self::group($m, 'the') !== '' || trim(self::group($m, 'lead')) !== '';
            if ($found === null || $found['text'] === '*' || ($strict && ! $apart)) {
                return $m[0];
            }
            $changes[] = ['target' => self::group($m, 't'), 'outline' => null, 'ink' => Lettering::hex(self::group($m, 'c'))];

            return preg_match('/^\s*[,;]/u', $m[0]) === 1 ? ', ' : ' ';
        }, $text);

        return [self::squash($text), $changes];
    }

    /**
     * The text asks for outlined (or filled) letters in words that mean little else: "make the Co not filled", "outline
     * it", "fill the Co". It does not count "solid" or "empty", which are common in other talk ("a solid answer").
     */
    public static function asked(string $text): bool
    {
        return preg_match('/\b(?:not[\s-]+(?:be\s+)?filled|un[\s-]?filled|non[\s-]?filled|no[\s-]+fill|without\s+(?:any\s+)?fill|hollow|outlined?|outlines|stroked|strokes?\s+only|filled|fill(?:\s+in)?\s+the)\b/iu', $text) === 1
            && self::outlines($text)[1] !== [];
    }

    /**
     * Both, for a change to the words already set: [the rest of the change, what it asks of the letters]. Only
     * changes that name something in $words are kept.
     *
     * @return array{0: string, 1: list<array{target: string, outline: ?bool, ink: ?string}>}
     */
    public static function read(string $text, string $words): array
    {
        [$text, $outlines] = self::outlines($text, $words);
        [$text, $colours] = self::colours($text, $words);

        return [$text, [...$outlines, ...$colours]];
    }

    /**
     * Where a target is in the words: { text: "*" } for all of them, { text, at } for a part ("Co" at 4 in "1971Co"),
     * or null when the words have no such part. "the last two letters", "the numbers", "the first word" are found too.
     *
     * @return array{text: string, at: int}|null
     */
    public static function resolve(string $target, string $words): ?array
    {
        $target = trim((string) preg_replace('/\s+/u', ' ', trim($target, self::QUOTES)));
        if (self::isWhole($target)) {
            return ['text' => '*', 'at' => 0];
        }
        if (trim($words) === '') {
            return null;
        }

        if (preg_match('/^(first|last|second|third)\s+(?:(\d|one|two|three|four|five)\s+)?(letters?|characters?|chars?|words?|digits?|numbers?)$/iu', $target, $m) === 1) {
            $found = self::position(mb_strtolower($m[1]), self::count($m[2]), mb_strtolower($m[3]), $words);
        } elseif (preg_match('/^(?:numbers?|digits?|numerals?)$/iu', $target) === 1) {
            $found = self::runs($words, '/\d+/u')[0] ?? null;
        } else {
            // As written ("C" in "1971Co"), else in any case ("co")
            $at = mb_strpos($words, $target);
            if ($at === false && mb_strlen($target) > 1) {
                $at = mb_stripos($words, $target);
            }
            $found = $at === false ? null : [$at, mb_substr($words, $at, mb_strlen($target))];
        }
        if ($found === null || trim($found[1]) === '') {
            return null;
        }

        return mb_strtolower(trim($found[1])) === mb_strtolower(trim($words)) ? ['text' => '*', 'at' => 0] : ['text' => $found[1], 'at' => $found[0]];
    }

    /**
     * The plan with the changes made. A change to all the words sets `outline` (or `ink`) and clears it on the parts.
     * A change to a part adds or updates that part. Parts that look like the rest, or that the words no longer have
     * (after "change the name to …"), are dropped.
     */
    public static function apply(array $plan, array $changes): array
    {
        $plan['outline'] = (bool) ($plan['outline'] ?? false);
        $words = (string) ($plan['text'] ?? '');
        $parts = array_values(array_filter((array) ($plan['parts'] ?? []), 'is_array'));

        foreach ($changes as $change) {
            $found = self::resolve((string) ($change['target'] ?? ''), $words);
            if ($found === null) {
                continue;
            }
            $outline = $change['outline'] ?? null;
            $ink = $change['ink'] ?? null;

            if ($found['text'] === '*') {
                if ($outline !== null) {
                    $plan['outline'] = $outline;
                    $parts = array_map(fn (array $part) => [...$part, 'outline' => null], $parts);
                }
                if ($ink !== null) {
                    $plan['ink'] = $ink;
                    $parts = array_map(fn (array $part) => [...$part, 'ink' => null], $parts);
                }

                continue;
            }

            $key = null;
            foreach ($parts as $n => $part) {
                if (mb_strtolower((string) $part['text']) === mb_strtolower($found['text'])) {
                    $key = $n;
                }
            }
            $part = $key !== null ? $parts[$key] : ['text' => $found['text'], 'at' => $found['at'], 'ink' => null, 'outline' => null];
            $part['outline'] = $outline ?? ($part['outline'] ?? null);
            $part['ink'] = $ink ?? ($part['ink'] ?? null);
            if ($key !== null) {
                unset($parts[$key]);
            }
            // The latest change goes last, so it wins where parts overlap
            $parts[] = $part;
        }

        $plan['parts'] = array_slice(array_values(array_filter($parts, fn (array $part) => self::locate($part, $words) !== null
            && (($part['ink'] ?? null) !== null || (($part['outline'] ?? null) !== null && $part['outline'] !== $plan['outline'])))), -self::MAX_PARTS);

        return $plan;
    }

    /**
     * How each letter of $line looks: { ink: ?hex (null: the words' ink), outline: bool }. $offset is where the line
     * starts in the plan's words. Null when all the letters look alike and are filled.
     *
     * @return list<array{ink: ?string, outline: bool}>|null
     */
    public static function looks(array $plan, string $line, int $offset = 0): ?array
    {
        $outline = (bool) ($plan['outline'] ?? false);
        $parts = (array) ($plan['parts'] ?? []);
        if (! $outline && $parts === []) {
            return null;
        }

        $count = mb_strlen($line);
        $looks = array_fill(0, $count, ['ink' => null, 'outline' => $outline]);
        foreach ($parts as $part) {
            $at = is_array($part) ? self::locate($part, (string) ($plan['text'] ?? '')) : null;
            if ($at === null) {
                continue;
            }
            $end = $at + mb_strlen((string) $part['text']);
            for ($i = max($at, $offset); $i < min($end, $offset + $count); $i++) {
                if (($part['ink'] ?? null) !== null) {
                    $looks[$i - $offset]['ink'] = $part['ink'];
                }
                if (($part['outline'] ?? null) !== null) {
                    $looks[$i - $offset]['outline'] = (bool) $part['outline'];
                }
            }
        }

        return $looks;
    }

    /** 'outlined', '"Co" outlined and in gold': how the letters look, for the record ('' when nothing differs) */
    public static function describe(array $plan): string
    {
        $said = ($plan['outline'] ?? false) ? ['outlined (not filled)'] : [];
        foreach ((array) ($plan['parts'] ?? []) as $part) {
            $how = array_filter([
                match ($part['outline'] ?? null) {
                    true => 'outlined',
                    false => 'filled',
                    default => null,
                },
                ($part['ink'] ?? null) !== null ? 'in '.Lettering::colourName((string) $part['ink']) : null,
            ]);
            if ($how !== []) {
                $said[] = '"'.$part['text'].'" '.implode(' and ', $how);
            }
        }

        return implode(', ', $said);
    }

    /** Part of the words to show in an example: "Co" for "1971Co", "Fashion" for "Arbella Fashion", '' for "Sale" */
    public static function example(string $words): string
    {
        $split = preg_split('/\s+/u', trim($words)) ?: [];
        if (count($split) > 1) {
            return (string) end($split);
        }
        preg_match_all('/\d+|[^\d\s]+/u', $words, $m);

        return count($m[0]) > 1 ? (string) end($m[0]) : '';
    }

    // ---- reading ---------------------------------------------------------------------------------------------------

    /** "outline the Co", "fill in the 1971", "hollow out the last word" */
    private static function verbFirst(): string
    {
        return '/'.self::LEAD.'\s*(?:please\s+)?(?:(?:can|could)\s+you\s+)?(?<v>outline|stroke|hollow(?:\s+out)?|unfill|fill(?:\s+in)?)\s+(?:only\s+|just\s+)?(?:the\s+)?'
            .'(?<t>'.self::target().')'.self::PART_WORD.self::tail().'(?=[\s,.;!?]|$)/iu';
    }

    /** "outlined letters", "with a hollow Co", "in solid font" */
    private static function styleFirst(): string
    {
        return '/'.self::LEAD.'\s*(?:(?:make\s+(?:it\s+)?|use\s+|using\s+|in\s+|give\s+it\s+)(?:an?\s+)?)?(?:an?\s+)?(?:(?<out>hollow|outlined?|outline[\s-]only|un[\s-]?filled|non[\s-]?filled|not[\s-]filled|stroked|see[\s-]?through|transparent)|(?<fill>filled|solid|non[\s-]?outlined|un[\s-]?outlined))\s+'
            .'(?:the\s+)?(?<t>'.self::target().')(?:\s+(?:'.self::NOUNS.'))?'.self::tail().'(?=[\s,.;!?]|$)/iu';
    }

    /** "make the Co not filled", "Co outlined", "the last two letters hollow", "make it outlined in gold" */
    private static function targetFirst(): string
    {
        return '/'.self::LEAD.'\s*(?:please\s+)?(?:(?:make|keep|set|have|turn|leave|let|render|show|put|do|write)\s+)?(?:only\s+|just\s+)?(?:the\s+)?(?<t>'.self::target().')'.self::PART_WORD.'\s+'
            .'(?:(?:is|are|should\s+be|must\s+be|be|to\s+be|as|look|looks|stays?|remains?|becomes?)\s+)?'
            .'(?:(?<out>'.self::OUTLINED.')|(?<fill>'.self::FILLED.'))'
            .'(?:\s+(?:letters?|text|font|type|style|lettering|version|look|please))?'.self::tail().'(?=[\s,.;!?]|$)/iu';
    }

    /** "not filled", "outline only", "make it all solid" on its own */
    private static function bare(): string
    {
        return '/^\s*(?:please\s+)?(?:(?:make|keep|set|turn|leave)\s+(?:it\s+|them\s+|everything\s+)?)?(?:(?:it|they)\s+(?:should\s+be|is|are)\s+)?(?:all\s+)?'
            .'(?:(?<out>'.self::OUTLINED.')|(?<fill>'.self::FILLED.'))(?:\s+(?:letters?|text|font|please))?'.self::tail().'\s*[.!]*\s*$/iu';
    }

    /** "make the Co gold", "1971 in black", "the numbers to red" */
    private static function partColour(): string
    {
        return '/'.self::LEAD.'\s*(?:please\s+)?(?:(?:make|keep|set|have|turn|colou?r|paint|put|do|write)\s+)?(?:only\s+|just\s+)?(?<the>the\s+)?(?<t>'.self::target().')'.self::PART_WORD.'\s+'
            .'(?:(?:in|to|into|is|are|should\s+be|be|as|with)\s+)?(?:(?:the\s+)?colou?r\s+)?(?:an?\s+)?'
            .'(?<c>'.Lettering::colourPattern().')(?:\s+colou?r(?:ed)?)?(?=[\s,.;!?]|$)/iu';
    }

    /** The outline's colour, said after it: "in gold", "with a red outline" */
    private static function tail(): string
    {
        return '(?:\s+(?:in|with)\s+(?:an?\s+)?(?<c>'.Lettering::colourPattern().')(?:\s+(?:colou?r|outlines?|strokes?|lines?))?)?';
    }

    /**
     * What a change is about: "Co", "1971", "the last two letters", "the numbers", "it". Never a little word ("not",
     * "with") or a colour ("solid black").
     */
    private static function target(): string
    {
        static $target = null;

        return $target ??= '(?:(?:first|last|second|third)\s+(?:(?:\d|one|two|three|four|five)\s+)?(?:letters?|characters?|chars?|words?|digits?|numbers?)'
            .'|(?!(?:not|no|non|un|without|with|in|inside|only|just|and|but|or|is|are|be|to|too|also|as|for|on|of|please|very|more|less|a|an|the|so|make|keep|set|have|turn|leave|let|use|give|change|put|do|add|'
            .Lettering::colourPattern().')\b)["“”‘’\']?[\p{L}\d&]{1,24}["“”‘’\']?)';
    }

    private static function group(array $m, string $name): string
    {
        return (string) ($m[$name] ?? '');
    }

    private static function isWhole(string $target): bool
    {
        return in_array(mb_strtolower(trim($target, self::QUOTES)), self::WHOLE, true);
    }

    /** A target that may be a name ("Arbella", "1971Co"), not "it", "the numbers" or "the last two letters" */
    private static function isName(string $target): bool
    {
        $bare = trim($target, self::QUOTES);

        return preg_match('/^[\p{L}\d&]{1,24}$/u', $bare) === 1 && ! self::isWhole($bare)
            && preg_match('/^(?:numbers?|digits?|numerals?)$/iu', $bare) !== 1;
    }

    private static function count(string $word): int
    {
        $word = mb_strtolower(trim($word));

        return $word === '' ? 1 : (self::COUNTS[$word] ?? max(1, (int) $word));
    }

    /** [at, text] of "the first word", "the last two letters", "the last number" */
    private static function position(string $which, int $count, string $unit, string $words): ?array
    {
        if (str_starts_with($unit, 'digit') || str_starts_with($unit, 'number')) {
            $runs = self::runs($words, '/\d+/u');
        } elseif (str_starts_with($unit, 'word')) {
            $runs = self::runs($words, '/\S+/u');
            // One word: its runs of digits and letters ("1971Co": 1971, Co)
            if (count($runs) === 1) {
                $runs = self::runs($words, '/\d+|[^\d\s]+/u');
            }
        } else {
            $runs = self::runs($words, '/\S/u');
        }
        if ($runs === []) {
            return null;
        }

        $picked = match ($which) {
            'first' => array_slice($runs, 0, $count),
            'last' => array_slice($runs, -$count),
            'second' => array_slice($runs, 1, 1),
            default => array_slice($runs, 2, 1),
        };
        if ($picked === []) {
            return null;
        }
        $start = $picked[0][0];
        $last = $picked[count($picked) - 1];

        return [$start, mb_substr($words, $start, $last[0] + mb_strlen($last[1]) - $start)];
    }

    /** @return list<array{0: int, 1: string}> [letter offset, text] of each match */
    private static function runs(string $words, string $pattern): array
    {
        preg_match_all($pattern, $words, $m, PREG_OFFSET_CAPTURE);

        return array_map(fn (array $run) => [mb_strlen(substr($words, 0, $run[1])), $run[0]], $m[0]);
    }

    /** Where a part is in the words: at its own letter if it is still there, else where its letters are found */
    private static function locate(array $part, string $words): ?int
    {
        $text = (string) ($part['text'] ?? '');
        if ($text === '') {
            return null;
        }
        $length = mb_strlen($text);
        $at = (int) ($part['at'] ?? -1);
        if ($at >= 0 && mb_strtolower(mb_substr($words, $at, $length)) === mb_strtolower($text)) {
            return $at;
        }
        $found = mb_strpos($words, $text);
        if ($found === false) {
            $found = mb_stripos($words, $text);
        }

        return $found === false ? null : $found;
    }

    private static function squash(string $text): string
    {
        return trim((string) preg_replace(['/\s+/u', '/\s+([,.;])/u', '/,(?:\s*,)+/u'], [' ', '$1', ','], $text), " \t,;");
    }
}
