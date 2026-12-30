<?php

namespace App\Http\Controllers;

use App\Services\AiAssistant\AssistantAnswerer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * AI Assistant chat (Roles → AI Assistant → Use AI Assistant): { message, history? } → { reply, engine, question_id }.
 * Replaces the rules-only responder; AssistantAnswerer decides how each reply is written.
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
            'history.*.content' => ['required', 'string', 'max:2000'],
        ], ['message.required' => 'Type a question first.']);

        return response()->json($this->answerer->reply(
            $input['message'],
            array_values($input['history'] ?? []),
            $request->user()->id,
        ));
    }
}
