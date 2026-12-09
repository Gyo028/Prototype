{{--
    The work order PDF for the Fabrication or Installation Head (App\Services\WorkOrders).
    dompdf supports most CSS 2.1 but not flexbox or grid: use tables for layout.
    The item list shows names and quantities only, no prices.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $o['code'] }} · Work order</title>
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
        .sign td { padding-top: 34px; width: 50%; }
        .line { border-top: 1px solid #1f2023; padding-top: 3px; margin-right: 24px; }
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
                <div class="bold">{{ $o['code'] }}</div>
                <div class="small muted">Issued {{ $o['sentAt'] }}</div>
            </td>
        </tr>
    </table>

    <h1>WORK ORDER · {{ strtoupper($o['phase']) }}</h1>
    <div class="muted">{{ $o['title'] }} · {{ $o['project'] }}</div>

    <h2>Assignment</h2>
    <table class="info">
        <tr><td class="label">Assigned to</td><td class="bold">{{ $o['head'] }}</td></tr>
        <tr><td class="label">{{ $o['datesLabel'] }}</td><td class="bold">{{ $o['dates'] }}</td></tr>
        @if (! empty($o['egress']))
            <tr><td class="label">Egress (pull-out)</td><td class="bold">{{ $o['egress'] }}</td></tr>
        @endif
        <tr><td class="label">Instructions</td><td>See the attached file: {{ $o['instructionsFile'] }}</td></tr>
    </table>

    <h2>Event</h2>
    <table class="info">
        <tr><td class="label">Event</td><td>{{ $o['event'] }}</td></tr>
        <tr><td class="label">Venue</td><td>{{ $o['venue'] }}</td></tr>
        <tr><td class="label">Client</td><td>{{ $o['customer'] }}</td></tr>
        <tr><td class="label">Project Manager</td><td>{{ $o['manager'] }}{{ $o['managerContact'] ? ' · '.$o['managerContact'] : '' }}</td></tr>
    </table>

    <h2>Items in the approved design</h2>
    @if (count($o['items']))
        <table class="items">
            <thead><tr><th style="width: 6%;">#</th><th>Item</th><th class="right" style="width: 18%;">Quantity</th></tr></thead>
            <tbody>
                @foreach ($o['items'] as $i => $item)
                    <tr>
                        <td class="muted">{{ $i + 1 }}</td>
                        <td>
                            <div>{{ $item['name'] }}</div>
                            @if (! empty($item['description']))
                                <div class="small muted">{{ $item['description'] }}</div>
                            @endif
                        </td>
                        <td class="right">{{ $item['quantity'] }}{{ ! empty($item['unit']) ? ' '.$item['unit'] : '' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <p class="muted">No item list in the approved design. See the design files.</p>
    @endif

    <p class="small muted" style="margin-top: 14px;">The approved design{{ $o['phase'] !== 'Fabrication' ? ', the site assessment and venue photos are' : ' is' }} in the project files link sent with this work order (works until {{ $o['linkUntil'] }}).</p>

    <table class="sign">
        <tr>
            <td><div class="line small">{{ $o['manager'] }} · Project Manager</div></td>
            <td><div class="line small">{{ $o['head'] }} · Received</div></td>
        </tr>
    </table>
</body>
</html>
