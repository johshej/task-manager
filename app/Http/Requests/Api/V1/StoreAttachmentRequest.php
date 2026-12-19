<?php

namespace App\Http\Requests\Api\V1;

use App\Rules\AllowedAttachmentExtension;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreAttachmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:'.config('attachments.maximum_kilobytes'), new AllowedAttachmentExtension],
        ];
    }
}
