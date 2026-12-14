<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Feature;
use App\Rules\VisibleRecord;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateTestMatrixRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'feature_id' => ['nullable', 'uuid', new VisibleRecord(Feature::class)],
            'order_index' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
