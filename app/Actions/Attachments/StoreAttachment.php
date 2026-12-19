<?php

namespace App\Actions\Attachments;

use App\Models\ApiToken;
use App\Models\Attachment;
use App\Models\Epic;
use App\Models\Feature;
use App\Models\Task;
use App\Support\AttachmentTypes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Keeps an uploaded file on the attachment disk and attaches it. The file is stored under a name of its own, without
 * the extension, and is served as the type its extension stands for.
 */
class StoreAttachment
{
    public function __invoke(Epic|Feature|Task $attachable, UploadedFile $file): Attachment
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $mimeType = AttachmentTypes::mimeType($extension)
            ?? throw new RuntimeException("Files of the type .{$extension} cannot be attached.");

        $user = Request::user() ?? Auth::user();
        $token = $user?->currentAccessToken();

        $disk = Storage::disk(config('attachments.disk'));
        $path = $disk->putFileAs('attachments', $file, (string) Str::uuid());

        if ($path === false) {
            throw new RuntimeException('The file could not be stored.');
        }

        try {
            return $attachable->attachments()->create([
                'name' => $this->cleanName($file->getClientOriginalName()),
                'path' => $path,
                'mime_type' => $mimeType,
                'size' => $file->getSize(),
                'uploaded_by_user_id' => $user?->getAuthIdentifier(),
                'uploaded_by_name' => $token instanceof ApiToken ? $token->name : $user?->name,
            ]);
        } catch (Throwable $exception) {
            $disk->delete($path);

            throw $exception;
        }
    }

    private function cleanName(string $name): string
    {
        $name = trim(preg_replace('/[\x00-\x1F\x7F\/\\\\]+/', '', $name) ?? '');

        return Str::limit($name === '' ? 'attachment' : $name, 255, '');
    }
}
