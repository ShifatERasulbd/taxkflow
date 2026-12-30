<?php

namespace App\Services\AiAssistant;

use App\Models\AssistantKnowledge;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use SimpleXMLElement;
use Throwable;

/**
 * Collects items from the sources in config/ai_sources.php (RSS feeds and JSON endpoints). Each item becomes an
 * approved knowledge entry: its title is the question, and its short summary plus the link is the answer. Full
 * article text is never stored, and only the configured hosts are fetched or linked.
 */
final class SourceCollector
{
    private const TIMEOUT = 15;

    private const EXCERPT = 500;

    /** Runs every enabled source. Returns the number of items saved, by source name. */
    public function run(): array
    {
        $saved = [];
        foreach ((array) config('ai_sources.sources', []) as $name => $source) {
            if (! empty($source['enabled'])) {
                $saved[$name] = $this->collect((string) ($source['url'] ?? ''), $source);
            }
        }

        return $saved;
    }

    /** Removes collected items not refreshed recently. Returns how many were removed. */
    public function prune(): int
    {
        return AssistantKnowledge::query()
            ->where('source', 'collected')
            ->where('reviewed_at', '<', now()->subDays((int) config('ai_sources.keep_days', 30)))
            ->delete();
    }

    private function collect(string $url, array $source): int
    {
        if (! $this->allowedHost($url)) {
            Log::warning('AI Assistant: a source is not on the allowed hosts', ['url' => $url]);

            return 0;
        }

        try {
            $response = Http::timeout(self::TIMEOUT)
                ->withUserAgent((string) config('ai_sources.user_agent'))
                ->get($url);

            if (! $response->successful()) {
                Log::warning('AI Assistant: a source answered '.$response->status(), ['url' => $url]);

                return 0;
            }

            $items = match ($source['type'] ?? '') {
                'rss' => $this->rssItems($response->body()),
                'json' => $this->jsonItems((array) $response->json(), $source),
                default => [],
            };
        } catch (Throwable $e) {
            Log::info('AI Assistant: a source could not be read ('.class_basename($e).').', ['url' => $url]);

            return 0;
        }

        $saved = 0;
        foreach (array_slice($items, 0, (int) ($source['limit'] ?? 20)) as $item) {
            if ($item['title'] === '' || ! $this->allowedHost($item['link'])) {
                continue;
            }

            $existing = AssistantKnowledge::query()->where('source_url', $item['link'])->first();
            if ($existing?->status === AssistantKnowledge::REJECTED) {
                continue; // a reviewer removed it; do not bring it back
            }

            AssistantKnowledge::query()->updateOrCreate(
                ['source_url' => $item['link']],
                [
                    'status' => AssistantKnowledge::APPROVED,
                    'question' => mb_substr($item['title'], 0, 1000),
                    'answer' => $this->answer($item),
                    'source' => 'collected',
                    'reviewed_at' => now(),
                ],
            );
            $saved++;
        }

        return $saved;
    }

    /** RSS 2.0 items and Atom entries: [{ title, link, summary }] */
    private function rssItems(string $xml): array
    {
        try {
            $feed = new SimpleXMLElement($xml, LIBXML_NOCDATA | LIBXML_NONET);
        } catch (Throwable) {
            return [];
        }

        $entries = array_merge($feed->xpath('//item') ?: [], $feed->xpath('//*[local-name()="entry"]') ?: []);

        $items = [];
        foreach ($entries as $entry) {
            $link = (string) $entry->link;
            if ($link === '' && isset($entry->link['href'])) {
                $link = (string) $entry->link['href']; // Atom
            }
            $summary = (string) $entry->description ?: (string) $entry->summary;

            $items[] = [
                'title' => $this->plain((string) $entry->title),
                'link' => trim($link),
                'summary' => $this->plain($summary),
            ];
        }

        return $items;
    }

    /** A JSON list, read with the field names given in the source's config */
    private function jsonItems(array $data, array $source): array
    {
        // The list is at the path in `items`, or the whole response when no path is given
        $list = isset($source['items']) ? data_get($data, $source['items'], []) : $data;

        $items = [];
        foreach ((array) $list as $row) {
            if (! is_array($row)) {
                continue;
            }
            $items[] = [
                'title' => $this->plain((string) data_get($row, $source['title'] ?? 'title', '')),
                'link' => trim((string) data_get($row, $source['link'] ?? 'url', '')),
                'summary' => $this->plain((string) data_get($row, $source['summary'] ?? 'summary', '')),
            ];
        }

        return $items;
    }

    /** The answer kept for an item: its summary, a short excerpt, and where it came from */
    private function answer(array $item): string
    {
        $excerpt = mb_substr($item['summary'], 0, self::EXCERPT);

        return trim($excerpt.' Source: '.$item['link']);
    }

    /** Whether a link points to a host the collector may use: the sources' hosts, plus the extra allowed hosts */
    private function allowedHost(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($host === '' || ! preg_match('#^https?://#i', $url)) {
            return false;
        }

        return in_array($host, $this->hosts(), true);
    }

    /** @return list<string> */
    private function hosts(): array
    {
        $hosts = array_map('strtolower', (array) config('ai_sources.allowed_hosts', []));
        foreach ((array) config('ai_sources.sources', []) as $source) {
            if (! empty($source['enabled'])) {
                $hosts[] = strtolower((string) parse_url((string) ($source['url'] ?? ''), PHP_URL_HOST));
            }
        }

        return array_values(array_unique(array_filter($hosts)));
    }

    /** Plain text: no tags, no HTML entities, trimmed */
    private function plain(string $value): string
    {
        return trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
