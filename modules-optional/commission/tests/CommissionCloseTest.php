<?php

declare(strict_types=1);

namespace Modules\Commission\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use LogicException;
use Modules\Commission\Contracts\InvoiceAuthority;
use Modules\Commission\Events\CommissionDocumentIssued;
use Modules\Commission\Events\CommissionStatementClosed;
use Modules\Commission\Events\CommissionUnattributed;
use Modules\Commission\Models\CommissionDocument;
use Modules\Commission\Models\CommissionLine;
use Modules\Commission\Models\CommissionSequence;
use Modules\Commission\Models\CommissionStatement;
use Modules\Commission\Services\CommissionCloser;
use Modules\Commission\Testing\CommissionHelpers;
use Modules\Ledger\AccountType;
use Modules\Ledger\Ledger;
use Modules\Ledger\Models\LedgerEntry;
use Modules\Ledger\Platform;
use Modules\Payments\Models\Payment;
use Modules\Payments\Services\Chargebacks;
use Tests\TestCase;

final class CommissionCloseTest extends TestCase
{
    use CommissionHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootCommission();
        config(['commission.period' => 'monthly', 'commission.numbering' => 'yearly', 'commission.prefix' => 'COM', 'commission.timezone' => 'Asia/Riyadh']);
        Carbon::setTestNow('2026-12-10 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function closer(): CommissionCloser
    {
        return app(CommissionCloser::class);
    }

    private function balance(string $type): int
    {
        return app(Ledger::class)->balance(new Platform, $type, 'SAR')->minor;
    }

    /** A paid 100.00 payment of provider A: the provider gets 90.00, the platform part 10.00 is commission 8.70 plus VAT 1.30. */
    private function paidFor(string $reference = 'order-1', string $destination = 'dest_A'): array
    {
        $provider = $this->activeProvider();
        $payment  = $this->pay(10000, $reference, [$destination => 9000]);
        $this->link($destination, $provider);

        return [$provider, $payment];
    }

    public function test_a_completed_month_becomes_an_invoice_with_the_ledgers_commission_and_vat(): void
    {
        [$provider] = $this->paidFor();

        $result = $this->closer()->closeDue(Carbon::parse('2027-01-05'));

        $this->assertCount(1, $result['statements']);
        $statement = $result['statements'][0];
        $this->assertSame($provider->getKey(), $statement->provider_id);
        $this->assertSame('2026-12-01', $statement->period_start->toDateString());
        $this->assertSame('2026-12-31', $statement->period_end->toDateString());

        $invoice = $statement->documents()->firstOrFail();
        $this->assertSame('invoice', $invoice->type);
        $this->assertSame('COM-2026-000001', $invoice->number);
        $this->assertSame([870, 130, 1000], [$invoice->net_minor, $invoice->vat_minor, $invoice->gross_minor]);
        $this->assertSame($this->balance(AccountType::COMMISSION), (int) $invoice->net_minor, 'the invoice carries exactly what the ledger posted');
        $this->assertSame($this->balance(AccountType::VAT_PAYABLE), (int) $invoice->vat_minor);

        $line = $invoice->lines()->firstOrFail();
        $this->assertSame('15', $line->vat_rate);
        $this->assertSame(1000, (int) $line->gross_minor);
        $this->assertTrue($invoice->buyer['vat_registered'] === false, 'a provider without a VAT number is recorded, not refused');
        $this->assertSame(64, strlen($invoice->content_hash));
    }

    public function test_closing_twice_issues_nothing_new_and_a_period_that_is_not_complete_is_left_open(): void
    {
        $this->paidFor();

        $this->assertCount(0, $this->closer()->closeDue(Carbon::parse('2026-12-20'))['statements'], 'December is not over yet');
        $this->assertCount(1, $this->closer()->closeDue(Carbon::parse('2027-01-05'))['statements']);
        $this->assertCount(0, $this->closer()->closeDue(Carbon::parse('2027-01-05'))['statements']);
        $this->artisan('commission:close-period', ['--at' => '2027-01-06'])->assertExitCode(0);

        $this->assertSame(1, CommissionStatement::query()->count());
        $this->assertSame(1, CommissionDocument::query()->count());
        $this->assertSame(1, CommissionLine::query()->count());
    }

    public function test_a_refund_after_the_invoice_is_a_credit_note_that_names_the_invoice(): void
    {
        [, $payment] = $this->paidFor();
        $this->closer()->closeDue(Carbon::parse('2027-01-05'));

        Carbon::setTestNow('2027-01-10 12:00:00');
        $this->refund($payment, 'rf-1', 10000); // all of it: commission and VAT go back

        $this->closer()->closeDue(Carbon::parse('2027-02-03'));

        $invoice = CommissionDocument::query()->where('type', 'invoice')->firstOrFail();
        $credit  = CommissionDocument::query()->where('type', 'credit_note')->firstOrFail();

        $this->assertSame('COM-2027-000001', $credit->number, 'the counter restarts with the year');
        $this->assertSame([-870, -130, -1000], [$credit->net_minor, $credit->vat_minor, $credit->gross_minor]);
        $this->assertSame([$invoice->number], $credit->references);
        $this->assertSame((int) $invoice->lines()->value('id'), (int) $credit->lines()->value('original_line_id'));
        $this->assertSame(1000, (int) $invoice->gross_minor, 'the issued invoice never changes');
        $this->assertSame(0, $this->balance(AccountType::COMMISSION));
    }

    public function test_a_late_chargeback_is_a_credit_note_issued_now_and_a_won_dispute_is_invoiced_again(): void
    {
        [$provider, $payment] = $this->paidFor();
        $this->closer()->closeDue(Carbon::parse('2027-01-05'));
        $invoice = CommissionDocument::query()->where('type', 'invoice')->firstOrFail();

        // The December period is closed; the chargeback comes in January (council 2026-12-13: a late entry goes on a
        // document issued now, each line keeps its own date and points at the invoiced line of the original supply).
        Carbon::setTestNow('2027-01-10 12:00:00');
        $chargeback = app(Chargebacks::class)->record($payment, 'dp-late', null, 300);
        $this->closer()->closeDue(Carbon::parse('2027-02-03'));

        $credit = CommissionDocument::query()->where('type', 'credit_note')->firstOrFail();
        $line   = $credit->lines()->firstOrFail();
        $this->assertSame([-870, -130], [$credit->net_minor, $credit->vat_minor]);
        $this->assertSame([$invoice->number], $credit->references);
        $this->assertSame((int) $invoice->lines()->value('id'), (int) $line->original_line_id);
        $this->assertStringStartsWith('Chargeback of commission on payment', $line->description);
        $this->assertSame('2027-01', $credit->issued_at->format('Y-m'));
        $this->assertSame(9000, (int) $credit->statement->refund_debt_minor, 'the provider owes its own share (information on the statement)');

        // Won in February: the commission is earned again on the next invoice.
        Carbon::setTestNow('2027-02-10 12:00:00');
        app(Chargebacks::class)->won($chargeback);
        $this->closer()->closeDue(Carbon::parse('2027-03-03'));

        $again = CommissionDocument::query()->where('type', 'invoice')->orderByDesc('id')->firstOrFail();
        $this->assertNotSame($invoice->getKey(), $again->getKey());
        $this->assertSame([870, 130], [$again->net_minor, $again->vat_minor]);
        $this->assertStringContainsString('dispute won', $again->lines()->value('description'));
        $this->assertSame(870, $this->balance(AccountType::COMMISSION));
        $this->assertSame($provider->getKey(), (int) $again->statement->provider_id);
    }

    public function test_a_refund_of_the_platforms_own_sale_is_not_commission_and_is_never_listed(): void
    {
        $this->pay(11500, 'order-sale', []);
        $this->refund(Payment::query()->where('reference', 'order-sale')->firstOrFail(), 'rf-sale', 11500);

        $result = $this->closer()->closeDue(Carbon::parse('2027-01-05'));

        $this->assertSame([], $result['unattributed']);
        $this->assertSame([], $result['statements']);
    }

    public function test_a_posting_no_single_provider_can_be_named_for_is_listed_and_counted_and_invoiced_once_linked(): void
    {
        Event::fake([CommissionUnattributed::class, CommissionStatementClosed::class, CommissionDocumentIssued::class]);

        $provider = $this->activeProvider();
        $this->pay(10000, 'order-unlinked', ['dest_X' => 9000]);                   // destination not linked to a provider
        $this->pay(10000, 'order-two', ['dest_Y' => 4000, 'dest_Z' => 4000]);      // several destinations

        $result = $this->closer()->closeDue(Carbon::parse('2027-01-05'));

        $this->assertSame([], $result['statements']);
        $this->assertSame(['destination_not_linked' => 1, 'several_destinations' => 1], $result['unattributed']);
        Event::assertDispatched(CommissionUnattributed::class, fn ($e) => $e->count === 2);

        $this->artisan('commission:close-period', ['--at' => '2027-01-05'])->expectsOutputToContain('NOT invoiced')->assertExitCode(0);

        $this->api('GET', '/admin/commission/unattributed', $this->superAdmin())->assertOk()->assertJsonCount(2, 'data.items');

        $this->link('dest_X', $provider); // now the first one is attributed
        $result = $this->closer()->closeDue(Carbon::parse('2027-01-05'));

        $this->assertCount(1, $result['statements']);
        $this->assertSame(['several_destinations' => 1], $result['unattributed']);
    }

    public function test_the_number_comes_back_when_the_issue_fails_so_numbers_have_no_gap(): void
    {
        $this->paidFor();

        Event::listen('eloquent.creating: '.CommissionLine::class, function (): void {
            throw new LogicException('boom');
        });

        try {
            $this->closer()->closeDue(Carbon::parse('2027-01-05'));
            $this->fail('the close should have failed');
        } catch (LogicException) {
        }

        $this->assertSame(0, CommissionStatement::query()->count());
        $this->assertSame(0, CommissionDocument::query()->count());
        $this->assertSame(0, (int) CommissionSequence::query()->value('last_number'), 'the rollback gave the number back');

        Event::forget('eloquent.creating: '.CommissionLine::class);

        $this->closer()->closeDue(Carbon::parse('2027-01-05'));
        $this->assertSame('COM-2026-000001', CommissionDocument::query()->firstOrFail()->number);
    }

    public function test_numbers_run_on_across_providers_and_can_be_continuous(): void
    {
        config(['commission.numbering' => 'continuous']);
        $this->paidFor('order-a', 'dest_A');
        $this->paidFor('order-b', 'dest_B');

        $this->closer()->closeDue(Carbon::parse('2027-01-05'));

        $this->assertSame(['COM-000001', 'COM-000002'], CommissionDocument::query()->orderBy('id')->pluck('number')->all());
    }

    public function test_a_weekly_period_runs_monday_to_sunday(): void
    {
        config(['commission.period' => 'weekly']);
        $this->paidFor(); // Thursday 2026-12-10

        $statement = $this->closer()->closeDue(Carbon::parse('2026-12-16'))['statements'][0];

        $this->assertSame(['2026-12-07', '2026-12-13'], [$statement->period_start->toDateString(), $statement->period_end->toDateString()]);
    }

    public function test_an_issued_document_cannot_be_changed_or_deleted_except_the_authority_result(): void
    {
        $this->paidFor();
        $this->closer()->closeDue(Carbon::parse('2027-01-05'));
        $document = CommissionDocument::query()->firstOrFail();

        foreach ([
            'edit'        => fn () => $document->forceFill(['net_minor' => 1])->save(),
            'delete'      => fn () => $document->delete(),
            'edit a line' => fn () => CommissionLine::query()->firstOrFail()->forceFill(['net_minor' => 5])->save(),
        ] as $what => $try) {
            try {
                $try();
                $this->fail("{$what} must be refused");
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(870, (int) $document->fresh()->net_minor);

        $document->fresh()->forceFill(['authority' => ['uuid' => 'x'], 'authority_submitted_at' => now()])->save(); // the one allowed change
        $this->assertNotNull($document->fresh()->authority_submitted_at);
    }

    public function test_the_authority_seam_is_called_after_commit_and_a_failure_is_retried(): void
    {
        $authority = new class implements InvoiceAuthority
        {
            public bool $fail = true;

            public function enabled(): bool
            {
                return true;
            }

            public function submit(CommissionDocument $document): ?array
            {
                if ($this->fail) {
                    throw new \RuntimeException('authority down');
                }

                return ['uuid' => 'u-'.$document->number];
            }
        };
        $this->app->instance(InvoiceAuthority::class, $authority);
        $this->paidFor();

        $this->closer()->closeDue(Carbon::parse('2027-01-05'));
        $document = CommissionDocument::query()->firstOrFail();
        $this->assertNull($document->authority_submitted_at, 'a failure leaves it pending');

        $authority->fail = false;
        $this->artisan('commission:submit-pending')->assertExitCode(0);

        $document->refresh();
        $this->assertNotNull($document->authority_submitted_at);
        $this->assertSame(['uuid' => 'u-COM-2026-000001'], $document->authority);
    }

    public function test_a_provider_without_a_closed_period_sees_nothing_and_money_is_never_moved(): void
    {
        [, $payment] = $this->paidFor();
        $before      = LedgerEntry::query()->count();

        $this->closer()->closeDue(Carbon::parse('2027-01-05'));

        $this->assertSame($before, LedgerEntry::query()->count(), 'the module posts nothing to the ledger');
        $this->assertNotNull($payment);
    }
}
