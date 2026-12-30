<?php

namespace App\Services\Subtasks;

use Illuminate\Support\Str;

/**
 * Text helpers for SubtaskPlanner: words, light English stemming, typo-tolerant matching, how alike
 * two step names are, and finding the steps a text spells out.
 */
final class Text
{
    /** Words that say nothing about the work */
    private const STOPWORDS = [
        'a', 'an', 'the', 'and', 'or', 'of', 'to', 'for', 'in', 'on', 'at', 'by', 'with', 'from', 'into', 'as',
        'is', 'are', 'be', 'it', 'its', 'this', 'that', 'these', 'those', 'we', 'our', 'my', 'your', 'their',
        'all', 'any', 'some', 'new', 'do', 'get', 'make', 'step', 'steps', 'task', 'tasks', 'sub', 'subtask',
        'subtasks', 'part', 'parts', 'phase', 'stage', 'please', 'also', 'up', 'out', 'about',
    ];

    /** Verbs a title's list of actions starts with ("Write, review and publish the newsletter") */
    private const VERBS = [
        'analyse', 'analyze', 'approve', 'arrange', 'assemble', 'audit', 'back', 'book', 'build', 'buy', 'calculate',
        'call', 'check', 'choose', 'clean', 'close', 'code', 'collect', 'compare', 'compile', 'complete', 'configure',
        'confirm', 'contact', 'create', 'cut', 'define', 'deliver', 'deploy', 'design', 'develop', 'discuss', 'document',
        'draft', 'edit', 'email', 'estimate', 'evaluate', 'export', 'file', 'film', 'finalise', 'finalize', 'find',
        'fix', 'follow', 'gather', 'hire', 'implement', 'import', 'inspect', 'install', 'integrate', 'interview',
        'invite', 'launch', 'list', 'load', 'map', 'measure', 'meet', 'migrate', 'monitor', 'negotiate', 'order',
        'organise', 'organize', 'outline', 'pack', 'pay', 'photograph', 'pick', 'plan', 'polish', 'post', 'prepare',
        'present', 'print', 'proofread', 'publish', 'purchase', 'record', 'refine', 'release', 'repair', 'replace',
        'report', 'research', 'review', 'schedule', 'select', 'send', 'set', 'setup', 'sew', 'share', 'ship', 'shoot',
        'sign', 'sketch', 'sort', 'stitch', 'submit', 'survey', 'test', 'train', 'translate', 'update', 'upload',
        'validate', 'verify', 'visit', 'write',
    ];

    /** The kind of step a word marks, for steps named by people: who does it, where an added one goes */
    private const KIND_WORDS = [
        'review' => ['review', 'approve', 'approval', 'feedback', 'sign', 'proofread', 'inspect', 'inspection', 'audit'],
        'test' => ['test', 'testing', 'qa', 'verify', 'verification', 'validate', 'validation', 'check', 'retest'],
        'deliver' => ['deliver', 'delivery', 'handover', 'hand', 'publish', 'share', 'send', 'submit', 'deploy',
            'deployment', 'release', 'launch', 'close', 'distribute', 'ship', 'present', 'live', 'documentation'],
        'plan' => ['plan', 'planning', 'define', 'scope', 'outline', 'requirement', 'brief', 'agenda', 'kickoff',
            'kick', 'clarify', 'estimate', 'prepare'],
        'research' => ['research', 'gather', 'collect', 'investigate', 'analyse', 'analyze', 'analysis', 'survey',
            'reproduce', 'study', 'explore', 'compare'],
    ];

    /** A bullet, number, letter, "Step 3:" or checkbox at the start of a line, then the item */
    private const BULLET = '/^(?<mark>[-*•·●▪◦‣–—>]|\[[ xX✓✔]?\]|[✓✔☐☑✅]|\(?\d{1,2}[.):]|\(?[a-zA-Z][.)]|step\s*\d{1,2}\s*[:.)\-–]?)\s+(?<text>\S.*)$/iu';

