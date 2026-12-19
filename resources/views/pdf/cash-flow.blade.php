{{-- The cash flow statement PDF (App\Services\FinancialReportExports). --}}
@php
    $d = $r['data'];
    $amount = fn ($n) => number_format((float) $n, 2);
    $peso = fn ($n) => '₱'.number_format((float) $n, 2);
    $date = fn ($s) => \Illuminate\Support\Carbon::parse($s)->format('M j, Y');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $r['title'] }} · {{ $r['period']['label'] }}</title>
    @include('pdf.partials.report-head')
</head>
<body>
    @include('pdf.partials.report-letterhead')

    <h2>Summary</h2>
    <table class="data">
        <tr class="group"><td colspan="2">Cash in (verified customer payments)</td></tr>
        @foreach ($d['inByBill'] as $line)
            <tr><td class="indent">{{ $line['label'] }}</td><td class="right">{{ $amount($line['amount']) }}</td></tr>
        @endforeach
        <tr><td class="bold">Total cash in</td><td class="right bold">{{ $peso($d['cashIn']) }}</td></tr>

        <tr class="group"><td colspan="2">Cash out (project expenses)</td></tr>
        @foreach ($d['outByCategory'] as $line)
            <tr><td class="indent">{{ $line['label'] }}</td><td class="right">({{ $amount($line['amount']) }})</td></tr>
        @endforeach
        <tr><td class="bold">Total cash out</td><td class="right bold">({{ $peso($d['cashOut']) }})</td></tr>

        <tr class="total">
            <td>Net cash flow</td>
            <td class="right">{{ $d['net'] < 0 ? '('.$peso(abs($d['net'])).')' : $peso($d['net']) }}</td>
        </tr>
    </table>

    <h2>Cash in</h2>
    <table class="data">
        <thead>
            <tr>
                <th style="width: 13%;">Date paid</th>
                <th>Project</th>
                <th style="width: 16%;">Bill</th>
                <th style="width: 9%;">Method</th>
                <th style="width: 16%;">Reference</th>
                <th class="right" style="width: 14%;">Amount</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($d['cashInRows'] as $p)
                <tr>
                    <td>{{ $date($p['date']) }}</td>
                    <td>{{ $p['code'] }}<br><span class="muted">{{ $p['project'] }}</span></td>
                    <td>{{ $p['bill'] }}</td>
                    <td>{{ $p['method'] }}</td>
                    <td>{{ $p['reference'] ?? '—' }}</td>
                    <td class="right">{{ $amount($p['amount']) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">No verified payments in this period.</td></tr>
            @endforelse
            <tr class="total">
                <td colspan="5">Total cash in · {{ $d['inCount'] }} {{ $d['inCount'] === 1 ? 'payment' : 'payments' }}</td>
                <td class="right">{{ $peso($d['cashIn']) }}</td>
            </tr>
        </tbody>
    </table>

    <h2>Cash out</h2>
    <table class="data">
        <thead>
            <tr>
                <th style="width: 13%;">Date</th>
                <th style="width: 17%;">Project</th>
                <th>Description</th>
                <th style="width: 16%;">Category</th>
                <th class="right" style="width: 14%;">Amount</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($d['cashOutRows'] as $e)
                <tr>
                    <td>{{ $date($e['date']) }}</td>
                    <td>{{ $e['code'] }}</td>
                    <td>{{ $e['description'] }}</td>
                    <td>{{ $e['category'] }}</td>
                    <td class="right">{{ $amount($e['amount']) }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="muted">No expenses in this period.</td></tr>
            @endforelse
            <tr class="total">
                <td colspan="4">Total cash out · {{ $d['outCount'] }} {{ $d['outCount'] === 1 ? 'expense' : 'expenses' }}</td>
                <td class="right">({{ $peso($d['cashOut']) }})</td>
            </tr>
        </tbody>
    </table>

    <p class="small muted" style="margin-top: 10px;">
        Cash in counts only payments verified by the Project Manager, by the date the customer paid.
        Cash out counts active expenses by their expense date; archived expenses are left out.
    </p>
</body>
</html>
