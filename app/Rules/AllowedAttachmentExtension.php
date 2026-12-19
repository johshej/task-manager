<?php

namespace App\Rules;

use App\Support\AttachmentTypes;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/** The file is one of the kinds that can be attached: images, PDF, text, office, LibreOffice and Google documents. */
class AllowedAttachmentExtension implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $extension = $value instanceof UploadedFile ? strtolower($value->getClientOriginalExtension()) : '';

        if ($extension === '') {
            $fail('The :attribute needs a file extension.');

            return;
        }

        if (! AttachmentTypes::isAllowed($extension)) {
            $fail("Files of the type .{$extension} cannot be attached. Use an image, PDF, text, office, LibreOffice or Google document.");
        }
    }
}
