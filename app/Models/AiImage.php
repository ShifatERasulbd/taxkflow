<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A picture someone made or found on AI Assistant: what they typed (idea), the search words or prompt it came from,
 * how it was made, where it came from (creator, licence, source, for openly licensed pictures), and their verdict
 * (rating, downloaded_at), which App\Services\AiAssistant\TasteLearner learns from. Only its owner sees it
 * (AiAssistantController); the file is on the uploads disk under ai-images/<user>/.
 * A picture the local image engine is still drawing is PENDING (no file yet; job_id is the engine's job) until
 * App\Services\AiAssistant\AssistantImageMaker::check() finds it READY or FAILED (with the reason in error).
 */
class AiImage extends Model
{
    public const PENDING = 'pending';

    public const READY = 'ready';

    public const FAILED = 'failed';

    protected $fillable = [
        'user_id',
        'status',
        'job_id',
        'error',
        'refined_from_id',
        'instruction',
        'idea',
        'prompt',
        'lettering',
        'enhancer',
        'style',
        'aspect',
        'width',
        'height',
        'seed',
        'model',
        'engine',
        'keywords',
        'taste_applied',
        'disk',
        'path',
        'mime',
        'size',
        'license',
        'creator',
        'source_url',
        'rating',
        'downloaded_at',
    ];

    protected $casts = [
        'keywords' => 'array',
        'taste_applied' => 'array',
        // The words the app set on it (App\Services\AiAssistant\Lettering::plan), or null
        'lettering' => 'array',
        'width' => 'integer',
        'height' => 'integer',
        'seed' => 'integer',
        'size' => 'integer',
        'rating' => 'integer',
        'downloaded_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function refinedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'refined_from_id');
    }

    /** The credit a licence asks for: "Picture by Jane Doe, CC BY 4.0, https://…" (null for images made without one) */
    public function attribution(): ?string
    {
        if ($this->license === null && $this->creator === null && $this->source_url === null) {
            return null;
        }

        $by = $this->creator !== null ? "Picture by {$this->creator}" : 'Picture by an unknown creator';

        return implode(', ', array_filter([$by, $this->license, $this->source_url])).'.';
    }

    /** What the page shows */
    public function toClient(): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status ?? self::READY,
            'error' => $this->error,
            'idea' => $this->idea,
            'prompt' => $this->prompt,
            'enhancer' => $this->enhancer,
            'style' => $this->style,
            'aspect' => $this->aspect,
            'width' => $this->width,
            'height' => $this->height,
            'seed' => $this->seed,
            'model' => $this->model,
            'engine' => $this->engine,
            'keywords' => $this->keywords ?? [],
            'taste_applied' => $this->taste_applied ?? [],
            'rating' => $this->rating,
            'refined_from_id' => $this->refined_from_id,
            'instruction' => $this->instruction,
            'license' => $this->license,
            'creator' => $this->creator,
            'source_url' => $this->source_url,
            'attribution' => $this->attribution(),
            'url' => "/api/ai/images/{$this->id}/file",
            'download_url' => "/api/ai/images/{$this->id}/file?download=1",
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
