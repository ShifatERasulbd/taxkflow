<?php

namespace App\Services\AiAssistant;

use App\Services\Writing\LocalModelWriter;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Looks a general question up on the web the way a person would, before the assistant answers it:
 *  1. Plan: what is asked about, and what to search for (WebQuestion's rules; for a question in another language, or
 *     one the rules can't read, the local model puts it into English search words).
 *  2. Search (WebSearch), and open the page named exactly what is asked about: for "HTM" that is the list of its
 *     meanings, which a search snippet leaves out.
 *  3. Analyse (WebAnalysis): every page scored for how much it is about the question; pages that aren't are left out,
 *     and the sentences that answer it are taken from those that are.
 *  4. Weak findings: the local model rephrases the search once ("who won the last world cup" → "FIFA World Cup"),
 *     and the better of the two is kept.
 * Only search words leave this server. The result says what was searched, what was found and how sure it is, so the
 * answer can show it and reviewers can see why an answer was given.
 */
final class WebResearch
{
    private const PAGES = 5;

    /** A plan takes 2-5 s; while the image engine is drawing (the CPU is busy) it can take longer */
    private const PLAN_SECONDS = 20;

    private const MIN_SECONDS = 6;

    private const PLAN_SYSTEM = <<<'TXT'
        You turn a question into a web search. Reply with JSON only.
        subject: what the question asks about, in English, the way an encyclopedia would title it. Translate it if needed. Keep names, abbreviations and numbers exactly as written; letters spelled out in another script are an English abbreviation. Empty when the question needs no facts from the web (small talk, a question about you, a request to write or do something).
        kind: "acronym" when they ask what an abbreviation stands for or means, "person" when they ask who someone is, "definition" when they ask what something is or means, else "general".
        query: up to six English search words that would find the answer.
        TXT;

    /** Worked examples: a small model follows the shape of an answer better than rules alone */
    private const PLAN_EXAMPLES = [
        ['ইউএন মানে কি?', '{"subject":"UN","kind":"acronym","query":"UN abbreviation"}'],
        ['রবীন্দ্রনাথ ঠাকুর কে ছিলেন?', '{"subject":"Rabindranath Tagore","kind":"person","query":"Rabindranath Tagore"}'],
        ['who won the last football world cup', '{"subject":"FIFA World Cup","kind":"general","query":"FIFA World Cup winners"}'],
        ['আপনি কেমন আছেন?', '{"subject":"","kind":"general","query":""}'],
    ];

    private const PLAN_SCHEMA = [
        'type' => 'object',
        'properties' => [
            'subject' => ['type' => 'string'],
            'kind' => ['type' => 'string', 'enum' => WebQuestion::KINDS],
            'query' => ['type' => 'string'],
        ],
        'required' => ['subject', 'kind', 'query'],
    ];

    /** How confidences compare: a second search is kept only when it does better */
    private const RANK = [WebAnalysis::NONE => 0, WebAnalysis::LOW => 1, WebAnalysis::MEDIUM => 2, WebAnalysis::HIGH => 3];

    public function __construct(
        private readonly WebSearch $web,
        private readonly LocalModelWriter $local,
    ) {
    }

    /**
     * The findings for a question: { searched, failed, question, queries, checked, sources, relevant, meanings,
     * confidence, planned_by: rules|ai, ms }. searched is false when there was nothing to search for (the search is
     * off, the question asks for no facts, or names nothing); failed is true when the search couldn't be reached.
     */
    public function research(string $message): array
    {
        $started = hrtime(true);
        $question = WebQuestion::parse($message);
        $plannedBy = 'rules';
        $query = $question['subject'];

        // "HTM full form" asks for facts without a question word; "write a leave letter" asks for none, and neither
        // does "can you help me write better?", which asks the assistant, not the web, and names nothing to look up
        $asksFacts = $this->web->worthSearching($message) || ($question['kind'] !== WebQuestion::GENERAL && $question['subject'] !== '');
        $asksAssistant = $question['kind'] === WebQuestion::GENERAL && $question['abbreviations'] === []
            && preg_match('/\b(?:can|could|would|will|do|did|should)\s+(?:you|u)\b/iu', $message) === 1
            && preg_match('/(?<=\s)\p{Lu}\p{Ll}+/u', $message) !== 1;
        if (! $this->web->enabled() || $question['about_assistant'] || ! $asksFacts || $asksAssistant) {
            return $this->result($question, [], [], WebAnalysis::analyze($question, []), $plannedBy, $started, searched: false);
        }

        // Another language, or nothing the rules could name: the model says what to search for
        if (! $question['latin'] || $query === '') {
            $plan = $this->plan($message);
            if ($plan !== null) {
                $question = WebQuestion::fromPlan($message, $plan['subject'], $plan['kind']);
                $query = $plan['query'] !== '' ? $plan['query'] : $question['subject'];
                $plannedBy = 'ai';
            } elseif (! $question['latin']) {
                // The model is off: the words in the Latin alphabet, if any ("HTM" in "HTM মানে কি?")
                $latin = WebQuestion::latinWords($message);
                $question = $latin !== '' ? WebQuestion::fromPlan($message, $latin, WebQuestion::GENERAL) : $question;
                $query = $latin;
            }
        }
        if (trim($query) === '' || $question['subject'] === '') {
            return $this->result($question, [], [], WebAnalysis::analyze($question, []), $plannedBy, $started, searched: false);
        }

        $queries = [$query];
        $pages = $this->find($question, $query);
        if ($pages === null) {
            return $this->result($question, $queries, [], WebAnalysis::analyze($question, []), $plannedBy, $started, failed: true);
        }
        $analysis = WebAnalysis::analyze($question, $pages);

        // Weak findings from the rules' search: the model rephrases it once, and the better findings are kept
        if (self::RANK[$analysis['confidence']] <= self::RANK[WebAnalysis::LOW] && $plannedBy === 'rules') {
            $plan = $this->plan($message);
            if ($plan !== null && $plan['query'] !== '' && mb_strtolower($plan['query']) !== mb_strtolower($query)) {
                $second = WebQuestion::fromPlan($message, $plan['subject'], $plan['kind']);
                $more = $this->find($second, $plan['query']);
                if ($more !== null && $second['subject'] !== '') {
                    $queries[] = $plan['query'];
                    $merged = self::merge($more, $pages);
                    $again = WebAnalysis::analyze($second, $merged);
                    if (self::RANK[$again['confidence']] > self::RANK[$analysis['confidence']]) {
                        [$question, $pages, $analysis, $plannedBy] = [$second, $merged, $again, 'ai'];
                    }
                }
            }
        }

        return $this->result($question, $queries, $pages, $analysis, $plannedBy, $started);
    }

    /**
     * The pages for a search, with the page named exactly what is asked about opened in full when the search didn't
     * bring it, or brought only its first line (a list of meanings). Null when the search couldn't be reached.
     */
    private function find(array $question, string $query): ?array
    {
        $pages = $this->web->pages($query, self::PAGES);
        if ($pages === null) {
            return null;
        }

        $subject = $question['subject'];
        $named = null;
        foreach ($pages as $i => $page) {
            if (self::plain($page['title']) === self::plain($subject)) {
                $named = $i;
                break;
            }
        }
        $short = $subject !== '' && count(preg_split('/\s+/u', $subject) ?: []) <= 6;
        $needed = $short && (
            // Found, but only as the first line of a list of meanings ("HTM may refer to:")
            ($named !== null && $pages[$named]['disambiguation'])
            // Not found, for a question about one thing ("what is jamdani?", "who is …", "full form of HTM")
            || ($named === null && $question['kind'] !== WebQuestion::GENERAL)
        );
        if ($needed) {
            $page = $this->web->titled($subject);
            if ($page !== null) {
                // The page named it goes first, in place of its search result
                if ($named !== null) {
                    unset($pages[$named]);
                }
                array_unshift($pages, $page);
            }
        }

        return array_values($pages);
    }

    /**
     * What the local model makes of a question: { subject, kind, query } in English, or null when it can't say (off,
     * slow, or an answer copied from its examples).
     */
    private function plan(string $message): ?array
    {
        if (! $this->local->enabled() || $this->local->knownDown()) {
            return null;
        }
        $seconds = min(self::PLAN_SECONDS, $this->local->secondsLeft());
        if ($seconds < self::MIN_SECONDS) {
            return null;
        }

        $messages = [['role' => 'system', 'content' => self::PLAN_SYSTEM]];
        foreach (self::PLAN_EXAMPLES as [$question, $answer]) {
            $messages[] = ['role' => 'user', 'content' => $question];
            $messages[] = ['role' => 'assistant', 'content' => $answer];
        }
        $messages[] = ['role' => 'user', 'content' => mb_substr(trim($message), 0, 400)];

        try {
            $response = $this->local->http($seconds)->post($this->local->url('/api/chat'), [
                'model' => $this->local->model(),
                'stream' => false,
                'keep_alive' => $this->local->keepAlive(),
                'format' => self::PLAN_SCHEMA,
                'messages' => $messages,
                // The same context size as the other assistant features, so the model is not reloaded between them
                'options' => ['temperature' => 0, 'num_predict' => 80, 'num_ctx' => 2048],
            ]);
        } catch (Throwable $e) {
            $this->local->noteFailure($e);
            Log::info('AI Assistant: the local model could not plan a web search ('.class_basename($e).').');

            return null;
        }
        if (! $response->successful()) {
            return null;
        }

        return self::readPlan((string) $response->json('message.content', ''), $message);
    }

    /** The model's plan, or null when it is unusable or copied from an example that is not this question */
    public static function readPlan(string $json, string $message): ?array
    {
        $data = json_decode(trim($json), true);
        if (! is_array($data)) {
            return null;
        }
        $tidy = fn (string $text, int $max) => mb_substr(trim((string) preg_replace('/\s+/u', ' ', $text), " \t\"'“”.,;:!?"), 0, $max);
        $plan = [
            'subject' => $tidy((string) ($data['subject'] ?? ''), 80),
            'kind' => in_array($data['kind'] ?? '', WebQuestion::KINDS, true) ? $data['kind'] : WebQuestion::GENERAL,
            'query' => $tidy((string) ($data['query'] ?? ''), 100),
        ];

        foreach (self::PLAN_EXAMPLES as [$question, $answer]) {
            $example = json_decode($answer, true);
            if ($plan['subject'] !== '' && mb_strtolower($plan['subject']) === mb_strtolower($example['subject']) && trim($message) !== $question) {
                Log::info('AI Assistant: the web search plan copied an example ("'.$plan['subject'].'"), so it was not used.');

                return null;
            }
        }
        // A question in English must share a word with what is searched for (no subject made up out of nothing)
        if (WebQuestion::isLatin($message) && $plan['subject'] !== '') {
            preg_match_all('/\p{L}{2,}/u', mb_strtolower($plan['subject'].' '.$plan['query']), $words);
            $asked = mb_strtolower($message);
            if (array_filter($words[0], fn (string $word) => mb_strlen($word) >= 3 && str_contains($asked, $word)) === []
                && array_filter($words[0], fn (string $word) => preg_match('/(?<![\p{L}])'.preg_quote($word, '/').'(?![\p{L}])/u', $asked) === 1) === []) {
                return null;
            }
        }

        return $plan;
    }

    /** Pages from two searches: the first search's first, each page once */
    private static function merge(array $first, array $second): array
    {
        $seen = [];
        $merged = [];
        foreach ([...$first, ...$second] as $page) {
            $key = mb_strtolower($page['url'] !== '' ? $page['url'] : $page['title']);
            if (! isset($seen[$key])) {
                $seen[$key] = true;
                $merged[] = $page;
            }
        }

        return array_slice($merged, 0, self::PAGES * 2);
    }

    private function result(array $question, array $queries, array $pages, array $analysis, string $plannedBy, int $started, bool $searched = true, bool $failed = false): array
    {
        return [
            'searched' => $searched && ! $failed,
            'failed' => $failed,
            'question' => $question,
            'queries' => $queries,
            'checked' => count($pages),
            'sources' => $analysis['sources'],
            'relevant' => $analysis['relevant'],
            'meanings' => $analysis['meanings'],
            'confidence' => $analysis['confidence'],
            'planned_by' => $plannedBy,
            'ms' => (int) ((hrtime(true) - $started) / 1_000_000),
        ];
    }

    private static function plain(string $text): string
    {
        $text = (string) preg_replace('/\s*\([^)]*\)\s*$/u', '', $text);

        return trim((string) preg_replace('/[^\p{L}\p{M}\d]+/u', ' ', mb_strtolower($text)));
    }
}
