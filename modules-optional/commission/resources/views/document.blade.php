@php
    use App\Support\Money;
    $fmt = fn (int $minor) => Money::ofMinor($minor, $document->currency)->toMajorString();
    $credit = $document->type === 'credit_note';
    $seller = $document->seller ?? [];
    $buyer = $document->buyer ?? [];
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<title>{{ $document->number }}</title>
<style>
    body { font-family: Tahoma, Arial, sans-serif; margin: 2rem; color: #111; }
    h1 { font-size: 1.4rem; margin: 0 0 .25rem; }
    .meta, .parties { display: flex; gap: 2rem; margin: 1rem 0; }
    .parties div { flex: 1; border: 1px solid #ccc; padding: .6rem; }
    table { width: 100%; border-collapse: collapse; margin-top: 1rem; }
    th, td { border: 1px solid #ccc; padding: .35rem .5rem; text-align: start; }
    td.n, th.n { text-align: end; direction: ltr; }
    tfoot td { font-weight: bold; }
    .small { color: #555; font-size: .85rem; }
    @media print { body { margin: 0; } }
</style>
</head>
<body>
<h1>{{ $credit ? 'إشعار دائن / Credit note' : 'فاتورة ضريبية / Tax invoice' }}</h1>
<div class="meta">
    <div>رقم / No.: <strong dir="ltr">{{ $document->number }}</strong></div>
    <div>التاريخ / Date: <span dir="ltr">{{ $document->issued_at->toDateString() }}</span></div>
    @if ($credit && ! empty($document->references))
        <div>يخص الفاتورة / Reverses: <span dir="ltr">{{ implode(', ', $document->references) }}</span></div>
    @endif
</div>
<div class="parties">
    <div>
        <strong>البائع / Seller</strong><br>
        {{ $seller['name'] ?? '' }}<br>
        الرقم الضريبي / VAT no.: <span dir="ltr">{{ $seller['vat_number'] ?? '' }}</span><br>
        السجل التجاري / CR: <span dir="ltr">{{ $seller['commercial_registration'] ?? '' }}</span><br>
        {{ $seller['address'] ?? '' }}
    </div>
    <div>
        <strong>العميل / Buyer</strong><br>
        {{ $buyer['name_ar'] ?? '' }} {{ ! empty($buyer['name_en']) ? '/ '.$buyer['name_en'] : '' }}<br>
        الرقم الضريبي / VAT no.: <span dir="ltr">{{ $buyer['vat_number'] ?? '' }}</span>
        @if (empty($buyer['vat_registered'])) <span class="small">(غير مسجل / not registered)</span> @endif<br>
        السجل التجاري / CR: <span dir="ltr">{{ $buyer['commercial_registration'] ?? '' }}</span>
    </div>
</div>
<table>
    <thead>
        <tr><th>البيان / Description</th><th class="n">قبل الضريبة / Net</th><th class="n">نسبة / Rate %</th><th class="n">الضريبة / VAT</th><th class="n">الإجمالي / Total</th></tr>
    </thead>
    <tbody>
    @foreach ($document->lines as $line)
        <tr>
            <td>{{ $line->description }}</td>
            <td class="n">{{ $fmt((int) $line->net_minor) }}</td>
            <td class="n">{{ $line->vat_rate }}</td>
            <td class="n">{{ $fmt((int) $line->vat_minor) }}</td>
            <td class="n">{{ $fmt((int) $line->gross_minor) }}</td>
        </tr>
    @endforeach
    </tbody>
    <tfoot>
        <tr><td>المجموع / Total ({{ $document->currency }})</td><td class="n">{{ $fmt((int) $document->net_minor) }}</td><td></td><td class="n">{{ $fmt((int) $document->vat_minor) }}</td><td class="n">{{ $fmt((int) $document->gross_minor) }}</td></tr>
    </tfoot>
</table>
<p class="small">Hash: <span dir="ltr">{{ $document->content_hash }}</span></p>
</body>
</html>
