<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AttachmentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'attachable_type' => $this->attachableKind(),
            'attachable_id' => $this->attachable_id,
            'name' => $this->name,
            'mime_type' => $this->mime_type,
            'size' => $this->size,
            'is_image' => $this->isImage(),
            'uploaded_by_name' => $this->uploaded_by_name,
            'download_url' => url('/api/v1/attachments/'.$this->id.'/download'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
