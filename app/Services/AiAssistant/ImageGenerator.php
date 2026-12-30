<?php

namespace App\Services\AiAssistant;

use App\Services\LocalEngines;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * AI Assistant's pictures:
 *  - Drawn on this server from the prompt by the local image engine (Stable Diffusion, tools/image-engine). A CPU takes
 *    minutes per picture, longer than a web request may wait, so a picture is handed in as a job (submit()), and
 *    AssistantImageMaker asks how far it got (job()) and takes the picture once it is done (jobImage()).
 *  - When local generation is switched off: an openly licensed picture found on the web through Openverse (find()),
 *    with its creator, licence and source. That is a picture search, not an AI. IMAGE_SEARCH_ENABLED=false switches it off.
 * Every picture is re-encoded here with ImageEditor before it is stored.
 */
class ImageGenerator
{
    private const MODEL = 'openverse';

    private const LOCAL_MODEL = 'stable-diffusion-v1-5';

    private const LOCAL_ENGINE = 'stable-diffusion';

    private const PAGE_SIZE = 20;

    /** Results tried before giving up, when a picture cannot be downloaded or read */
    private const TRIES = 6;

    private const MAX_BYTES = 10 * 1024 * 1024;

    private const CACHE_SECONDS = 3600;

    /** Either way of getting a picture is on, and PHP can read pictures */
    public function enabled(): bool
    {
        return ($this->localEnabled() || $this->searchEnabled()) && extension_loaded('gd');
    }

    /** The local image engine is switched on (whether it is running is known only by asking it) */
    public function localEnabled(): bool
    {
        return (bool) config('services.image_engine.enabled', true);
    }

    public function searchEnabled(): bool
    {
        return (bool) config('services.image_search.enabled', true);
    }

    /** No key: the search is free and public */
    public function keyed(): bool
    {
        return false;
    }

    public function engine(): string
    {
        return $this->localEnabled() ? self::LOCAL_ENGINE : self::MODEL;
    }

    /** id => label */
    public function models(): array
    {
        return $this->localEnabled()
            ? [self::LOCAL_MODEL => 'Stable Diffusion 1.5 (on this server)']
            : [self::MODEL => 'Openly licensed pictures from the web'];
    }

    public function defaultModel(): string
    {
        return $this->localEnabled() ? self::LOCAL_MODEL : self::MODEL;
    }

    /** Nothing waits: the search has no one-image-per-minute limit on this server */
    public function freeWait(): int
    {
        return 0;
    }

    /** For the page: { enabled, engine, keyed, models, default_model, free_wait, free_every } */
    public function toClient(): array
    {
        return [
            'enabled' => $this->enabled(),
            'engine' => $this->engine(),
            'keyed' => false,
            'models' => array_map(fn ($key, $label) => ['key' => $key, 'label' => $label], array_keys($this->models()), $this->models()),
            'default_model' => $this->defaultModel(),
            'free_wait' => 0,
            'free_every' => 0,
        ];
    }

    /**
     * Hands a picture to the local image engine to draw: { job, width, height, position, steps, model, engine }, where
     * width x height is the size it will really be (the engine keeps the shape and makes it smaller to fit its limit).
     * Null when local generation is switched off or GD is missing, so the caller can fall back to the web search.
     *
     * @param  string  $avoid  things to keep out of the picture ("hat" for "remove the hat")
     * @param  string  $mode  image, sketch (pencil look) or lineart (clean black lines): StyleVocabulary::engineMode
     *
     * @throws ImageGenerationException when the engine is unreachable or cannot accept the picture
     */
    public function submit(string $prompt, int $width, int $height, int $seed, string $avoid = '', string $mode = 'image'): ?array
    {
        if (! $this->localEnabled() || ! extension_loaded('gd')) {
            return null;
        }

        try {
            $response = Http::connectTimeout(3)->timeout(15)->acceptJson()
                ->post($this->engineUrl('/jobs'), array_filter([
                    'prompt' => mb_substr($prompt, 0, 1000),
                    'avoid' => mb_substr(trim($avoid), 0, 200),
                    'width' => $width,
                    'height' => $height,
                    'seed' => $seed,
                    'mode' => $mode !== 'image' ? $mode : '',
                ], fn ($value) => $value !== ''));
        } catch (ConnectionException $e) {
            Log::warning('AI Assistant: the local image engine could not be reached ('.class_basename($e).').');

            // On this PC the app starts the engine itself; it needs about a minute to load the model
            throw match (app(LocalEngines::class)->startForRequest()) {
                'started' => new ImageGenerationException('The image engine on this server was not running, so I have started it. It needs about a minute to get ready; please ask me again then.', 503, 60),
                'starting' => new ImageGenerationException('The image engine on this server is still starting up. Please ask me again in a minute.', 503, 60),
                default => new ImageGenerationException('The image generator on this server could not be reached. Ask your administrator to start it, then try again.', 503),
            };
        }

        if ($response->status() === 429) {
            throw new ImageGenerationException('Too many pictures are waiting to be drawn right now. Please ask again in a few minutes.', 429, 120);
        }
        if ($response->status() === 503) {
            throw new ImageGenerationException('The image engine on this server is still starting up. Please ask again in a minute.', 503, 60);
        }
        if (! $response->successful()) {
            Log::warning('AI Assistant: the local image engine answered '.$response->status().' to a new picture.');

            $detail = $response->json('detail');
            $message = $response->status() === 422 && is_string($detail) && trim($detail) !== ''
                ? mb_substr($detail, 0, 300)
                : 'The image generator could not accept this picture. Please try again.';

            throw new ImageGenerationException($message, $response->status());
        }

        $job = (string) $response->json('id', '');
        if ($job === '') {
            Log::warning('AI Assistant: the local image engine accepted a picture without returning a job id.');

            throw new ImageGenerationException('The image generator did not confirm the picture request. Please try again.', 502);
        }

        return [
            'job' => $job,
            'width' => (int) $response->json('width', $width),
            'height' => (int) $response->json('height', $height),
            'position' => (int) $response->json('position', 0),
            'steps' => (int) $response->json('steps', 0),
            'model' => self::LOCAL_MODEL,
            'engine' => self::LOCAL_ENGINE,
        ];
    }

