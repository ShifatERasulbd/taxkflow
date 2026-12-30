<?php

namespace App\Http\Controllers;

use App\Services\AiAssistant\AssistantAnswerer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * AI Assistant chat (Roles → AI Assistant → Use AI Assistant): { message, history?, image_id? } → { reply, engine,
 * question_id, image? }. image_id is the image made last in this chat, so "make it brighter" changes that one.
 * AssistantAnswerer decides how each reply is written.
 */
class LocalAssistantController extends Controller
{
    public function __construct(private readonly AssistantAnswerer $answerer)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $input = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
            'history' => ['nullable', 'array', 'max:12'],
            'history.*.role' => ['required', Rule::in(['user', 'assistant'])],
            // Long or empty earlier replies are cut or left out below, so one of them never rejects the whole message
            'history.*.content' => ['nullable', 'string'],
            'image_id' => ['nullable', 'integer'],
        ], ['message.required' => 'Type a question first.']);

        return response()->json($this->answerer->reply(
            $input['message'],
            self::turns($input['history'] ?? []),
            $request->user(),
            isset($input['image_id']) ? (int) $input['image_id'] : null,
        ));
    }

    /** The earlier turns the assistant reads: each cut to 2000 characters, those with no text left out */
    private static function turns(array $history): array
    {
        $turns = [];
        foreach ($history as $turn) {
            $content = mb_substr(trim((string) ($turn['content'] ?? '')), 0, 2000);
            if ($content !== '') {
                $turns[] = ['role' => $turn['role'], 'content' => $content];
            }
        }

        return $turns;
    }
}
    