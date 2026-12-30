<?php

namespace App\Http\Controllers;

use App\Events\ChatMessageSent;
use App\Models\ChatAttachment;
use App\Models\ChatMessage;
use App\Models\ChatMessageReaction;
use App\Models\Conversation;
use App\Services\ChatService;
use App\Services\RealtimeServer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Chat → a chat's messages. The Chat page loads the latest page (and older ones with ?before=), then asks every
 * few seconds for what changed (?since=: new, edited, deleted and reacted-to messages, and how far everyone has
 * read). A message may carry files and images, answer an earlier message, and get emoji reactions.
 * People edit and delete only their own messages; a deleted one stays as "This message was deleted".
 */
class ChatMessageController extends Controller
{
    /** Attachments live in public/uploads/chat (the uploads disk); the Chat page gets them through ChatAttachmentController */
    private const DISK = 'uploads';

    private const PAGE = 30;

    private const SINCE_LIMIT = 200;

    public function __construct(private readonly ChatService $chat)
    {
    }

    /**
     * ?before=<id>: the page before that message; ?since=<server_time of the last answer>: what changed since;
     * neither: the latest page. { messages (oldest first), has_more, participants, server_time }
     */
    public function index(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        ChatController::ensureParticipant($user, $conversation);
        $input = $request->validate([
            'before' => ['nullable', 'integer', 'min:1'],
            'since' => ['nullable', 'date'],
        ]);
        $serverTime = Carbon::now();
        $query = ChatMessage::withTrashed()->with(ChatMessage::presentRelations())->where('conversation_id', $conversation->id);

        if (! empty($input['since'])) {
            // >=: timestamps are whole seconds, so a message made in the same second as the last answer still comes
            $messages = $query->where('updated_at', '>=', Carbon::parse($input['since']))->orderBy('id')->limit(self::SINCE_LIMIT)->get();
            $hasMore = null;
        } else {
            $page = $query->when($input['before'] ?? null, fn ($q, $before) => $q->where('id', '<', $before))
                ->orderByDesc('id')
                ->limit(self::PAGE + 1)
                ->get();
            $hasMore = $page->count() > self::PAGE;
            $messages = $page->take(self::PAGE)->reverse()->values();
        }

        return response()->json([
            'messages' => $messages->map(fn (ChatMessage $m) => $this->chat->presentMessage($m, $user))->values(),
            'has_more' => $hasMore,
            'participants' => $this->chat->participants($conversation),
            'server_time' => $serverTime->toIso8601String(),
        ]);
    }

