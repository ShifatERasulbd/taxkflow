<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One answer the AI Assistant may use. Only approved entries reach it; candidates are questions it could not answer
 * well, waiting for a reviewer (App\Services\AiAssistant\KnowledgeBase).
 */
class AssistantKnowledge extends Model
{
    public const CANDIDATE = 'candidate';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    protected $fillable = ['status', 'question', 'answer', 'source', 'source_url', 'reviewed_by', 'reviewed_at'];

    protected $casts = [
        'uses' => 'integer',
        'helpful' => 'integer',
        'reviewed_at' => 'datetime',
    ];

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** What the review page shows */
    public function toClient(): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'question' => $this->question,
            'answer' => $this->answer,
            'source' => $this->source,
            'uses' => $this->uses,
            'helpful' => $this->helpful,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
