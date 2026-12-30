<?php

namespace App\Http\Controllers;

use App\Models\ChatAttachment;
use App\Models\ProjectTask;
use App\Models\TaskAttachment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Files (10 MB each) and links on a finished task or sub-task. Added by the person it is assigned to, its creator or
 * a super admin (ProjectTask::canGetAttachmentsFrom); opened by whoever may see the task (ProjectTask::canBeSeenBy).
 */
class TaskAttachmentController extends Controller
{
    private const DISK = 'local';

    /** One `file`, or one link: `url` and an optional `name` */
    public function store(Request $request, ProjectTask $task): JsonResponse
    {
        $user = $request->user();
        abort_if($task->project_id && ! $task->project()->exists(), 404);
        abort_unless($task->canBeEditedBy($user) || (int) $task->assigned_to === (int) $user->id, 403, 'This task is not yours.');
        abort_unless($task->canGetAttachmentsFrom($user), 422, 'Files and links can be added once the task is completed.');
        abort_if(
            $task->attachments()->count() >= TaskAttachment::MAX_PER_TASK,
            422,
            'A task can have at most '.TaskAttachment::MAX_PER_TASK.' files and links.'
        );

        $data = $request->validate([
            'file' => [
                'required_without:url', 'prohibits:url', 'file', 'max:'.TaskAttachment::MAX_KB,
                'extensions:'.implode(',', ChatAttachment::EXTENSIONS),
                // By content too: a web page, script or program with another name fails
                function (string $attribute, mixed $file, \Closure $fail): void {
                    if ($file instanceof UploadedFile && ChatAttachment::isBlockedMime($file->getMimeType())) {
                        $fail("This file can't be added: it contains a web page, script or program.");
                    }
                },
            ],
            // http(s) only: a javascript: link would run in the reader's page
            'url' => ['required_without:file', 'string', 'max:2048', 'url:http,https'],
            'name' => ['nullable', 'string', 'max:255'],
        ], [
            'file.required_without' => 'Choose a file or enter a link.',
            'file.max' => 'Each file can be at most '.(TaskAttachment::MAX_KB / 1024).' MB.',
            'file.extensions' => "This kind of file can't be added. Images, videos, audio, PDFs, Office documents, text and zip files can.",
            'file.uploaded' => 'The file could not be uploaded. It may be too large.',
            'url.required_without' => 'Choose a file or enter a link.',
            'url.url' => 'Enter a full web address, like https://example.com/page.',
        ]);

        $file = $request->file('file');
        if (! $file) {
            $name = trim((string) ($data['name'] ?? '')) ?: Str::limit(preg_replace('~^https?://(www\.)?~i', '', $data['url']), 200);
            $attachment = $task->attachments()->create(['user_id' => $user->id, 'name' => $name, 'url' => $data['url']]);

            return response()->json($attachment->present($user), 201);
        }

        $extension = strtolower($file->getClientOriginalExtension());
        $path = $file->storeAs("task-attachments/{$task->id}", Str::uuid().".{$extension}", self::DISK);
        abort_if($path === false, 500, 'The file could not be saved.');

        try {
            $attachment = $task->attachments()->create([
                'user_id' => $user->id,
                'name' => Str::limit($file->getClientOriginalName(), 250, '').(mb_strlen($file->getClientOriginalName()) > 250 ? ".{$extension}" : ''),
                'disk' => self::DISK,
                'path' => $path,
                'mime' => $file->getMimeType() ?: 'application/octet-stream',
                'size' => $file->getSize(),
            ]);
        } catch (Throwable $e) {
            // Nothing saved: don't leave the file behind
            Storage::disk(self::DISK)->delete($path);
            throw $e;
        }

        return response()->json($attachment->present($user), 201);
    }

    /** The file itself: images open in the browser, everything else downloads */
    public function show(Request $request, TaskAttachment $attachment): StreamedResponse
    {
        abort_unless($attachment->path && $attachment->task?->canBeSeenBy($request->user()), 404);
        $disk = Storage::disk($attachment->disk);
        abort_unless($disk->exists($attachment->path), 404);

        $headers = [
            'Content-Type' => $attachment->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
            'Cache-Control' => 'private, no-cache',
        ];

        return in_array($attachment->mime, ChatAttachment::IMAGE_MIMES, true)
            ? $disk->response($attachment->path, $attachment->name, $headers, 'inline')
            : $disk->download($attachment->path, $attachment->name, $headers);
    }

    public function destroy(Request $request, TaskAttachment $attachment): JsonResponse
    {
        $user = $request->user();
        abort_unless($attachment->task?->canBeSeenBy($user) || $attachment->canBeRemovedBy($user), 404);
        abort_unless($attachment->canBeRemovedBy($user), 403, 'Only the person who added this can remove it.');
        $attachment->delete();

        return response()->json(['message' => 'Removed.']);
    }
}
