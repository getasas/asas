<?php

declare(strict_types=1);

namespace Modules\Commission\Support;

use App\Support\Money;
use Modules\Commission\Models\CommissionDocument;
use Modules\Commission\Models\CommissionLine;
use Modules\Commission\Models\CommissionStatement;

/** The JSON shape of statements, documents and lines. Money is always {minor, amount}. */
final class Presenter
{
    public static function money(int $minor, string $currency): array
    {
        return ['minor' => $minor, 'amount' => Money::ofMinor($minor, $currency)->toMajorString()];
    }

    public static function statement(CommissionStatement $s, bool $withDocuments = false): array
    {
        $out = [
            'id'           => $s->id,
            'provider_id'  => $s->provider_id,
            'period_start' => $s->period_start->toDateString(),
            'period_end'   => $s->period_end->toDateString(),
            'currency'     => $s->currency,
            'commission'   => self::money((int) $s->commission_minor, $s->currency),
            'vat'          => self::money((int) $s->vat_minor, $s->currency),
            'total'        => self::money((int) $s->gross_minor, $s->currency),
            'refund_debt'  => self::money((int) $s->refund_debt_minor, $s->currency),
            'closed_at'    => $s->closed_at->toIso8601String(),
        ];

        if ($withDocuments) {
            $out['documents'] = $s->documents->map(fn (CommissionDocument $d) => self::document($d, true))->all();
        }

        return $out;
    }

    public static function document(CommissionDocument $d, bool $withLines = false): array
    {
        $out = [
            'id'                  => $d->id,
            'statement_id'        => $d->statement_id,
            'type'                => $d->type,
            'number'              => $d->number,
            'issued_at'           => $d->issued_at->toIso8601String(),
            'currency'            => $d->currency,
            'net'                 => self::money((int) $d->net_minor, $d->currency),
            'vat'                 => self::money((int) $d->vat_minor, $d->currency),
            'total'               => self::money((int) $d->gross_minor, $d->currency),
            'seller'              => $d->seller,
            'buyer'               => $d->buyer,
            'references'          => $d->references,
            'content_hash'        => $d->content_hash,
            'authority_submitted' => $d->authority_submitted_at !== null,
        ];

        if ($withLines) {
            $out['lines'] = $d->lines->map(fn (CommissionLine $l) => self::line($l, $d->currency))->all();
        }

        return $out;
    }

    public static function line(CommissionLine $l, string $currency): array
    {
        return [
            'id'               => $l->id,
            'description'      => $l->description,
            'payment_id'       => $l->payment_id,
            'payable_type'     => $l->payable_type,
            'payable_id'       => $l->payable_id,
            'occurred_at'      => $l->occurred_at->toIso8601String(),
            'net'              => self::money((int) $l->net_minor, $currency),
            'vat'              => self::money((int) $l->vat_minor, $currency),
            'total'            => self::money((int) $l->gross_minor, $currency),
            'vat_rate'         => $l->vat_rate,
            'original_line_id' => $l->original_line_id,
        ];
    }
}
