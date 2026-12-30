<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Something AI Assistant has learned about one person's taste: a style preset (kind "style", e.g. "product") or a
 * visual quality (kind "quality", e.g. "soft lighting"), scored up by likes and downloads and down by dislikes
 * (App\Services\AiAssistant\TasteLearner).
 */
class AiPreference extends Model
{
    public const STYLE = 'style';

    public const QUALITY = 'quality';

    protected $fillable = ['user_id', 'kind', 'value', 'score'];

    protected $casts = ['score' => 'integer'];
}
