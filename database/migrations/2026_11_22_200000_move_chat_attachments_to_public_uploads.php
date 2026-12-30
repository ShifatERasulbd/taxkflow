<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Chat files move from storage/app/private/chat to public/uploads/chat (the uploads disk). Each row keeps its
 * path (chat/<conversation>/<name>); only its disk changes, and only once its file has moved.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->move('local', 'uploads');
    }

    public function down(): void
    {
        $this->move('uploads', 'local');
    }

    private function move(string $from, string $to): void
    {
        // By id, not by page: rows leave the "where disk" set as they move
        DB::table('chat_attachments')->where('disk', $from)->lazyById()->each(function (object $row) use ($from, $to) {
            $source = Storage::disk($from)->path($row->path);
            $target = Storage::disk($to)->path($row->path);

            if (is_file($source)) {
                File::ensureDirectoryExists(dirname($target));
                if (! File::move($source, $target)) {
                    throw new RuntimeException("Could not move chat file {$source} to {$target}");
                }
            } elseif (! is_file($target)) {
                // The file is gone from both places: leave the row as it is
                return;
            }

            DB::table('chat_attachments')->where('id', $row->id)->update(['disk' => $to]);
        });
    }
};
