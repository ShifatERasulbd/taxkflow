<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A question someone asked the AI Assistant, the reply it got (engine: ai, knowledge, web, image or rules), the
 * approved answer behind it when there was one, what the web research did for it (research, see
 * AssistantAnswerer::researchMeta) and the person's rating (1 helpful, -1 not helpful).
 */
class AssistantQuestion extends Model
{
    protected $fillable = ['user_id', 'question', 'reply', 'engine', 'knowledge_id', 'research', 'rating'];

    protected $casts = ['rating' => 'integer', 'research' => 'array'];
}
