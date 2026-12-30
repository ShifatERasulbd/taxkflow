<?php

namespace App\Services\AiAssistant;

use App\Models\AiPreference;
use Illuminate\Support\Collection;

/**
 * What AI Assistant has learned about one person's taste (TasteLearner), and what that means for a new prompt.
 */
class TasteProfile
{
    /** Most liked qualities one prompt takes, and most it steers away from */
    private const MAX_LIKES = 4;

    private const MAX_AVOID = 3;

    /** @param Collection<int, AiPreference> $preferences highest score first */
    public function __construct(private readonly Collection $preferences, private readonly int $rated)
    {
    }

    /**
     * For a new prompt: [likes, avoid]. Likes are the person's best-scored qualities that suit the idea: none the
     * idea already has or contradicts ("at night" keeps "bright and airy" out), no two that clash, and no medium
     * ("watercolour") when a style was picked, since the style decides that.
     */
    public function forPrompt(string $style, string $idea): array
    {
        $inIdea = StyleVocabulary::extract($idea);
        $likes = $this->qualities()
            ->filter(fn (AiPreference $p) => $p->score >= TasteLearner::APPLY_AT)
            ->pluck('value')
            ->reject(fn (string $q) => $style !== 'auto' && StyleVocabulary::group($q) === 'medium')
            ->values()
            ->all();
        $likes = array_slice(StyleVocabulary::withoutClashes($likes, $inIdea), 0, self::MAX_LIKES);

        $avoid = $this->qualities()
            ->filter(fn (AiPreference $p) => $p->score <= -TasteLearner::APPLY_AT)
            ->sortBy('score')
            ->pluck('value')
            // Asked for in the idea itself: the idea wins
            ->reject(fn (string $q) => in_array($q, $inIdea, true))
            ->take(self::MAX_AVOID)
            ->values()
            ->all();

        return [$likes, $avoid];
    }

    /** The style picked most often in liked images, once it has been liked enough */
    public function favouriteStyle(): ?string
    {
        $best = $this->preferences->first(fn (AiPreference $p) => $p->kind === AiPreference::STYLE && $p->score >= TasteLearner::APPLY_AT);

        return $best && isset(StyleVocabulary::STYLES[$best->value]) ? $best->value : null;
    }

    /**
     * For the page: { likes, dislikes: [{ id, kind, value, label, score, active }], favourite_style, rated }.
     * `active`: strong enough to shape new prompts; weaker ones are still being learned.
     */
    public function toClient(): array
    {
        $row = fn (AiPreference $p) => [
            'id' => $p->id,
            'kind' => $p->kind,
            'value' => $p->value,
            'label' => $p->kind === AiPreference::STYLE ? (StyleVocabulary::STYLES[$p->value]['label'] ?? $p->value).' style' : $p->value,
            'group' => $p->kind === AiPreference::STYLE ? 'style' : StyleVocabulary::group($p->value),
            'score' => $p->score,
            'active' => abs($p->score) >= TasteLearner::APPLY_AT,
        ];

        return [
            'likes' => $this->preferences->filter(fn (AiPreference $p) => $p->score > 0)->map($row)->values()->all(),
            'dislikes' => $this->preferences->filter(fn (AiPreference $p) => $p->score < 0)->sortBy('score')->map($row)->values()->all(),
            'favourite_style' => $this->favouriteStyle(),
            'rated' => $this->rated,
            'apply_at' => TasteLearner::APPLY_AT,
        ];
    }

    /** @return Collection<int, AiPreference> */
    private function qualities(): Collection
    {
        return $this->preferences->filter(fn (AiPreference $p) => $p->kind === AiPreference::QUALITY && StyleVocabulary::exists($p->value));
    }
}
