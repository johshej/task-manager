<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Attachments\StoreAttachment;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreAttachmentRequest;
use App\Http\Resources\V1\AttachmentResource;
use App\Models\Attachment;
use App\Models\Epic;
use App\Models\Feature;
use App\Models\Task;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    /** @var array<string, class-string<Epic|Feature|Task>> The kinds of item that carry attachments, by their url segment. */
    public const KINDS = ['epics' => Epic::class, 'features' => Feature::class, 'tasks' => Task::class];

    /** The attachments of an epic, a feature or a task, in the order they were attached. */
    public function index(string $kind, string $id): AnonymousResourceCollection
    {
        return AttachmentResource::collection($this->attachable($kind, $id)->attachments()->get());
    }

    public function store(StoreAttachmentRequest $request, StoreAttachment $storeAttachment, string $kind, string $id): JsonResponse
    {
        $attachment = $storeAttachment($this->attachable($kind, $id), $request->file('file'));

        return (new AttachmentResource($attachment))->response()->setStatusCode(201);
    }

    public function show(Attachment $attachment): AttachmentResource
    {
        return new AttachmentResource($attachment);
    }

    /**
     * The file itself. Images, PDFs and plain text open in the browser, everything else is downloaded; `?download=1`
     * always downloads. The type is the one stored with the attachment, and the browser is told not to guess another.
     */
    public function download(Request $request, Attachment $attachment): StreamedResponse
    {
        $disposition = $attachment->isViewableInBrowser() && ! $request->boolean('download') ? 'inline' : 'attachment';
        $contentType = str_starts_with($attachment->mime_type, 'text/') ? $attachment->mime_type.'; charset=utf-8' : $attachment->mime_type;

        $headers = [
            'Content-Type' => $contentType,
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($attachment->mime_type !== 'application/pdf') {
            $headers['Content-Security-Policy'] = "default-src 'none'; style-src 'unsafe-inline'; sandbox";
        }

        return Storage::disk(config('attachments.disk'))->response($attachment->path, $attachment->name, $headers, $disposition);
    }

    public function destroy(Attachment $attachment): JsonResponse
    {
        $attachment->delete();

        return response()->json(null, 204);
    }

    /** An item the user cannot see is not found. */
    private function attachable(string $kind, string $id): Epic|Feature|Task
    {
        return self::KINDS[$kind]::findOrFail($id);
    }
}
