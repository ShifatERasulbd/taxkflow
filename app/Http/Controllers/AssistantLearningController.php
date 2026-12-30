<?php

namespace App\Http\Controllers;

use App\Models\AssistantKnowledge;
use App\Models\AssistantQuestion;
use App\Services\AiAssistant\KnowledgeBase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * How the AI Assistant learns. People rate its replies (feedback). Reviewers see the review queue (questions it could
 * not answer well, and ones rated not helpful), write or approve answers, and can edit or remove them. Only approved
 * answers reach the assistant, so nothing is learned from a stranger's message without a person deciding.
 */
class AssistantLearningController extends Controller
{
    public function __construct(private readonly KnowledgeBase $knowledge)
    {
    }

    /** { rating: 1 | -1 | 0 } on one of the signed-in person's own replies → { rating } */
    public function feedback(Request $request, AssistantQuestion $question): JsonResponse
    {
        abort_unless($question->user_id === $request->user()->id, 404);
        $input = $request->validate(['rating' => ['required', 'integer', Rule::in([-1, 0, 1])]]);

        $before = $question->rating;
        $after = $input['rating'] === 0 ? null : $input['rating'];
        if ($before !== $after) {
            $question->update(['rating' => $after]);
            $this->knowledge->rated($question, $before, $after);
        }

        return response()->json(['rating' => $after]);
    }

    /** The review queue and what the assistant knows: { candidates, approved } */
    public function index(): JsonResponse
    {
        return response()->json([
            'candidates' => AssistantKnowledge::query()
                ->where('status', AssistantKnowledge::CANDIDATE)
                ->latest('id')
                ->limit(200)
                ->get()
                ->map(fn (AssistantKnowledge $entry) => $entry->toClient())
                ->values(),
            'approved' => AssistantKnowledge::query()
                ->where('status', AssistantKnowledge::APPROVED)
                ->orderByDesc('helpful')
                ->orderByDesc('id')
                ->limit(300)
                ->get()
                ->map(fn (AssistantKnowledge $entry) => $entry->toClient())
                ->values(),
        ]);
    }

    /** A question and its answer, written by a reviewer → approved straight away */
    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'question' => ['required', 'string', 'max:1000'],
            'answer' => ['required', 'string', 'max:2000'],
        ]);

        $entry = AssistantKnowledge::query()->create([
            'status' => AssistantKnowledge::APPROVED,
            'question' => $input['question'],
            'answer' => $input['answer'],
            'source' => 'admin',
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        return response()->json(['entry' => $entry->toClient()], 201);
    }

    /** Edits a question or answer, or approves / rejects it (approval needs an answer) */
    public function update(Request $request, AssistantKnowledge $entry): JsonResponse
    {
        $input = $request->validate([
            'question' => ['sometimes', 'required', 'string', 'max:1000'],
            'answer' => ['nullable', 'string', 'max:2000'],
            'status' => ['sometimes', Rule::in([AssistantKnowledge::CANDIDATE, AssistantKnowledge::APPROVED, AssistantKnowledge::REJECTED])],
        ]);

        $status = $input['status'] ?? $entry->status;
        $answer = trim((string) ($input['answer'] ?? $entry->answer));
        if ($status === AssistantKnowledge::APPROVED && $answer === '') {
            return response()->json(['message' => 'Write the answer before approving it.'], 422);
        }

        $entry->fill($input);
        $entry->answer = $answer !== '' ? $answer : null;
        if (in_array($status, [AssistantKnowledge::APPROVED, AssistantKnowledge::REJECTED], true)) {
            $entry->reviewed_by = $request->user()->id;
            $entry->reviewed_at = now();
        }
        $entry->save();

        return response()->json(['entry' => $entry->toClient()]);
    }

    /** Removes an entry; the questions people asked stay in the log */
    public function destroy(AssistantKnowledge $entry): JsonResponse
    {
        $entry->delete();

        return response()->json(['deleted' => true]);
    }
}
