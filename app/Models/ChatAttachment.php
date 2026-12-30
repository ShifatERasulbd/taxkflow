<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * A file or image on a chat message. Kept in public/uploads/chat (the uploads disk); the Chat page links to it
 * through ChatAttachmentController, which hands it only to the chat's participants. Images show in the chat,
 * other files download.
 */
class ChatAttachment extends Model
{
    /** Shown in the chat (served inline), decided by what the file really contains; everything else is a download */
    public const IMAGE_MIMES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp', 'image/avif'];

    /** What may be attached, by name: images, video, audio, documents, spreadsheets, slides, text and archives */
    public const EXTENSIONS = [
        'jpg', 'jpeg', 'jfif', 'pjpeg', 'png', 'gif', 'webp', 'bmp', 'avif', 'heic', 'heif', 'tif', 'tiff',
        'mp4', 'mov', 'm4v', 'webm', 'avi', 'mkv', '3gp',
        'mp3', 'm4a', 'wav', 'ogg', 'aac', 'opus',
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'rtf',
        'txt', 'csv', 'md', 'json',
        'zip', 'rar', '7z',
    ];

    /**
     * Never accepted, whatever the file is called, by what it really contains: web pages and SVG (they could run
     * script in the browser), PHP, JavaScript, shell scripts and programs.
     */
    public const BLOCKED_MIMES = [
        'text/html', 'application/xhtml+xml', 'image/svg+xml', 'text/xml', 'application/xml',
        'text/javascript', 'application/javascript', 'application/x-javascript', 'application/ecmascript',
        'application/x-dosexec', 'application/x-msdownload', 'application/x-msdos-program', 'application/x-executable',
        'application/x-sharedlib', 'application/x-mach-binary', 'application/x-elf', 'application/vnd.microsoft.portable-executable',
        'application/x-sh', 'text/x-shellscript', 'application/x-bat', 'application/java-archive', 'application/x-java-archive',
    ];

    public const MAX_KB = 50 * 1024;

    /** All the files of one message together (PHP's post_max_size is 110 MB) */
    public const MAX_TOTAL_KB = 100 * 1024;

    public const MAX_FILES = 10;

    /** A web page, script or program, by its detected content type */
    public static function isBlockedMime(?string $mime): bool
    {
        $mime = strtolower((string) $mime);

        return in_array($mime, self::BLOCKED_MIMES, true) || str_contains($mime, 'php');
    }

    protected $fillable = ['chat_message_id', 'disk', 'path', 'original_name', 'mime', 'size', 'width', 'height'];

    protected $casts = [
        'size' => 'integer',
        'width' => 'integer',
        'height' => 'integer',
    ];

    public function message(): BelongsTo
    {
        return $this->belongsTo(ChatMessage::class, 'chat_message_id')->withTrashed();
    }

    public function isImage(): bool
    {
        return in_array($this->mime, self::IMAGE_MIMES, true);
    }

    /** Removes the stored file along with the row */
    public function deleteWithFile(): void
    {
        Storage::disk($this->disk)->delete($this->path);
        $this->delete();
    }
}
