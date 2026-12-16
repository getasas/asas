<?php

declare(strict_types=1);

namespace Modules\Exports\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Exports\Enums\ExportStatus;

/** One requested export. Written only by the module (fully guarded). */
class Export extends Model
{
    protected $table = 'exports';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'filters'     => 'array',
            'status'      => ExportStatus::class,
            'finished_at' => 'datetime',
            'expires_at'  => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function downloadName(): string
    {
        return "{$this->list}-{$this->created_at->format('Y-m-d')}-{$this->getKey()}.{$this->format}";
    }

    /** The stored reason in the current language. */
    public function errorMessage(): ?string
    {
        return match ($this->error) {
            null               => null,
            'too_many_rows'    => __('The list has more rows than an export allows. Narrow it with a filter.'),
            'list_unavailable' => __('This list can no longer be exported.'),
            'forbidden'        => __('You are no longer allowed to export this list.'),
            'list_changed'     => __('The list changed while it was exported. Please try again.'),
            'not_run'          => __('The export did not finish. Check that a queue worker is running, then try again.'),
            default            => __('The export failed. Please try again.'),
        };
    }
}
