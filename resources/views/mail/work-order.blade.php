{{-- The work order emailed to the Fabrication or Installation Head (App\Mail\WorkOrderMail). --}}
<!DOCTYPE html>
<html lang="en">
<body style="margin:0; padding:24px; background:#f6f4ee; font-family:Arial, Helvetica, sans-serif; color:#1a1a1a;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px; margin:0 auto; background:#ffffff; border-radius:12px; border:1px solid #e5e0d0;">
        <tr>
            <td style="padding:24px;">
                <p style="margin:0; font-size:12px; letter-spacing:1px; color:#b8901a; text-transform:uppercase;">Work order · {{ $order['phase'] }}</p>
                <h1 style="margin:8px 0 4px; font-size:20px;">{{ $order['code'] }}: {{ $order['title'] }}</h1>
                <p style="margin:0 0 16px; font-size:14px; color:#555;">Hi {{ $order['headFirst'] }}, you are assigned to the {{ strtolower($order['phase']) }} of this project.</p>

                <table role="presentation" width="100%" cellpadding="6" cellspacing="0" style="font-size:14px; border-collapse:collapse;">
                    <tr><td style="color:#777; width:32%;">{{ $order['datesLabel'] }}</td><td><b>{{ $order['dates'] }}</b></td></tr>
                    @if (! empty($order['egress']))
                        <tr><td style="color:#777;">Egress (pull-out)</td><td><b>{{ $order['egress'] }}</b></td></tr>
                    @endif
                    <tr><td style="color:#777;">Event</td><td>{{ $order['event'] }}</td></tr>
                    <tr><td style="color:#777;">Venue</td><td>{{ $order['venue'] }}</td></tr>
                    <tr><td style="color:#777;">Client</td><td>{{ $order['customer'] }}</td></tr>
                    <tr><td style="color:#777;">Project</td><td>{{ $order['project'] }}</td></tr>
                </table>

                <p style="margin:20px 0 4px; text-align:center;">
                    <a href="{{ $order['filesUrl'] }}" style="display:inline-block; padding:11px 20px; background:#b8901a; color:#ffffff; text-decoration:none; border-radius:8px; font-size:14px; font-weight:bold;">Open the project files</a>
                </p>
                <p style="margin:0; text-align:center; font-size:12px; color:#777;">
                    The approved design{{ $order['phase'] !== 'Fabrication' ? ', the site assessment and venue photos' : '' }}. No sign-in needed; the link works until {{ $order['linkUntil'] }}.
                </p>

                <p style="margin:20px 0 0; font-size:13px; color:#555;">Attached: the work order ({{ $order['code'] }}.pdf) and the instructions ({{ $order['instructionsFile'] }}).</p>
                <p style="margin:12px 0 0; font-size:13px; color:#777;">Sent by {{ $order['manager'] }}, Project Manager{{ $order['managerContact'] ? ' ('.$order['managerContact'].')' : '' }}, on {{ $order['sentAt'] }}.</p>
            </td>
        </tr>
    </table>
</body>
</html>
