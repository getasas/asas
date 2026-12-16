<?php

declare(strict_types=1);

namespace Modules\Exports\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\Bookings\Testing\BookingsHelpers;
use Modules\Exports\Models\Export;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

/** The bookings export is the admin bookings list: its filters, its prices as amounts beside the currency. */
final class ExportsBookingsLinkTest extends TestCase
{
    use BookingsHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresAdmin();
        $this->seed();
        $this->bootBookings();
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        $this->tearDownBookings();
        parent::tearDown();
    }

    /** @return list<list<mixed>> */
    private function exportRows(array $filters): array
    {
        $this->api('POST', '/admin/exports', $this->superAdmin(), ['list' => 'bookings', 'filters' => $filters])
            ->assertCreated()->assertJsonPath('data.status', 'ready');

        $reader = new Reader;
        $reader->open(Storage::disk('local')->path(Export::query()->orderByDesc('id')->firstOrFail()->file_path));
        $rows = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }

        $reader->close();

        return $rows;
    }

    public function test_bookings_are_exported_with_the_filters_of_the_admin_list(): void
    {
        [$provider, , $service] = $this->bookableProvider();
        $customer               = $this->client();
        $this->book($customer, $provider, [$service->id], $this->at('2026-12-15', '10:00'))->assertCreated();

        $rows = $this->exportRows(['customer_id' => $customer->id]);

        $this->assertCount(2, $rows);
        $this->assertSame('Booking number', $rows[0][0]);
        $this->assertSame(100.0, (float) $rows[1][7]);
        $this->assertSame(15.0, (float) $rows[1][8]);
        $this->assertSame(115.0, (float) $rows[1][9]);
        $this->assertSame('SAR', $rows[1][10]);
        $this->assertSame('2026-12-15 10:00', $rows[1][5]->format('Y-m-d H:i'));

        $this->assertCount(1, $this->exportRows(['status' => 'completed']));
    }
}
