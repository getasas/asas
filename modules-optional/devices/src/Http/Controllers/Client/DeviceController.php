<?php

declare(strict_types=1);

namespace Modules\Devices\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\Devices\Http\Requests\NotificationDeviceRequest;

class DeviceController extends Controller
{
    public function register(NotificationDeviceRequest $request): JsonResponse
    {
        $device = $request->user()->devices()->updateOrCreate(
            ['device_id' => $request->input('device_id')],
            ['token' => $request->input('device_token'), 'type' => $request->input('device_type')],
        );

        // Registering again proves the device is alive even when nothing changed (devices:prune reads updated_at).
        $device->touch();

        return json(null, __('Device registered'));
    }
}
