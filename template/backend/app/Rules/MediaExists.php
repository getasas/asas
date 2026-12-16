<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Translation\PotentiallyTranslatedString;
use Modules\Media\Models\Media;

class MediaExists implements ValidationRule
{
    /** @var array<string> */
    private array $types;

    public function __construct(
        string|array $type = 'image',
        private ?Model $model = null,
    ) {
        $this->types = (array) $type;
    }

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $media = Media::query()
            ->select(['hash', 'model_type', 'model_id', 'mime_type', 'disk', 'path'])
            ->where('hash', $value)
            ->first();

        # Ordered, single-responsibility checks; return the first violation.
        $violation = $this->firstViolation([
            fn () => $this->ensureFound($media),
            fn () => $this->ensureOwnershipAllowed($media),
            fn () => $this->ensureMimeFamily($media),
            fn () => $this->ensureFileExists($media),
        ]);

        if ($violation !== null) {
            $fail($violation);
        }
    }

    # ## Helpers ###
    /** Why: Makes flow declarative and easy to extend without adding if/else chains. */
    private function firstViolation(array $checks): ?string
    {
        foreach ($checks as $check) {
            $msg = $check();
            if ($msg !== null) {
                return $msg;
            }
        }

        return null;
    }

    private function ensureFound(?Media $media): ?string
    {
        return $media ? null : __('The media file was not found.');
    }

    private function ensureOwnershipAllowed(?Media $media): ?string
    {
        if (! $media) {
            return null;
        }

        $attached = ($media->model_type !== null) && ($media->model_id !== null);

        if (! $attached) {
            return null;
        }

        # If no current model provided, it's attached to someone -> block
        if ($this->model === null) {
            return __('The media file is already associated with another record.');
        }

        # Allow only when attached to the same model instance
        $same = ($media->model_type === $this->model->getMorphClass()) && ((string) $media->model_id === (string) $this->model->getKey());

        return $same ? null : __('The media file is already associated with another record.');
    }

    private function ensureMimeFamily(?Media $media): ?string
    {
        if (! $media) {
            return null;
        }

        foreach ($this->types as $type) {
            if (str_starts_with((string) $media->mime_type, "{$type}/")) {
                return null;
            }
        }

        return __('The file must be of type: :type', ['type' => implode(', ', $this->types)]);
    }

    private function ensureFileExists(?Media $media): ?string
    {
        if (! $media) {
            return null;
        }

        return Storage::disk($media->disk)->exists($media->path)
            ? null
            : __('The physical file is missing from storage.');
    }
}
