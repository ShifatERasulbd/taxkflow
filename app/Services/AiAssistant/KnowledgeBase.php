<?php

namespace App\Services\AiAssistant;

use App\Models\AssistantKnowledge;
use App\Models\AssistantQuestion;

/**
 * What the AI Assistant has learned from reviewers and from people's ratings. Approved answers are found by the words
 * they share with a question and given to the model as known answers. Questions it could not answer well, and replies
 * people rated not helpful, wait as candidates for a reviewer. Nothing becomes usable until a reviewer approves it.
 */
final class KnowledgeBase
{
    /** Share of a question's words an entry must contain to be used */
    public const MIN_COVERAGE = 0.5;

    private const SEARCH_LIMIT = 500;

    private const STOP = [
        'what', 'when', 'where', 'which', 'who', 'why', 'how', 'the', 'and', 'for', 'with', 'this', 'that', 'your',
        'you', 'are', 'does', 'can', 'could', 'would', 'should', 'please', 'about', 'into', 'have', 'has', 'there',
        'their', 'them', 'they', 'its', 'tell', 'let', 'got', 'get', 'any', 'some', 'want', 'need', 'know',
    ];

    /**
     * Approved entries that match a question, best first: [{ entry, coverage, direct }]. Coverage is the share of the
     * question's words the entry (its question and answer) contains. direct: the entry answers the same question, so
     * it may be given as written: its own question has every word of this one, and this one at least half of its
     * words. Words found only in an entry's answer never make it direct ("what does HTM assistant mean" is not
     * answered by an entry that happens to say "HTM assistant").
     *
     * @return list<array{entry: AssistantKnowledge, coverage: float, direct: bool}>
     */
    public function find(string $question, int $limit = 3): array
    {
        $words = self::words($question);
        if ($words === []) {
            return [];
        }

        $matches = [];
        $entries = AssistantKnowledge::query()
            ->where('status', AssistantKnowledge::APPROVED)
            ->orderByDesc('helpful')
            ->orderByDesc('id')
            ->limit(self::SEARCH_LIMIT)
            ->get();

        foreach ($entries as $entry) {
            $shared = count(array_intersect($words, self::words($entry->question.' '.$entry->answer)));
            $coverage = $shared / count($words);
            if ($coverage >= self::MIN_COVERAGE) {
                $asked = self::words((string) $entry->question);
                $same = count(array_intersect($words, $asked));
                $direct = $asked !== [] && $same === count($words) && $same / count($asked) >= 0.5;
                $matches[] = ['entry' => $entry, 'coverage' => $coverage, 'direct' => $direct];
            }
        }

        usort($matches, fn (array $a, array $b) => $b['coverage'] <=> $a['coverage']);

        return array_slice($matches, 0, $limit);
    }

    /**
     * A question for a reviewer to answer. One entry per exact question: a question already queued, approved or
     * rejected is not queued again.
     */
    public function suggest(string $question): AssistantKnowledge
    {
        return AssistantKnowledge::query()->firstOrCreate(
            ['question' => $question],
            ['status' => AssistantKnowledge::CANDIDATE, 'source' => 'learned'],
        );
    }

    /**
     * An answer the assistant found on the web: kept as approved, marked "web", so the next person who asks gets it at
     * once. An existing entry is never overwritten, except a queued candidate, which the answer fills in.
     */
    public function keepFromWeb(string $question, string $answer): AssistantKnowledge
    {
        $entry = AssistantKnowledge::query()->where('question', $question)->first();
        if ($entry === null) {
            return AssistantKnowledge::query()->create([
                'status' => AssistantKnowledge::APPROVED,
                'question' => $question,
                'answer' => $answer,
                'source' => 'web',
                'reviewed_at' => now(),
            ]);
        }

        if ($entry->status === AssistantKnowledge::CANDIDATE) {
            $entry->fill([
                'status' => AssistantKnowledge::APPROVED,
                'answer' => $answer,
                'source' => 'web',
                'reviewed_at' => now(),
            ])->save();
        }

        return $entry;
    }

    /**
     * A rating changed from $before to $after (1, -1 or null). The approved entry that gave the reply gains or loses
     * score (which moves it up or down the list), and a "not helpful" reply queues its question for review.
     */
    public function rated(AssistantQuestion $question, ?int $before, ?int $after): void
    {
        $delta = ($after ?? 0) - ($before ?? 0);
        if ($question->knowledge_id !== null && $delta !== 0) {
            AssistantKnowledge::query()->whereKey($question->knowledge_id)->increment('helpful', $delta);
        }

        if ($after === -1) {
            $this->suggest($question->question);

            // An answer the assistant learned from the web was never checked by a person: rated not helpful, it stops
            // being used and waits for a reviewer, who can correct and approve it again
            if ($question->knowledge_id !== null) {
                AssistantKnowledge::query()
                    ->whereKey($question->knowledge_id)
                    ->where('source', 'web')
                    ->where('status', AssistantKnowledge::APPROVED)
                    ->update(['status' => AssistantKnowledge::CANDIDATE]);
            }
        }
    }

    /**
     * The words that find answers: lower case, 3+ letters, first five letters only ("create" and "creating" match).
     * Vowel signs count as letters, so a Bengali word is one word, not pieces of one.
     */
    public static function words(string $text): array
    {
        preg_match_all('/[\p{L}\p{M}]{3,}/u', mb_strtolower($text), $matches);

        $words = [];
        foreach ($matches[0] as $word) {
            if (! in_array($word, self::STOP, true)) {
                $words[] = mb_substr($word, 0, 5);
            }
        }

        return array_values(array_unique($words));
    }
}
