<?php

declare(strict_types=1);

namespace Modules\Sliders\Testing;

use Illuminate\Support\Facades\Storage;
use Modules\Media\Models\Media;
use Modules\Sliders\Models\Slider;

/** For sliders tests: an uploaded image and a banner made directly. Call Storage::fake('public') first. */
trait SlidersHelpers
{
    /** An unattached upload, as POST /client/upload leaves it; returns its hash. */
    protected function uploadedImage(): string
    {
        $path = 'uploads/test/'.bin2hex(random_bytes(6)).'.jpg';
        Storage::disk('public')->put($path, 'x');

        return Media::query()->create([
            'hash' => bin2hex(random_bytes(16)), 'disk' => 'public', 'path' => $path, 'original_name' => 'banner.jpg',
            'mime_type' => 'image/jpeg', 'size' => 1, 'collection' => 'default', 'is_temp' => true,
        ])->hash;
    }

    /** @param  array<string, mixed>  $attrs */
    protected function banner(string $title, array $attrs = []): Slider
    {
        return Slider::query()->create($attrs + ['title' => $title]);
    }

    /** @return list<string> the titles of the public list, in order */
    protected function publicTitles(string $query = '', ?string $token = null): array
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        $client = $token ? $this->withToken($token) : $this->withoutToken();

        return array_column($client->getJson('/api/v1/client/sliders'.$query)->assertOk()->json('data'), 'title');
    }
}
