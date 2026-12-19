{{-- The cost summary PDF (App\Services\FinancialReportExports), A4 landscape. --}}
@php
    $d = $r['data'];
    $amount = fn ($n) => (float) $n == 0.0 ? '—' : number_format((float) $n, 2);
    $peso = fn ($n) => '₱'.number_format((float) $n, 2);
    $date = fn ($s) => \Illuminate\Support\Carbon::parse($s)->format('M j, Y');
    $labels = array_column($d['projects'][0]['categories'] ?? [], 'label');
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

    <table>
        <tr>
            <td style="width: 30%; vertical-align: top; padding-right: 18px;">
                <h2>By category</h2>
                <table class="data">
                    <thead><tr><th>Category</th><th class="right">Amount</th><th class="right">Share</th></tr></thead>
                    <tbody>
                        @foreach ($d['categories'] as $c)
                            <tr><td>{{ $c['label'] }}</td><td class="right">{{ number_format($c['amount'], 2) }}</td><td class="right">{{ number_format($c['share'], 1) }}%</td></tr>
                        @endforeach
                        <tr class="total"><td>Total cost</td><td class="right">{{ $peso($d['total']) }}</td><td class="right">{{ $d['total'] > 0 ? '100%' : '—' }}</td></tr>
                    </tbody>
                </table>
                <p class="small muted">{{ $d['count'] }} {{ $d['count'] === 1 ? 'expense' : 'expenses' }} across {{ $d['projectCount'] }} {{ $d['projectCount'] === 1 ? 'project' : 'projects' }}.</p>
            </td>
            <td style="vertical-align: top;">
                <h2>By project</h2>
                <table class="data">
                    <thead>
                        <tr>
                            <th>Project</th>
                            <th style="width: 10%;">Status</th>
                            @foreach ($labels as $label)
                                <th class="right" style="width: 10%;">{{ $label }}</th>
                            @endforeach
                            <th class="right" style="width: 11%;">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($d['projects'] as $p)
                            <tr>
                                <td>{{ $p['code'] }}<br><span class="muted">{{ $p['title'] }}</span></td>
                                <td>{{ $p['status'] }}</td>
                                @foreach ($p['categories'] as $c)
                                    <td class="right">{{ $amount($c['amount']) }}</td>
                                @endforeach
                                <td class="right bold">{{ number_format($p['total'], 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="{{ count($labels) + 3 }}" class="muted">No expenses in this period.</td></tr>
                        @endforelse
                        @if ($d['projects'])
                            <tr class="total">
                                <td colspan="2">Total</td>
                                @foreach ($labels as $label)
                                    <td class="right">{{ $amount(collect($d['categories'])->firstWhere('label', $label)['amount'] ?? 0) }}</td>
                                @endforeach
                                <td class="right">{{ $peso($d['total']) }}</td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            </td>
        </tr>
    </table>

    @if ($d['projects'])
        <div style="page-break-before: always;"></div>
        <h2>Expense details, by project</h2>
        <table class="data">
            <thead>
                <tr>
                    <th style="width: 11%;">Date</th>
                    <th>Description</th>
                    <th style="width: 14%;">Category</th>
                    <th style="width: 8%;">Receipt</th>
                    <th style="width: 15%;">Encoded by</th>
                    <th class="right" style="width: 12%;">Amount</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($d['projects'] as $p)
                    <tr class="group"><td colspan="6">{{ $p['code'] }} · {{ $p['title'] }}</td></tr>
                    @foreach ($p['expenses'] as $e)
                        <tr>
                            <td>{{ $date($e['date']) }}</td>
                            <td>{{ $e['description'] }}</td>
                            <td>{{ $e['category'] }}</td>
                            <td>{{ $e['receipt'] ? 'Yes' : 'No' }}</td>
                            <td>{{ $e['encodedBy'] }}</td>
                            <td class="right">{{ number_format($e['amount'], 2) }}</td>
                        </tr>
                    @endforeach
                    <tr><td colspan="5" class="bold">Subtotal</td><td class="right bold">{{ number_format($p['total'], 2) }}</td></tr>
                @endforeach
                <tr class="total">
                    <td colspan="5">Total cost · {{ $d['count'] }} {{ $d['count'] === 1 ? 'expense' : 'expenses' }}</td>
                    <td class="right">{{ $peso($d['total']) }}</td>
                </tr>
            </tbody>
        </table>
    @endif

    <p class="small muted" style="margin-top: 10px;">Active expenses only, by expense date; archived expenses are left out.</p>
</body>
</html>
