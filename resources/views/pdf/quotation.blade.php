{{--
    Capstone Scope #14: the downloadable project quotation (App\Services\QuotationPdf).
    dompdf supports most CSS 2.1 but not flexbox or grid: use tables for layout.
    "DejaVu Sans" is built into dompdf and has the peso sign.
--}}
@php
    $peso = fn ($n) => '₱'.number_format((float) $n, 2);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $code }} · Quotation</title>
    <style>
        @page { margin: 18mm 18mm 20mm 18mm; }
        * { font-family: "DejaVu Sans", sans-serif; }
        body { font-size: 9.5pt; color: #1f2023; line-height: 1.45; }
        h1 { font-size: 16pt; margin: 18px 0 2px; letter-spacing: 1px; }
        h2 { font-size: 10.5pt; margin: 18px 0 6px; padding-bottom: 3px; border-bottom: 1.5px solid #c99a2e; text-transform: uppercase; letter-spacing: .5px; }
        table { width: 100%; border-collapse: collapse; }
        .muted { color: #6b6b6b; }
        .small { font-size: 8pt; }
        .right { text-align: right; }
        .bold { font-weight: bold; }
        .info td { padding: 3px 0; vertical-align: top; }
        .info td.label { width: 28%; color: #6b6b6b; }
        .items th { background: #f4efe2; font-size: 8pt; text-align: left; padding: 5px 6px; }
        .items td { padding: 5px 6px; border-bottom: 1px solid #eee; vertical-align: top; }
        .items .total td { border-top: 1.5px solid #1f2023; border-bottom: none; font-weight: bold; }
    </style>
</head>
<body>
    <table>
        <tr>
            <td style="width: 60px;">
                @if ($logo)
                    <img src="{{ $logo }}" alt="" style="width: 52px; height: 52px;">
                @endif
            </td>
            <td>
                <div class="bold" style="font-size: 12pt;">{{ $business['name'] }}</div>
                <div class="small muted">{{ $business['address'] }} · {{ $business['contact'] }}</div>
            </td>
            <td class="right">
                <div class="bold">{{ $code }}</div>
                <div class="small muted">Version {{ $version }} · {{ $date }}</div>
            </td>
        </tr>
    </table>

    <h1>QUOTATION</h1>

    <h2>Project</h2>
    <table class="info">
        <tr><td class="label">Customer</td><td>{{ $customer }}</td></tr>
        <tr><td class="label">Event type</td><td>{{ $eventType }}</td></tr>
        <tr><td class="label">Event date</td><td>{{ $eventDate }}</td></tr>
        <tr><td class="label">Venue</td><td>{{ $venue }}</td></tr>
    </table>

    <h2>Items</h2>
    <table class="items">
        <thead>
            <tr>
                <th style="width: 6%;">#</th>
                <th>Item</th>
                <th class="right" style="width: 12%;">Qty</th>
                <th class="right" style="width: 20%;">Unit price</th>
                <th class="right" style="width: 20%;">Subtotal</th>
            </tr>
        </thead>
        <tbody>
            @php
                // Design and decor, then Logistics and venue; headings only when both have lines.
                $sections = collect(['decor' => 'Design and decor', 'logistics' => 'Logistics and venue'])
                    ->map(fn ($label, $key) => ['label' => $label, 'items' => collect($items)->filter(fn ($it) => ($it['section'] ?? 'decor') === $key)->values()])
                    ->filter(fn ($s) => $s['items']->isNotEmpty());
                $grouped = $sections->count() > 1;
                $n = 0;
            @endphp
            @foreach ($sections as $section)
                @if ($grouped)
                    <tr><td colspan="5" style="padding-top: 8px; font-weight: bold; font-size: 8pt; text-transform: uppercase; color: #8b6914;">{{ $section['label'] }}</td></tr>
                @endif
            @foreach ($section['items'] as $item)
                <tr>
                    <td>{{ ++$n }}</td>
                    <td>
                        {{ $item['name'] }}
                        @if ($item['description'])
                            <div class="small muted">{{ $item['description'] }}</div>
                        @endif
                    </td>
                    <td class="right">{{ $item['quantity'] }}{{ $item['unit'] ? ' '.$item['unit'] : '' }}</td>
                    <td class="right">{{ $peso($item['unitPrice']) }}</td>
                    <td class="right">{{ $peso($item['subtotal']) }}</td>
                </tr>
            @endforeach
                @if ($grouped)
                    <tr><td colspan="4" class="right muted">{{ $section['label'] }} subtotal</td><td class="right">{{ $peso($section['items']->sum('subtotal')) }}</td></tr>
                @endif
            @endforeach
            <tr class="total">
                <td colspan="4" class="right">Total</td>
                <td class="right">{{ $peso($total) }}</td>
            </tr>
        </tbody>
    </table>
</body>
</html>