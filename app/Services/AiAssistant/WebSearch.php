<?php

namespace App\Services\AiAssistant;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Web search for what the assistant doesn't know (config services.web_search):
 *  - pages(): what a search finds for the assistant's questions, read and scored by WebResearch before anything is
 *    answered. With a Brave Search API key it searches the whole web; without one, Wikipedia. worthSearching() says
 *    which questions ask for facts ("what is jamdani?", "এইচটিএম মানে কি?"), not for "write a leave letter".
 *  - titled(): the page with an exact title, in full ("HTM": the list of its meanings).
 *  - lookup(): what one thing is ("jamdani", "Didot"), from its Wikipedia page, for the picture maker.
 * Only the search words leave this server, and only text comes back: titles, short texts and links. The server never
 * opens the links a search returns.
 */
final class WebSearch
{
    private const RESULTS = 5;

    /** A question that asks for facts: "what is …", "who was …", "tell me about …", "… ?" */
    private const FACTUAL = '/^\s*(?:what|who|whom|whose|where|when|which|why|how\s+(?:many|much|old|big|tall|far|long|does|do|did|is|are|was|were)|is|are|was|were|does|did|tell\s+me\s+(?:something\s+)?about|define|meaning\s+of|explain|history\s+of)\b|\?\s*$/iu';

    /** The same in Bengali: কি / কী (what), কে (who), কোথায় (where), কখন (when), কেন (why), কিভাবে (how), মানে / অর্থ (meaning) … */
    private const FACTUAL_BN = '/(?:^|\s)(?:কি|কী|কে|কারা|কাকে|কার|কোথায়|কোথা|কখন|কবে|কেন|কিভাবে|কীভাবে|কত|কতো|কোন|কোনটি|মানে|অর্থ|পূর্ণরূপ)(?=[\s?।!.]|$)|[?।]\s*$/u';

    /** Asks for something to be written or made, which an encyclopedia doesn't help with */
    private const NOT_FACTUAL = '/^\s*(?:please\s+)?(?:(?:can|could|would)\s+you\s+)?(?:write|draft|compose|create|make|draw|generate|translate|rewrite|fix|send|remind|schedule|assign)\b/iu';

    /** A Wikipedia page that lists other pages of the same name */
    private const DISAMBIGUATION = '/topics referred to by the same term|disambiguation/iu';

    /** Kept this long: what a thing is doesn't change from day to day */
    private const KEEP_FOUND = 7 * 86400;

    private const KEEP_MISSING = 86400;

    /** Set while Wikipedia has asked to wait (HTTP 429): nothing is asked of it until then */
    private const PAUSE_KEY = 'ai-assistant:wikipedia-paused';

    public function enabled(): bool
    {
        return filter_var(config('services.web_search.enabled', true), FILTER_VALIDATE_BOOL);
    }

    /** Whether a key for the whole web is set (else Wikipedia is searched) */
    public function wholeWeb(): bool
    {
        return (string) config('services.web_search.key') !== '';
    }

    /**
     * Whether a question asks for facts the web can give ("what is jamdani?", "এইচটিএম মানে কি?"), not for something
     * to be written or made ("write a leave letter"). With a key for the whole web, every such question is.
     */
    public function worthSearching(string $question): bool
    {
        if (preg_match(self::NOT_FACTUAL, $question) === 1) {
            return false;
        }

        return $this->wholeWeb() || preg_match(self::FACTUAL, $question) === 1 || preg_match(self::FACTUAL_BN, $question) === 1;
    }

    /**
     * The pages a search finds for $query, best first, each with the whole of its introduction (WebResearch reads
     * them for the sentences that answer the question): [{ title, description, summary, url, disambiguation }].
     * From the whole web when a key is set (a page's summary is then its search snippet), else from Wikipedia. Kept
     * for a day, so the same question asked again costs no request. Null when the search can't be reached.
     *
     * @return list<array{title: string, description: string, summary: string, url: string, disambiguation: bool}>|null
     */
    public function pages(string $query, int $limit = self::RESULTS): ?array
    {
        $query = trim((string) preg_replace('/\s+/u', ' ', $query));
        if (! $this->enabled() || $query === '') {
            return [];
        }

        $key = 'ai-assistant:pages:'.md5(($this->wholeWeb() ? 'web|' : 'wiki|').mb_strtolower($query).'|'.$limit);
        $kept = $this->cached($key);
        if (is_array($kept)) {
            return $kept['pages'] ?? [];
        }

        $pages = $this->wholeWeb() ? $this->bravePages($query, $limit) : $this->articles($query, $limit);
        if ($pages !== null) {
            $this->keep($key, ['pages' => $pages], self::KEEP_MISSING);
        }

        return $pages;
    }

