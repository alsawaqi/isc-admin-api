<?php

namespace App\Services;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

final class CatalogEntryCreator
{
    public static function create(
        Builder $matchingName,
        string $field,
        string $duplicateMessage,
        ?UploadedFile $file,
        string $directory,
        Closure $insert,
    ): mixed {
        $path = null;
        try {
            if ($matchingName->exists()) {
                throw ValidationException::withMessages([$field => $duplicateMessage]);
            }

            if ($file) {
                $path = Storage::disk('uploads')->put($directory, $file, 'public');
                if (! $path) {
                    throw new RuntimeException('Image storage failed.');
                }
            }

            return $insert($path);
        } catch (Throwable $error) {
            if ($path) {
                Storage::disk('uploads')->delete($path);
            }

            if ($error instanceof ValidationException) {
                throw $error;
            }

            // Another request may have inserted the same name after our check.
            $driverCode = $error instanceof QueryException ? (int) ($error->errorInfo[1] ?? 0) : 0;
            $unique = $error instanceof UniqueConstraintViolationException || in_array($driverCode, [2601, 2627], true);
            if ($unique && $matchingName->exists()) {
                throw ValidationException::withMessages([$field => $duplicateMessage]);
            }

            // Laravel reports this exception. Keep SQL, bindings and submitted names out of its message.
            throw new RuntimeException(sprintf(
                'Could not create %s (%s in %s:%d, driver code %d).',
                $directory, $error::class, basename($error->getFile()), $error->getLine(), $driverCode,
            ));
        }
    }
}