    /**
     * How far a job got: { status, step, steps, position, error }. status: queued, running, done, failed, lost (the
     * engine does not know it: it was restarted) or unreachable (the engine is not answering right now).
     */
    public function job(string $id): array
    {
        $state = ['status' => 'unreachable', 'step' => 0, 'steps' => 0, 'position' => 0, 'error' => null];

        try {
            $response = Http::connectTimeout(3)->timeout(10)->acceptJson()->get($this->engineUrl('/jobs/'.rawurlencode($id)));
        } catch (Throwable) {
            return $state;
        }

        if ($response->status() === 404) {
            return ['status' => 'lost'] + $state;
        }
        if (! $response->successful()) {
            return $state;
        }

        $status = (string) $response->json('status', '');
        $error = $response->json('error');

        return [
            'status' => in_array($status, ['queued', 'running', 'done', 'failed'], true) ? $status : 'unreachable',
            'step' => (int) $response->json('step', 0),
            'steps' => (int) $response->json('steps', 0),
            'position' => (int) $response->json('position', 0),
            'error' => $error !== null ? mb_substr((string) $error, 0, 300) : null,
        ];
    }

    /** The picture of a finished job, as JPEG at $width x $height: { bytes, mime, extension, width, height }; null if unusable */
    public function jobImage(string $id, int $width, int $height): ?array
    {
        try {
            $response = Http::connectTimeout(3)->timeout(30)->accept('image/png')
                ->get($this->engineUrl('/jobs/'.rawurlencode($id).'/image'));
        } catch (Throwable) {
            return null;
        }

        $bytes = $response->body();
        if (! $response->successful() || $bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            return null;
        }

        return ImageEditor::fit($bytes, $width, $height);
    }

    /**
     * An openly licensed picture from the web for the words of $prompt, fitted to $width x $height: { bytes, mime,
     * extension, width, height, model, engine, query, license, creator, source_url, attribution }. The seed chooses
     * which result: another seed, another picture.
     *
     * @throws ImageGenerationException
     */
    public function find(string $prompt, int $width, int $height, int $seed): array
    {
        if (! $this->searchEnabled() || ! extension_loaded('gd')) {
            throw new ImageGenerationException('Picture search is switched off on this server, or the PHP GD extension is not installed.', 503);
        }

        $query = ImageQuery::from($prompt);
        $found = $this->search($query);
        if ($found === []) {
            throw new ImageGenerationException("No openly licensed picture was found for \"{$query}\". Try other words.", 422);
        }

        $start = $seed % count($found);
        $order = [...array_slice($found, $start), ...array_slice($found, 0, $start)];

        foreach (array_slice($order, 0, self::TRIES) as $picture) {
            $made = $this->fetch($picture, $width, $height);
            if ($made !== null) {
                return [...$made, 'model' => self::MODEL, 'engine' => self::MODEL, 'query' => $query];
            }
        }

        throw new ImageGenerationException("The pictures found for \"{$query}\" could not be used. Try other words.", 422);
    }

    private function engineUrl(string $path): string
    {
        return rtrim((string) config('services.image_engine.url', 'http://127.0.0.1:8100'), '/').$path;
    }

