<?php

declare(strict_types=1);

namespace App\Services\Client\Commands;

use App\Models\Address;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AddressCommandService
{
    public function store(Request $request): JsonResponse
    {
        $userId          = $request->user()->id;
        $data            = $request->validated();
        $data['user_id'] = $userId;

        # First address is always default
        if (! Address::where('user_id', $userId)->exists()) {
            $data['is_default'] = true;
        } elseif (! empty($data['is_default'])) {
            $this->clearDefault($userId);
        }

        $address = Address::create($data);

        return json($address->load(Address::geoRelations()), __('Address created'), headerStatus: 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $userId  = $request->user()->id;
        $address = Address::where('user_id', $userId)->findOrFail($id);
        $data    = $request->validated();

        if (! empty($data['is_default'])) {
            $this->clearDefault($userId, $id);
        }

        $address->update($data);

        return json($address->load(Address::geoRelations()), __('Address updated'));
    }

    public function destroy(int $userId, int $id): JsonResponse
    {
        $address    = Address::where('user_id', $userId)->findOrFail($id);
        $wasDefault = $address->is_default;
        $address->delete();

        if ($wasDefault) {
            Address::where('user_id', $userId)->latest()->first()?->update(['is_default' => true]);
        }

        return json(null, __('Address deleted'));
    }

    public function setDefault(int $userId, int $id): JsonResponse
    {
        $address = Address::where('user_id', $userId)->findOrFail($id);
        $this->clearDefault($userId, $id);
        $address->update(['is_default' => true]);

        return json($address, __('Default address updated'));
    }

    private function clearDefault(int $userId, ?int $excludeId = null): void
    {
        $query = Address::where('user_id', $userId)->where('is_default', true);

        if ($excludeId) {
            $query->where('id', '!=', $excludeId);
        }

        $query->update(['is_default' => false]);
    }
}
