<?php

declare(strict_types=1);

namespace Modules\Media\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Modules\Media\Models\Media;

class CleanOrphanedMedia extends Command
{
    protected $signature = 'media:clean-orphaned';

    protected $description = 'Delete temporary media files older than the configured TTL';

    public function handle(): int
    {
        $this->info('Cleaning orphaned media files...');

        $ttlHours = max(1, (int) config('media.orphan_ttl_hours', 6));
        $cutoff   = Carbon::now()->subHours($ttlHours);

        $media = Media::query()
            ->where('is_temp', true)
            ->whereNull('model_id')
            ->where('created_at', '<', $cutoff)
            ->get();

        log_activity('info', [
            'message' => 'Cleaning orphaned media files',
            'data'    => [
                'count'     => $media->count(),
                'ttl_hours' => $ttlHours,
                'cutoff'    => $cutoff->toDateTimeString(),
                'disk'      => config('media.disk', 'public'),
            ],
        ]);

        $deletedCount = 0;

        foreach ($media as $item) {
            $item->forceDelete();
            $this->info("Deleted: {$item->path}");
            $deletedCount++;
        }

        $this->info("Cleaned {$deletedCount} orphaned media file(s).\n");

        return self::SUCCESS;
    }
}