    /**
     * An https request to the web, using the app's CA bundle when PHP has no CA store of its own
     * (without it every https call fails with cURL error 60 and looks like "no internet")
     */
    private function web(int $timeout): PendingRequest
    {
        $request = Http::connectTimeout(8)->timeout($timeout)
            ->withUserAgent((string) config('services.image_search.user_agent'));

        $hasStore = (string) ini_get('curl.cainfo') !== '' || (string) ini_get('openssl.cafile') !== '';
        $bundle = resource_path('certs/cacert.pem');

        return ! $hasStore && is_file($bundle) ? $request->withOptions(['verify' => $bundle]) : $request;
    }

    /** @return list<array{url: string, title: string, creator: ?string, license: string, source: ?string}> */
    private function search(string $query): array
    {
        return Cache::remember('image-search:'.md5($query), self::CACHE_SECONDS, fn () => $this->query($query));
    }

    /** The search itself: openly licensed pictures only, with their licence and source */
    private function query(string $query): array
    {
        try {
            // Openverse often answers 502/504 on a first try and fine on the next, so one retry on a server error
            $response = $this->web(15)
                ->acceptJson()
                ->retry(2, 700, fn (Throwable $e) => $e instanceof RequestException && $e->response->serverError(), throw: false)
                ->get((string) config('services.image_search.url'), [
                    'q' => $query,
                    'page_size' => self::PAGE_SIZE,
                    'license_type' => 'commercial,modification',
                    'mature' => 'false',
                ]);
        } catch (ConnectionException $e) {
            Log::warning('AI Assistant: the picture search could not be reached: '.$e->getMessage());

            throw new ImageGenerationException('The web picture search could not be reached. Check the internet connection and try again.', 503);
        }

        if ($response->status() === 429) {
            throw new ImageGenerationException('The web picture search is busy right now. Please try again in a minute.', 429, 60);
        }
        if (! $response->successful()) {
            Log::warning('AI Assistant: the picture search answered '.$response->status());

            throw new ImageGenerationException('The web picture search is not available right now. Please try again later.', 503);
        }

        $pictures = [];
        foreach ((array) $response->json('results', []) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $url = (string) ($row['url'] ?? '');
            if (! preg_match('#^https://#i', $url)) {
                continue;
            }
            $pictures[] = [
                'url' => $url,
                'title' => trim((string) ($row['title'] ?? '')),
                'creator' => ((string) ($row['creator'] ?? '')) !== '' ? (string) $row['creator'] : null,
                'license' => $this->licence($row),
                'source' => ((string) ($row['foreign_landing_url'] ?? '')) !== '' ? (string) $row['foreign_landing_url'] : null,
            ];
        }

        return $pictures;
    }

    /** "CC BY-SA 4.0", "CC0", "Public domain": the licence as people read it */
    private function licence(array $row): string
    {
        $code = strtolower((string) ($row['license'] ?? ''));
        $version = (string) ($row['license_version'] ?? '');

        return match (true) {
            $code === 'cc0' => 'CC0',
            $code === 'pdm' => 'Public domain',
            default => trim('CC '.strtoupper($code).' '.$version),
        };
    }

    /** Downloads one picture and fits it; null when it cannot be used */
    private function fetch(array $picture, int $width, int $height): ?array
    {
        if (! $this->publicAddress($picture['url'])) {
            return null;
        }

        try {
            // No redirects: a redirect could lead to an address the check above did not look at
            $response = $this->web(20)
                ->withOptions(['allow_redirects' => false])
                ->accept('image/*')
                ->get($picture['url']);
        } catch (Throwable) {
            return null;
        }

        $body = $response->body();
        if (! $response->successful() || $body === '' || strlen($body) > self::MAX_BYTES) {
            return null;
        }

        $fitted = ImageEditor::fit($body, $width, $height);
        if ($fitted === null) {
            return null;
        }

        return [
            ...$fitted,
            'license' => $picture['license'],
            'creator' => $picture['creator'],
            'source_url' => $picture['source'],
            'attribution' => $this->attribution($picture),
        ];
    }

    /** "Picture by Jane Doe, CC BY 4.0, https://www.flickr.com/…" */
    private function attribution(array $picture): string
    {
        $by = $picture['creator'] !== null ? "Picture by {$picture['creator']}" : 'Picture by an unknown creator';

        return implode(', ', array_filter([$by, $picture['license'], $picture['source']])).'.';
    }

    /** The address is https and resolves only to public IPs; checked before anything is downloaded */
    private function publicAddress(string $url): bool
    {
        if (strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https') {
            return false;
        }

        $host = (string) parse_url($url, PHP_URL_HOST);
        if ($host === '') {
            return false;
        }

        $addresses = gethostbynamel($host);
        if ($addresses === false || $addresses === []) {
            return false;
        }

        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return false;
            }
        }

        return true;
    }
}
