<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Department;
use App\Models\User;
use App\Services\Writing\ProfessionalWriter;
use App\Services\Writing\WritingContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Chat → Intelligence (the ✨ button by the message box): a topic → a professional message, or the user's own
 * draft, improved. ProfessionalWriter writes it inside the app; nothing goes to an outside service and nothing
 * is saved. The text goes into the message box, for the user to edit and send.
 */
class ChatWritingController extends Controller
{
    /** Titles and prefixes before the name people go by ("Md. Rahim Uddin" → Rahim) */
    private const PREFIXES = ['md', 'md.', 'mohd', 'mohd.', 'mst', 'mst.', 'mosammat', 'mr', 'mr.', 'mrs', 'mrs.', 'ms', 'ms.', 'miss', 'dr', 'dr.', 'engr', 'engr.', 'prof', 'prof.', 'sk', 'sk.'];

    public function __construct(private readonly ProfessionalWriter $writer)
    {
    }

    /**
     * { mode: write|improve, text, tone: professional|formal|friendly, length: short|standard|detailed, variant }
     * → { text, understood: [what was understood, or what changed], intent, tip }. "Try another" sends variant + 1.
     */
    public function compose(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        ChatController::ensureParticipant($user, $conversation);
        $input = $request->validate([
            'mode' => ['required', Rule::in(['write', 'improve'])],
            'text' => ['required', 'string', 'max:5000'],
            'tone' => ['nullable', Rule::in(ProfessionalWriter::TONES)],
            'length' => ['nullable', Rule::in(ProfessionalWriter::LENGTHS)],
            'variant' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ], [
            'text.required' => $request->input('mode') === 'improve'
                ? 'Type your message in the box first, then improve it here.'
                : 'Type a topic first, for example "sick leave tomorrow".',
        ]);
        $text = trim($input['text']);
        if ($input['mode'] === 'write' && mb_strlen($text) > ProfessionalWriter::MAX_TOPIC) {
            throw ValidationException::withMessages([
                'text' => 'Keep the topic short (up to 500 characters). To polish a longer text, use "Improve my draft".',
            ]);
        }

        $context = $this->context($conversation, $user);
        $tone = $input['tone'] ?? 'professional';
        $length = $input['length'] ?? 'standard';
        $variant = (int) ($input['variant'] ?? 0);

        return response()->json($input['mode'] === 'write'
            ? $this->writer->write($text, $context, $tone, $length, $variant)
            : $this->writer->improve($text, $context, $tone, $length, $variant));
    }

    /**
     * Opening the Intelligence panel: whether the on-device AI is ready ({ engine: ai|rules, model }), loading it
     * into memory meanwhile so the first message doesn't wait for it.
     */
    public function status(): JsonResponse
    {
        return response()->json($this->writer->status());
    }

    /** Who the message is from and for: the greeting, the sign-off, and the names to spot in a topic */
    private function context(Conversation $conversation, User $user): WritingContext
    {
        $others = $conversation->participants()->where('users.id', '!=', $user->id)->get(['users.id', 'users.name']);
        $group = $conversation->isGroup();

        return new WritingContext(
            group: $group,
            recipient: ! $group && $others->isNotEmpty() ? self::firstName((string) $others->first()->name) : null,
            sender: trim((string) $user->name) ?: 'Me',
            department: $user->department_id ? Department::query()->whereKey($user->department_id)->value('name') : null,
            people: $others->map(fn (User $u) => self::firstName((string) $u->name))->filter()->unique()->values()->all(),
            groupName: $group ? ($conversation->name ?: null) : null,
        );
    }

    /** The name someone goes by: "Md. Rahim Uddin" → "Rahim", "Mohammad Ali Khan" → "Ali"; none for "Super Admin" */
    private static function firstName(string $name): ?string
    {
        if (preg_match('/^(?:super\s*)?(?:admin|administrator|user|test(?:\s+user)?|support|system)$/iu', trim($name))) {
            return null;
        }
        $parts = preg_split('/\s+/u', trim($name)) ?: [];
        while (count($parts) > 1 && in_array(mb_strtolower($parts[0]), self::PREFIXES, true)) {
            array_shift($parts);
        }
        if (count($parts) > 1 && preg_match('/^(?:mohammad|muhammad|mohammed|mohamed|muhammed|mohamad)$/iu', $parts[0])) {
            array_shift($parts);
        }
        $first = rtrim($parts[0] ?? '', '.,');

        return $first !== '' ? $first : null;
    }
}
