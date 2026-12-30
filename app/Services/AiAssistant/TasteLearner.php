<?php

namespace App\Services\AiAssistant;

use App\Models\AiImage;
use App\Models\AiPreference;
use Illuminate\Support\Facades\DB;

/**
 * How AI Assistant learns each person's taste. Every image carries the style it was made in and the visual
 * qualities of its prompt (StyleVocabulary); a like scores them up, a dislike down, a download a little up, and
 * a "refine" request ("brighter, less busy") scores what it asks for up and what it turns down down. Once a
 * quality has been liked more than disliked (APPLY_AT), new prompts use it, and once disliked enough they avoid
 * it (TasteProfile). The page shows all of it under "What I've learned", where each can be forgotten.
 */
class TasteLearner
{
    public const LIKE = 2;

    public const DOWNLOAD = 1;

    public const ASKED = 1;

    /** Score at which a quality starts to shape new prompts (two likes, or a like and a download) */
    public const APPLY_AT = 3;

    public function profile(int $userId): TasteProfile
    {
        return new TasteProfile(
            AiPreference::query()->where('user_id', $userId)->where('score', '!=', 0)->orderByDesc('score')->orderBy('value')->get(),
            AiImage::query()->where('user_id', $userId)->whereNotNull('rating')->count(),
        );
    }

    /** A rating changed from $before to $after (1, -1 or null) */
    public function rated(AiImage $image, ?int $before, ?int $after): void
    {
        $delta = self::LIKE * (($after ?? 0) - ($before ?? 0));
        if ($delta !== 0) {
            $this->teach($image, $delta);
        }
    }

    /** The first download of an image: a quiet "I like this one" */
    public function downloaded(AiImage $image): void
    {
        $this->teach($image, self::DOWNLOAD);
    }

    /** A "refine" request: what it asks for, and what it turns down ("less dark", "no blur") */
    public function asked(int $userId, string $instruction): void
    {
        foreach (StyleVocabulary::signals($instruction, request: true) as $quality => $sign) {
            $this->bump($userId, AiPreference::QUALITY, $quality, $sign * self::ASKED);
        }
    }

    public function forget(int $userId, int $preferenceId): bool
    {
        return AiPreference::query()->where('user_id', $userId)->whereKey($preferenceId)->delete() > 0;
    }

    public function reset(int $userId): void
    {
        AiPreference::query()->where('user_id', $userId)->delete();
    }

    private function teach(AiImage $image, int $delta): void
    {
        DB::transaction(function () use ($image, $delta) {
            if ($image->style && $image->style !== 'auto') {
                $this->bump($image->user_id, AiPreference::STYLE, $image->style, $delta);
            }
            foreach ($image->keywords ?? [] as $quality) {
                if (StyleVocabulary::exists($quality)) {
                    $this->bump($image->user_id, AiPreference::QUALITY, $quality, $delta);
                }
            }
        });
    }

    /** Adds $delta to a score (a score back at 0 goes: nothing learned) */
    private function bump(int $userId, string $kind, string $value, int $delta): void
    {
        $preference = AiPreference::query()->firstOrCreate(['user_id' => $userId, 'kind' => $kind, 'value' => $value], ['score' => 0]);
        $preference->increment('score', $delta);
        if ($preference->score === 0) {
            $preference->delete();
        }
    }
}