    /**
     * The Wikipedia page with this exact title (after redirects), with up to 4000 characters of its text: for a list
     * of pages of the same name ("HTM may refer to: …") that is the list itself, which its introduction leaves out.
     * Null when there is no such page or Wikipedia can't be reached. Kept for a week.
     *
     * @return array{title: string, description: string, summary: string, text: string, url: string, disambiguation: bool}|null
     */
    public function titled(string $title): ?array
    {
        $title = trim((string) preg_replace('/\s+/u', ' ', $title), " \t\"'“”‘’.,;:!?");
        if (! $this->enabled() || $title === '' || mb_strlen($title) > 120) {
            return null;
        }

        $key = 'ai-assistant:titled:'.md5($title);
        $kept = $this->cached($key);
        if (is_array($kept)) {
            return $kept['page'] ?? null;
        }
        if ($this->cached(self::PAUSE_KEY) !== null) {
            return null;
        }

        try {
            $response = $this->http(8)->get($this->wiki('/w/api.php'), [
                'action' => 'query',
                'format' => 'json',
                'formatversion' => 2,
                'redirects' => 1,
                'titles' => $title,
                'prop' => 'extracts|description|pageprops|info',
                'explaintext' => 1,
                'exchars' => 4000,
                'ppprop' => 'disambiguation',
                'inprop' => 'url',
            ]);
        } catch (Throwable $e) {
            Log::info('AI Assistant: Wikipedia could not be reached ('.class_basename($e).').');

            return null;
        }
        if (in_array($response->status(), [429, 503], true)) {
            $this->pause($response);

            return null;
        }
        if (! $response->successful()) {
            return null;
        }

        $page = $response->json('query.pages.0');
        $found = null;
        if (is_array($page) && empty($page['missing']) && empty($page['invalid'])) {
            $text = trim($this->text($page['extract'] ?? ''));
            // The introduction: the text before the first section heading ("== Computing ==")
            $intro = trim((string) preg_split('/\n\s*==/u', $text)[0]);
            $found = [
                'title' => $this->text($page['title'] ?? $title),
                'description' => $this->text($page['description'] ?? ''),
                'summary' => trim((string) preg_replace('/\s+/u', ' ', $intro)),
                'text' => $text,
                'url' => (string) ($page['fullurl'] ?? $this->wiki('/wiki/'.rawurlencode(str_replace(' ', '_', $title)))),
                'disambiguation' => isset($page['pageprops']['disambiguation']) || preg_match(self::DISAMBIGUATION, (string) ($page['description'] ?? '')) === 1,
            ];
        }
        $this->keep($key, ['page' => $found], $found !== null ? self::KEEP_FOUND : self::KEEP_MISSING);

        return $found;
    }

    /**
     * What one thing is, from its Wikipedia page: { title, description, summary (its introduction), url }, or null
     * when there is no page about it. A list of pages of the same name doesn't count. $hint is searched with the term
     * but need not be in the title ("Supreme" + "logo" finds "Supreme (brand)", not the Supreme Court). Kept for a
     * week (a day when nothing was found).
     *
     * @return array{title: string, description: string, summary: string, url: string}|null
     */
    public function lookup(string $term, string $hint = ''): ?array
    {
        $term = trim((string) preg_replace('/\s+/u', ' ', $term), " \t\"'“”‘’.,;:!?");
        if (! $this->enabled() || $term === '' || mb_strlen($term) > 80) {
            return null;
        }

        $key = 'ai-assistant:lookup:'.md5(mb_strtolower($term.'|'.$hint));
        $kept = $this->cached($key);
        if (is_array($kept)) {
            return $kept['page'] ?? null;
        }

        $page = $this->page($term, trim($hint));
        if ($page !== false) {
            $this->keep($key, ['page' => $page], $page !== null ? self::KEEP_FOUND : self::KEEP_MISSING);
        }

        return $page ?: null;
    }

