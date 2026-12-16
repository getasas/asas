<?php

declare(strict_types=1);

namespace App\Services\Client\Queries;

use App\Models\Address;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AddressQueryService
{
    public function index(Request $request): JsonResponse
    {
        $addresses = Address::query()
            ->where('user_id', $request->user()->id)
            ->with(Address::geoRelations())
            ->latest()
            ->get();

        return json($addresses, __('Addresses retrieved'));
    }

    public function show(int $id): JsonResponse
    {
        $address = Address::query()
            ->where('user_id', auth('api')->id())
            ->with(Address::geoRelations())
            ->findOrFail($id);

        return json($address, __('Address retrieved'));
    }
}
