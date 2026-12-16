<?php

declare(strict_types=1);

namespace Modules\Exports\Links;

use App\Support\Money;
use App\Support\ProjectCurrency;
use Modules\Bookings\Enums\BookingStatus;
use Modules\Bookings\Http\Controllers\Admin\BookingController;
use Modules\Exports\Support\AdminListExport;
use Modules\Exports\Support\Column;

/**
 * Link exports + bookings (owned by exports, copied in when both are installed): the admin bookings list, with that
 * list's own filters (status, provider_id, customer_id, from, to). Money is the booking's own prices as the list
 * answers them: this is a copy of the list, not an earnings report (those come from the ledger).
 */
final class BookingsExport extends AdminListExport
{
    public function key(): string
    {
        return 'bookings';
    }

    public function title(): string
    {
        return __('Bookings');
    }

    public function permission(): string
    {
        return 'admin.bookings.index';
    }

    public function rules(): array
    {
        return [
            'status'      => ['sometimes', 'in:'.implode(',', array_column(BookingStatus::cases(), 'value'))],
            'provider_id' => ['sometimes', 'integer'],
            'customer_id' => ['sometimes', 'integer'],
            'from'        => ['sometimes', 'date_format:Y-m-d'],
            'to'          => ['sometimes', 'date_format:Y-m-d'],
        ];
    }

    public function attributes(): array
    {
        return [
            'status'      => __('Status'),
            'provider_id' => __('Provider'),
            'customer_id' => __('Customer'),
            'from'        => __('From date'),
            'to'          => __('To date'),
        ];
    }

    public function columns(): array
    {
        $decimals = Money::exponent(ProjectCurrency::code());

        return [
            Column::number(__('Booking number'), fn (array $booking) => $booking['id']),
            Column::text(__('Status'), fn (array $booking) => BookingStatus::tryFrom($booking['status'])?->label() ?? $booking['status']),
            Column::text(__('Provider'), fn (array $booking) => app()->getLocale() === 'ar'
                ? ($booking['provider']['name_ar'] ?? $booking['provider']['name_en'] ?? null)
                : ($booking['provider']['name_en'] ?? $booking['provider']['name_ar'] ?? null)),
            Column::text(__('Customer'), fn (array $booking) => $booking['customer']['full_name'] ?? null),
            Column::text(__('Customer phone'), fn (array $booking) => $booking['customer']['phone'] ?? null),
            Column::dateTime(__('Start time'), fn (array $booking) => $booking['starts_at']),
            Column::dateTime(__('End time'), fn (array $booking) => $booking['ends_at']),
            Column::money(__('Price before VAT'), fn (array $booking) => $booking['subtotal']['amount'], $decimals),
            Column::money(__('VAT'), fn (array $booking) => $booking['vat']['amount'], $decimals),
            Column::money(__('Booking price with VAT'), fn (array $booking) => $booking['total']['amount'], $decimals),
            Column::text(__('Currency'), fn (array $booking) => $booking['currency']),
            Column::text(__('Payment'), fn (array $booking) => match ($booking['payment_mode']) {
                'online'   => __('Online'),
                'at-venue' => __('At the venue'),
                'none'     => __('No payment'),
                default    => $booking['payment_mode'],
            }),
        ];
    }

    protected function action(): array
    {
        return [BookingController::class, 'index'];
    }
}