    // ---- Brave ------------------------------------------------------------------------------------------------------

    private function brave(string $query): array
    {
        try {
            $response = $this->http(10)
                ->withHeaders(['X-Subscription-Token' => (string) config('services.web_search.key')])
                ->get((string) config('services.web_search.url'), [
                    'q' => mb_substr($query, 0, 400),
                    'count' => self::RESULTS,
                    'safesearch' => 'moderate',
                ]);

            if (! $response->successful()) {
                Log::warning('AI Assistant: the web search answered '.$response->status());

                return [];
            }

            $results = [];
            foreach ((array) $response->json('web.results', []) as $item) {
                $url = (string) ($item['url'] ?? '');
                if (! preg_match('#^https?://#i', $url)) {
                    continue;
                }
                $results[] = [
                    'title' => $this->text($item['title'] ?? ''),
                    'url' => $url,
                    'snippet' => $this->text($item['description'] ?? ''),
                ];
            }

            return array_slice($results, 0, self::RESULTS);
        } catch (Throwable $e) {
            Log::info('AI Assistant: the web search failed ('.class_basename($e).').');

            return [];
        }
    }

    /** Brave's results as pages: a result's snippet is all there is of its text */
    private function bravePages(string $query, int $limit): ?array
    {
        return array_slice(array_map(fn (array $r) => [
            'title' => $r['title'],
            'description' => '',
            'summary' => $r['snippet'],
            'url' => $r['url'],
            'disambiguation' => false,
        ], $this->brave($query)), 0, $limit);
    }

    // ---- Wikipedia --------------------------------------------------------------------------------------------------

    /**
     * The page about $term: one whose title is the term ("Jamdani", "Supreme (brand)"), searched for as it is and then
     * with the hint. Failing that, a page that mentions it ("Levi Strauss & Co." for "Levi's"), from the search with
     * the hint first, which says what kind of thing is meant. Null when there is none. False when Wikipedia couldn't
     * be reached (not kept, so it is asked again next time).
     */
    private function page(string $term, string $hint): array|null|false
    {
        $wanted = self::plain($term);
        $mentions = [];
        foreach (array_values(array_unique(array_filter([$term, $hint !== '' ? $term.' '.$hint : '']))) as $n => $query) {
            $pages = $this->articles($query, 5);
            if ($pages === null) {
                return false;
            }
            foreach ($pages as $page) {
                if ($page['disambiguation'] || $page['summary'] === '') {
                    continue;
                }
                $title = self::plain((string) preg_replace('/\s*\([^)]*\)\s*$/u', '', $page['title']));
                if ($title !== '' && $title === $wanted) {
                    return $this->found($page);
                }
                $mentions[$n] ??= str_contains(self::plain($page['summary']), $wanted) ? $page : null;
            }
        }
        krsort($mentions);
        $mention = array_values(array_filter($mentions))[0] ?? null;

        return $mention !== null ? $this->found($mention) : null;
    }

    private function found(array $page): array
    {
        return [
            'title' => $page['title'],
            'description' => $page['description'],
            'summary' => self::sentences($page['summary'], 1000),
            'url' => $page['url'],
        ];
    }

