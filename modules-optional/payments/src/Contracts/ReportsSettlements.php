<?php

declare(strict_types=1);

namespace Modules\Payments\Contracts;

use Carbon\CarbonInterface;

/**
 * Optional: a driver that can tell what the gateway paid out to each split destination in a time window implements this
 * (the commission module compares it with the ledger). A driver that does not implement it is "not supported": nothing
 * is faked. Kept apart from GatewayDriver so drivers a project wrote itself keep working.
 */
interface ReportsSettlements
{
    /**
     * What the gateway paid to each destination for payments and refunds settled in [from, to), net of refunds, in minor units.
     *
     * @return list<array{destination: string, currency: string, paid_minor: int}>
     */
    public function settlementReport(CarbonInterface $from, CarbonInterface $to): array;
}
