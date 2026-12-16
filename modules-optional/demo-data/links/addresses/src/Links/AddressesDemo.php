<?php

declare(strict_types=1);

namespace Modules\DemoData\Links;

use App\Models\Address;
use Modules\DemoData\Contracts\DemoLink;
use Modules\DemoData\DemoContext;

/** demo-data + addresses: one default address for each demo customer, in Riyadh, Jeddah and Dammam. */
final class AddressesDemo implements DemoLink
{
    /** customer key => [label, address, street, building, lat, lng] */
    private const ADDRESSES = [
        'customer1' => ['المنزل', 'حي العليا، الرياض', 'شارع العليا العام', '7421', 24.6907, 46.6850],
        'customer2' => ['المنزل', 'حي الروضة، جدة', 'شارع الأمير سلطان', '3188', 21.5620, 39.1530],
        'customer3' => ['العمل', 'حي الفيصلية، الدمام', 'شارع الملك سعود', '2649', 26.4260, 50.0890],
    ];

    public function name(): string
    {
        return 'addresses';
    }

    public function run(DemoContext $demo): void
    {
        foreach (self::ADDRESSES as $key => [$label, $address, $street, $building, $lat, $lng]) {
            $user = $demo->users[$key] ?? null;

            if ($user === null) {
                continue;
            }

            $demo->mark(Address::query()->create([
                'user_id'         => $user->getKey(),
                'name'            => $label,
                'phone_code'      => '966',
                'phone'           => $user->phone,
                'address'         => $address,
                'street_name'     => $street,
                'building_number' => $building,
                'lat'             => $lat,
                'lng'             => $lng,
                'is_default'      => true,
                'is_active'       => true,
            ]));
        }

        $demo->note('A default address for each customer (Riyadh, Jeddah, Dammam).');
    }
}
