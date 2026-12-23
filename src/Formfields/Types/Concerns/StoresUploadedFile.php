<?php

declare(strict_types=1);

namespace Tardis\Formfields\Types\Concerns;

use Illuminate\Http\UploadedFile;
use Tardis\Media\SvgSanitizer;

/** Stores an uploaded file through the field's configured disk and directory. */
trait StoresUploadedFile
{
    public function transform(mixed $value): mixed
    {
        if ($value instanceof UploadedFile) {
            SvgSanitizer::sanitizeUpload($value);

            return $value->store($this->directory, $this->disk);
        }

        return $value;
    }
}
