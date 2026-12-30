<?php

namespace App\Http\Controllers;

use App\Models\ChatAttachment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A chat file or image, only for the participants of its chat (anyone else, or a deleted message's file: 404).
 * Images show in the page (inline); every other file, and ?download=1, downloads. Nothing is ever run by the
 * browser: nosniff, and a sandboxing Content-Security-Policy.
 */
class ChatAttachmentController extends Controller
{
    public function show(Request $request, ChatAttachment $attachment): StreamedResponse
    {
        $message = $attachment->message;
        abort_if(! $message || $message->trashed(), 404);
        ChatController::ensureParticipant($request->user(), $message->conversation);

        $disk = Storage::disk($attachment->disk);
        abort_unless($disk->exists($attachment->path), 404);

        $headers = [
            'Content-Type' => $attachment->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
            'Cache-Control' => 'private, max-age=86400',
        ];

        return $attachment->isImage() && ! $request->boolean('download')
            ? $disk->response($attachment->path, $attachment->original_name, $headers, 'inline')
            : $disk->download($attachment->path, $attachment->original_name, $headers);
    }
}
