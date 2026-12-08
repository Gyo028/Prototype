{{-- The project files page linked from a work order email (WorkOrderFilesController). No sign-in. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $code }} · Project files</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 20px 14px; background: #f6f4ee; font-family: Arial, Helvetica, sans-serif; color: #1a1a1a; }
        .wrap { max-width: 720px; margin: 0 auto; }
        .card { background: #fff; border: 1px solid #e5e0d0; border-radius: 12px; padding: 18px; margin-bottom: 14px; }
        .kicker { margin: 0; font-size: 12px; letter-spacing: 1px; color: #b8901a; text-transform: uppercase; }
        h1 { margin: 6px 0 2px; font-size: 20px; }
        h2 { margin: 0 0 10px; font-size: 15px; }
        .muted { color: #6b6b6b; font-size: 13px; margin: 2px 0 0; }
        .files { display: grid; gap: 8px; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); }
        .file { border: 1px solid #ebe6d6; border-radius: 10px; padding: 10px 12px; }
        .file .label { font-size: 11px; color: #6b6b6b; }
        .file .name { font-size: 14px; font-weight: bold; word-break: break-word; margin: 2px 0 6px; }
        .file a { color: #8a6a10; font-size: 13px; font-weight: bold; text-decoration: none; margin-right: 12px; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        td, th { padding: 7px 4px; border-bottom: 1px solid #eee; text-align: left; }
        th { font-size: 12px; color: #6b6b6b; font-weight: normal; }
        .right { text-align: right; }
        .note { background: #fdf3dc; color: #6b4d06; border-radius: 10px; padding: 12px; font-size: 14px; }
    </style>
</head>
<body>
<div class="wrap">
    <div class="card">
        <p class="kicker">Work order · {{ $phase }}</p>
        <h1>{{ $code }}: {{ $title }}</h1>
        <p class="muted">{{ $head ? $head.' · ' : '' }}{{ $dates }}</p>
        <p class="muted">{{ $venue }}</p>
    </div>

    @if ($replaced)
        <div class="card"><p class="note">This work order was replaced by a newer one. Open the link in the latest work order email.</p></div>
    @else
        @if (count($workOrder))
            <div class="card">
                <h2>Work order</h2>
                <div class="files">
                    @foreach ($workOrder as $f)
                        <div class="file">
                            <div class="label">{{ $f['label'] }}</div>
                            <div class="name">{{ $f['name'] }}</div>
                            <a href="{{ $f['url'] }}" target="_blank" rel="noopener">View</a><a href="{{ $f['download'] }}">Download</a>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="card">
            <h2>Approved design{{ $design ? ' · version '.$design['version'] : '' }}</h2>
            @if ($design && (count($design['files']) || $design['link']))
                <div class="files">
                    @foreach ($design['files'] as $f)
                        <div class="file">
                            <div class="label">{{ $f['label'] }}</div>
                            <div class="name">{{ $f['name'] }}</div>
                            <a href="{{ $f['url'] }}" target="_blank" rel="noopener">View</a><a href="{{ $f['download'] }}">Download</a>
                        </div>
                    @endforeach
                    @if ($design['link'])
                        <div class="file">
                            <div class="label">Shared by the designer</div>
                            <div class="name">External design link</div>
                            <a href="{{ $design['link'] }}" target="_blank" rel="noopener noreferrer">Open</a>
                        </div>
                    @endif
                </div>
            @else
                <p class="muted">No design files. Ask the Project Manager.</p>
            @endif

            @if ($design && count($design['items']))
                <h2 style="margin-top: 16px;">Items</h2>
                <table>
                    <thead><tr><th>Item</th><th class="right">Quantity</th></tr></thead>
                    <tbody>
                        @foreach ($design['items'] as $item)
                            <tr><td>{{ $item['name'] }}</td><td class="right">{{ $item['quantity'] }}{{ $item['unit'] ? ' '.$item['unit'] : '' }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        @if (count($site))
            <div class="card">
                <h2>Site assessment</h2>
                <div class="files">
                    @foreach ($site as $f)
                        <div class="file">
                            <div class="label">{{ $f['label'] }}</div>
                            <div class="name">{{ $f['name'] }}</div>
                            <a href="{{ $f['url'] }}" target="_blank" rel="noopener">View</a><a href="{{ $f['download'] }}">Download</a>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    @endif

    <p class="muted" style="text-align: center;">This page works until {{ $until }}. Please don't forward it outside the team.</p>
</div>
</body>
</html>