    /**
     * Send (multipart when there are files): body, files[] (ChatAttachment::EXTENSIONS, 50 MB each, 100 MB together,
     * never a web page, script or program by content), reply_to_id (an earlier message of this chat).
     * A message needs text, files, or both. Only real images (by content) are shown inline.
     */
    public function store(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        ChatController::ensureParticipant($user, $conversation);
        $extensions = implode(',', ChatAttachment::EXTENSIONS);

        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:'.ChatMessage::MAX_LENGTH],
            'files' => ['nullable', 'array', 'max:'.ChatAttachment::MAX_FILES],
            // By name: an allowed kind of file; by content: never a web page, script or program (a renamed one fails)
            'files.*' => [
                'file', 'max:'.ChatAttachment::MAX_KB, "extensions:{$extensions}",
                function (string $attribute, mixed $file, \Closure $fail): void {
                    if ($file instanceof UploadedFile && ChatAttachment::isBlockedMime($file->getMimeType())) {
                        $fail("{$file->getClientOriginalName()} can't be sent: it contains a web page, script or program.");
                    }
                },
            ],
            'reply_to_id' => [
                'nullable', 'integer',
                Rule::exists('chat_messages', 'id')->where('conversation_id', $conversation->id)->whereNull('deleted_at'),
            ],
        ], [
            'files.max' => 'Attach at most '.ChatAttachment::MAX_FILES.' files at a time.',
            'files.*.max' => 'Each file can be at most '.(ChatAttachment::MAX_KB / 1024).' MB.',
            'files.*.extensions' => 'This kind of file can\'t be sent. Images, videos, audio, PDFs, Office documents, text and zip files can.',
            'files.*.uploaded' => 'The file could not be uploaded. It may be too large.',
            'reply_to_id.exists' => 'The message you replied to is no longer there.',
        ]);

        $body = trim((string) ($data['body'] ?? ''));
        $files = $request->file('files', []);
        abort_if($body === '' && $files === [], 422, 'Write a message or attach a file.');
        abort_if(
            collect($files)->sum(fn (UploadedFile $f) => $f->getSize()) > ChatAttachment::MAX_TOTAL_KB * 1024,
            422,
            'The files are too large together: at most '.(ChatAttachment::MAX_TOTAL_KB / 1024).' MB per message.'
        );

        $stored = [];
        try {
            $message = DB::transaction(function () use ($conversation, $user, $body, $files, $data, &$stored) {
                $message = $conversation->messages()->create([
                    'user_id' => $user->id,
                    'kind' => ChatMessage::TEXT,
                    'reply_to_id' => $data['reply_to_id'] ?? null,
                    'body' => $body !== '' ? $body : null,
                ]);

                foreach ($files as $file) {
                    $stored[] = $attachment = $this->storeAttachment($conversation, $message, $file);
                    $attachment->save();
                }

                $conversation->forceFill(['last_message_at' => $message->created_at])->save();
                $this->chat->markRead($conversation, $user, $message->id);

                return $message;
            });
        } catch (\Throwable $e) {
            // Nothing saved: don't leave the files behind
            foreach ($stored as $attachment) {
                Storage::disk($attachment->disk)->delete($attachment->path);
            }
            throw $e;
        }

        app(RealtimeServer::class)->send(new ChatMessageSent($message));

        return response()->json($this->chat->presentMessage($message, $user), 201);
    }

    /**
     * React with an emoji (ChatMessageReaction::EMOJIS): one per person, so another replaces theirs and the same
     * one again takes it off. Returns the message.
     */
    public function react(Request $request, ChatMessage $message): JsonResponse
    {
        $user = $request->user();
        ChatController::ensureParticipant($user, $message->conversation);
        abort_unless($message->kind === ChatMessage::TEXT, 422, "Group events can't be reacted to.");
        $emoji = $request->validate(['emoji' => ['required', 'string', Rule::in(ChatMessageReaction::EMOJIS)]])['emoji'];

        DB::transaction(function () use ($message, $user, $emoji) {
            $mine = ChatMessageReaction::query()->where('chat_message_id', $message->id)->where('user_id', $user->id)->lockForUpdate()->first();

            if ($mine && $mine->emoji === $emoji) {
                $mine->delete();
            } elseif ($mine) {
                $mine->update(['emoji' => $emoji]);
            } else {
                ChatMessageReaction::query()->create(['chat_message_id' => $message->id, 'user_id' => $user->id, 'emoji' => $emoji]);
            }

            // The others' Chat page asks for messages changed since its last look
            $message->touch();
        });

        return response()->json($this->chat->presentMessage($message->fresh()->load(ChatMessage::presentRelations()), $user));
    }

    /** Puts an uploaded file in public/uploads/chat/<conversation>/<random name> and describes it */
    private function storeAttachment(Conversation $conversation, ChatMessage $message, UploadedFile $file): ChatAttachment
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $mime = $file->getMimeType() ?: 'application/octet-stream';
        $path = $file->storeAs("chat/{$conversation->id}", Str::uuid()->toString().'.'.$extension, self::DISK);
        abort_if($path === false, 500, 'The file could not be saved.');

        $size = in_array($mime, ChatAttachment::IMAGE_MIMES, true) ? @getimagesize($file->getRealPath()) : false;
        $name = Str::limit(basename(str_replace('\\', '/', $file->getClientOriginalName())), 200, '') ?: "file.{$extension}";

        return new ChatAttachment([
            'chat_message_id' => $message->id,
            'disk' => self::DISK,
            'path' => $path,
            'original_name' => $name,
            'mime' => $mime,
            'size' => $file->getSize(),
            'width' => $size ? $size[0] : null,
            'height' => $size ? $size[1] : null,
        ]);
    }

    /** Edit one's own message */
    public function update(Request $request, ChatMessage $message): JsonResponse
    {
        $user = $request->user();
        $this->ensureOwn($request, $message);
        $body = $this->validatedBody($request);

        if ($body !== $message->body) {
            $message->update(['body' => $body, 'edited_at' => Carbon::now()]);
        }

        return response()->json($this->chat->presentMessage($message->load('sender:id,name'), $user));
    }

    /** Delete one's own message: the others see "This message was deleted", and its files are removed */
    public function destroy(Request $request, ChatMessage $message): JsonResponse
    {
        $this->ensureOwn($request, $message);

        DB::transaction(function () use ($message) {
            $message->attachments->each(fn (ChatAttachment $a) => $a->deleteWithFile());
            $message->delete();
        });

        return response()->json($this->chat->presentMessage($message->unsetRelation('attachments'), $request->user()));
    }

    /** { message_id }: the user has read the chat up to there */
    public function read(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        ChatController::ensureParticipant($user, $conversation);
        $id = (int) $request->validate(['message_id' => ['required', 'integer', 'min:1']])['message_id'];
        abort_unless(ChatMessage::withTrashed()->where('conversation_id', $conversation->id)->whereKey($id)->exists(), 404);

        $this->chat->markRead($conversation, $user, $id);

        return response()->json(['ok' => true]);
    }

    private function validatedBody(Request $request): string
    {
        $body = trim((string) $request->validate([
            'body' => ['required', 'string', 'max:'.ChatMessage::MAX_LENGTH],
        ], ['body.required' => 'Write a message first.'])['body']);

        abort_if($body === '', 422, 'Write a message first.');

        return $body;
    }

    private function ensureOwn(Request $request, ChatMessage $message): void
    {
        ChatController::ensureParticipant($request->user(), $message->conversation);
        abort_unless(
            $message->kind === ChatMessage::TEXT && (int) $message->user_id === (int) $request->user()->id,
            403,
            'You can only change your own messages.'
        );
    }
}
