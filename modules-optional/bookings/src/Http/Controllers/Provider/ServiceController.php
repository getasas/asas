<?php

declare(strict_types=1);

namespace Modules\Bookings\Http\Controllers\Provider;

use App\Support\Money;
use App\Support\ProjectCurrency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Bookings\Models\BookableService;
use Modules\Bookings\Support\FieldNames;
use Modules\Bookings\Support\Present;
use Modules\Providers\Models\Provider;

/** The provider's bookable services (`bookings.manage`: owner and manager). The price is before VAT, in SAR. */
class ServiceController
{
    public function index(Provider $provider): JsonResponse
    {
        $currency = ProjectCurrency::code();

        return json(BookableService::query()->where('provider_id', $provider->getKey())->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn (BookableService $s) => Present::service($s, $currency))->all());
    }

    /** Body: name_ar, name_en?, description_*?, category_id?, duration_minutes, price (major units as a string, "120.00"), is_active?, sort_order? */
    public function store(Request $request, Provider $provider): JsonResponse
    {
        $service = new BookableService;
        $service->forceFill($this->values($request, true) + ['provider_id' => $provider->getKey()])->save();
        $service->refresh(); // the stored values (database defaults for is_active and sort_order), not nulls

        return json(Present::service($service, ProjectCurrency::code()), __('Service created.'), headerStatus: 201);
    }

    public function update(Request $request, Provider $provider, int $service): JsonResponse
    {
        $model = BookableService::query()->where('provider_id', $provider->getKey())->findOrFail($service);
        $model->forceFill($this->values($request, false))->save();

        return json(Present::service($model->refresh(), ProjectCurrency::code()), __('Service updated.'));
    }

    /** A deleted service disappears from the lists; bookings already made keep their own copy of it. */
    public function destroy(Provider $provider, int $service): JsonResponse
    {
        BookableService::query()->where('provider_id', $provider->getKey())->findOrFail($service)->delete();

        return json(null, __('Service deleted.'));
    }

    /** @return array<string, mixed> */
    private function values(Request $request, bool $creating): array
    {
        $required = $creating ? 'required' : 'sometimes';
        $data     = $request->validate([
            'name_ar'          => [$required, 'string', 'max:255'],
            'name_en'          => ['sometimes', 'nullable', 'string', 'max:255'],
            'description_ar'   => ['sometimes', 'nullable', 'string', 'max:5000'],
            'description_en'   => ['sometimes', 'nullable', 'string', 'max:5000'],
            'category_id'      => ['sometimes', 'nullable', 'integer'],
            'duration_minutes' => [$required, 'integer', 'min:5', 'max:1440'],
            'price'            => [$required, 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'is_active'        => ['sometimes', 'boolean'],
            'sort_order'       => ['sometimes', 'integer', 'min:0', 'max:65535'],
        ], [], FieldNames::all());

        if (isset($data['price'])) {
            $data['price_minor'] = Money::fromMajor($data['price'], ProjectCurrency::code())->minor;
            unset($data['price']);
        }

        return $data;
    }
}