    /**
     * The articles Wikipedia finds for $query, best first, each with its whole introduction (what a thing looks like
     * is often in its later sentences): [{ title, description, summary, url, disambiguation }]. One request for all
     * of it. Null when Wikipedia can't be reached, or asked to wait (then nothing is asked until the time it gave).
     */
    private function articles(string $query, int $limit): ?array
    {
        if ($this->cached(self::PAUSE_KEY) !== null) {
            return null;
        }

        try {
            $response = $this->http(8)->get($this->wiki('/w/api.php'), [
                'action' => 'query',
                'format' => 'json',
                'formatversion' => 2,
                'redirects' => 1,
                'generator' => 'search',
                'gsrsearch' => mb_substr($query, 0, 200),
                'gsrlimit' => $limit,
                'gsrnamespace' => 0,
                'prop' => 'extracts|description|pageprops|info',
                'exintro' => 1,
                'explaintext' => 1,
                'exlimit' => 'max',
                'ppprop' => 'disambiguation',
                'inprop' => 'url',
            ]);
        } catch (Throwable $e) {
            Log::info('AI Assistant: Wikipedia could not be reached ('.class_basename($e).').');

            return null;
        }
        if (in_array($response->status(), [429, 503], true)) {
            $this->pause($response);

            return null;
        }
        if (! $response->successful()) {
            Log::warning('AI Assistant: Wikipedia answered '.$response->status());

            return null;
        }

        $pages = (array) $response->json('query.pages', []);
        usort($pages, fn ($a, $b) => ((int) ($a['index'] ?? 99)) <=> ((int) ($b['index'] ?? 99)));

        return array_map(fn (array $page) => [
            'title' => $this->text($page['title'] ?? ''),
            'description' => $this->text($page['description'] ?? ''),
            'summary' => trim((string) preg_replace('/\s+/u', ' ', $this->text($page['extract'] ?? ''))),
            'url' => (string) ($page['fullurl'] ?? $this->wiki('/wiki/'.rawurlencode(str_replace(' ', '_', (string) ($page['title'] ?? ''))))),
            'disambiguation' => isset($page['pageprops']['disambiguation']) || preg_match(self::DISAMBIGUATION, (string) ($page['description'] ?? '')) === 1,
        ], array_values(array_filter($pages, 'is_array')));
    }

    /** Too many requests: nothing is asked of Wikipedia for as long as it says (at least 5 seconds; a minute when it doesn't say) */
    private function pause(Response $response): void
    {
        $wait = (int) $response->header('Retry-After');
        $this->keep(self::PAUSE_KEY, ['until' => time()], min(600, max(5, $wait > 0 ? $wait : 60)));
        Log::warning('AI Assistant: Wikipedia asked to wait ('.$response->status().'). Setting a contact in WEB_SEARCH_USER_AGENT raises its limit.');
    }

    private function wiki(string $path): string
    {
        return rtrim((string) config('services.web_search.wikipedia', 'https://en.wikipedia.org'), '/').$path;
    }

    // ---- helpers ----------------------------------------------------------------------------------------------------

    /** A request with a user agent, and the app's CA bundle when PHP has no CA store of its own */
    private function http(int $timeout): PendingRequest
    {
        $request = Http::connectTimeout(4)->timeout($timeout)->acceptJson()
            ->withUserAgent((string) config('services.web_search.user_agent', 'TaskManagerAssistant/1.0 (self-hosted)'));
        $bundle = resource_path('certs/cacert.pem');
        $hasStore = (string) ini_get('curl.cainfo') !== '' || (string) ini_get('openssl.cafile') !== '';

        return ! $hasStore && is_file($bundle) ? $request->withOptions(['verify' => $bundle]) : $request;
    }

    /** The first sentences of a text, up to $max characters */
    private static function sentences(string $text, int $max): string
    {
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        $cut = mb_substr($text, 0, $max);
        $end = max((int) mb_strrpos($cut, '. '), (int) mb_strrpos($cut, '.'));

        return $end > $max / 3 ? mb_substr($cut, 0, $end + 1) : rtrim($cut).'…';
    }

    private static function plain(string $text): string
    {
        return trim((string) preg_replace('/[^\p{L}\d]+/u', ' ', mb_strtolower(str_replace('_', ' ', $text))));
    }

    /** The cache only saves a request: when it isn't usable, the search is simply made again */
    private function cached(string $key): mixed
    {
        try {
            return Cache::get($key);
        } catch (Throwable) {
            return null;
        }
    }

    private function keep(string $key, array $value, int $seconds): void
    {
        try {
            Cache::put($key, $value, $seconds);
        } catch (Throwable) {
            // Not kept: asked again next time
        }
    }

    /** Plain text from a search snippet: no tags, no HTML entities */
    private function text(mixed $value): string
    {
        return trim(html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