    /** Plain text from a description that may be HTML (the rich-text editor's <p>, <li>), one block per line */
    public static function plain(?string $text): string
    {
        $text = (string) $text;
        if ($text !== strip_tags($text)) {
            $text = preg_replace('~<li[^>]*>~i', "\n- ", $text);
            $text = preg_replace('~<br\s*/?>|</(?:p|div|h[1-6]|li|tr)>~i', "\n", $text);
            $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        return trim(preg_replace('/[ \t\x{00A0}]+/u', ' ', $text));
    }

    /** @return list<string> lowercase words */
    public static function words(string $text): array
    {
        return preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    public static function isStopword(string $word): bool
    {
        return in_array($word, self::STOPWORDS, true);
    }

    /** "planning", "planned", "plans" → "plan": a light English stemmer; other scripts stay as they are */
    public static function stem(string $word): string
    {
        $w = mb_strtolower($word);
        if (strlen($w) <= 3 || preg_match('/[^a-z]/', $w)) {
            return $w;
        }

        $suffixes = ['ations' => 'ate', 'ation' => 'ate', 'ments' => '', 'ment' => '', 'ings' => '', 'ing' => '',
            'ies' => 'y', 'ied' => 'y', 'ers' => '', 'er' => '', 'ed' => '', 'es' => '', 's' => ''];
        foreach ($suffixes as $suffix => $replacement) {
            if (str_ends_with($w, $suffix) && strlen($w) - strlen($suffix) >= 3) {
                if ($suffix === 's' && preg_match('/(?:ss|us|is)$/', $w)) {
                    break;
                }
                $w = substr($w, 0, -strlen($suffix)).$replacement;
                break;
            }
        }
        // "plann" → "plan", but "install" stays
        if (preg_match('/([b-df-hj-km-np-tv-z])\1$/', $w) && ! preg_match('/(?:ll|ss|zz)$/', $w)) {
            $w = substr($w, 0, -1);
        }

        return strlen($w) > 3 ? preg_replace('/e$/', '', $w) : $w;
    }

    /** @return list<string> the distinct stems of a text's meaningful words */
    public static function stems(string $text): array
    {
        $stems = [];
        foreach (self::words($text) as $word) {
            if (! self::isStopword($word)) {
                $stems[self::stem($word)] = true;
            }
        }

        return array_map('strval', array_keys($stems));
    }

    /** The same word apart from a typo or two ("panning" ≈ "planning"); only for longer words, where that is safe */
    public static function nearlySame(string $a, string $b): bool
    {
        $shorter = min(strlen($a), strlen($b));
        if ($shorter < 6 || abs(strlen($a) - strlen($b)) > 2) {
            return false;
        }

        return levenshtein($a, $b) <= ($shorter >= 9 ? 2 : 1);
    }

    /** 0…1: how alike two step names are — shared words, one name inside the other, or near-identical spelling */
    public static function similarity(string $a, string $b): float
    {
        $x = self::stems($a);
        $y = self::stems($b);
        if (! $x || ! $y) {
            return 0.0;
        }

        $common = count(array_intersect($x, $y));
        $jaccard = $common / count(array_unique(array_merge($x, $y)));
        $contained = $common === min(count($x), count($y)) ? 0.75 : 0.0;
        similar_text(mb_strtolower($a), mb_strtolower($b), $percent);

        return max($jaccard, $contained, $percent / 100);
    }

    /** What kind of step a name describes (review, test, deliver, plan, research), from its first telling word; null = ordinary work */
    public static function kindOf(string $name): ?string
    {
        static $byStem = null;
        if ($byStem === null) {
            $byStem = [];
            foreach (self::KIND_WORDS as $kind => $words) {
                foreach ($words as $word) {
                    $byStem[self::stem($word)] ??= $kind;
                }
            }
        }

        foreach (self::words($name) as $word) {
            if (isset($byStem[self::stem($word)])) {
                return $byStem[self::stem($word)];
            }
        }

        return null;
    }

    /** "Design and planning" → ["Design", "planning"]: a title's parts joined by and / & / , / + / then */
    public static function parts(string $title): array
    {
        $parts = preg_split('/\s*(?:,|&|\+|\/|\band then\b|\bthen\b|\band\b|\bplus\b)\s*/iu', $title) ?: [];

        return array_values(array_filter(array_map('trim', $parts), fn (string $p) => $p !== ''));
    }

    /**
     * "Write, review and publish the newsletter" → ["Write the newsletter", "Review the newsletter",
     * "Publish the newsletter"]: a title made of three or more actions. [] for any other title.
     *
     * @return list<string>
     */
    public static function actionList(string $title): array
    {
        $parts = self::parts($title);
        if (count($parts) < 3) {
            return [];
        }

        $firstWord = fn (string $part) => self::words($part)[0] ?? '';
        foreach ($parts as $part) {
            if (! in_array($firstWord($part), self::VERBS, true)) {
                return [];
            }
        }

        // The object the last action names is shared by the one-word actions before it
        $last = end($parts);
        $object = trim((string) preg_replace('/^\S+\s*/u', '', $last));

        return array_map(function (string $part) use ($object) {
            $step = str_word_count($part) === 1 && $object !== '' ? $part.' '.$object : $part;

            return Str::ucfirst($step);
        }, $parts);
    }

    /**
     * The steps a text spells out, ticked-off ones left out: bullet, numbered or checkbox lines;
     * "1) … 2) …"; "Steps: a, b, c"; and unless `$strict`, "first …, then …, finally …" or three or
     * more short lines. [] when it lists no steps.
     *
     * @return list<string>
     */
    public static function listItems(string $text, bool $strict = false): array
    {
        $text = self::plain($text);
        if ($text === '') {
            return [];
        }
        $lines = array_values(array_filter(array_map('trim', explode("\n", $text)), fn (string $l) => $l !== ''));

        $items = [];
        $bullets = 0;
        foreach ($lines as $line) {
            if (preg_match(self::BULLET, $line, $m)) {
                $bullets++;
                $text = $m['text'];
                $ticked = (bool) preg_match('/[xX✓✔☑✅]/u', $m['mark']);
                // "- [x] Order supplies": a checkbox after the bullet
                if (preg_match('/^\[(\s|[xX✓✔])?\]\s*(.*)$/u', $text, $box)) {
                    $ticked = trim($box[1] ?? '') !== '';
                    $text = $box[2];
                }
                if (! $ticked) {
                    $items[] = $text;
                }
            }
        }
        if ($bullets >= 2) {
            return self::tidy($items);
        }

        // "1) Collect data 2) Analyse 3) Write it up", numbered 1, 2, 3, … in order
        if (preg_match_all('/(?:^|\s)\(?(\d{1,2})[.)]\s+/u', $text, $m) >= 2 && $m[1] === array_map('strval', range(1, count($m[1])))) {
            $parts = preg_split('/(?:^|\s)\(?\d{1,2}[.)]\s+/u', $text);
            array_shift($parts); // the words before "1)"

            return self::tidy($parts);
        }

        if (preg_match('/\b(?:steps?|sub-?tasks?|tasks?|phases?|stages?)\s*:\s*(.+)$/ius', $text, $m)) {
            $items = preg_split('/\s*(?:[,;\n]|\band then\b|\bthen\b|\band\b)\s*/iu', $m[1]);
            if (count(array_filter($items, fn ($i) => trim($i) !== '')) >= 2) {
                return self::tidy($items);
            }
        }

        if ($strict) {
            return [];
        }

        // "First collect the data, then clean it, finally build the report"
        $markers = '/(?:^|[.;!?,]\s*|\s+)(?:and\s+)?then\b[,:]?\s*|(?:^|[.;!?,]\s*)(?:first(?:ly)?|next|after that|afterwards|finally|lastly|in the end)\b[,:]?\s*/iu';
        $parts = array_values(array_filter(array_map('trim', preg_split($markers, $text) ?: []), fn ($p) => str_word_count($p) >= 2));
        if (count($parts) >= 3 || (count($parts) === 2 && mb_strlen($text) <= 200)) {
            return self::tidy($parts);
        }

        // Three or more short lines, unless they read like "Client: ABC" details
        $short = array_filter($lines, fn (string $l) => mb_strlen($l) <= 100);
        $details = array_filter($lines, fn (string $l) => (bool) preg_match('/^[\p{L}\s]{1,20}:\s*\S/u', $l));
        if (count($lines) >= 3 && count($short) === count($lines) && count($details) * 2 < count($lines)) {
            return self::tidy($lines);
        }

        return [];
    }

    /** @return list<string> trimmed, without end punctuation, empties and repeats */
    private static function tidy(array $items): array
    {
        $out = [];
        foreach ($items as $item) {
            $item = trim(preg_replace('/\s+/u', ' ', (string) $item), " \t.;,:");
            if (mb_strlen($item) >= 2 && ! isset($out[mb_strtolower($item)])) {
                $out[mb_strtolower($item)] = Str::ucfirst($item);
            }
        }

        return array_values($out);
    }
}
