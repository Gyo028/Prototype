{{-- The customer's request decision (App\Mail\RequestDecisionMail). --}}
@extends('mail.layout')

@section('title', $approved ? 'Your request has been approved' : "We can't take this request")
@section('preview', $approved ? 'Next step: book your consultation.' : 'See the remarks from our team.')

@section('content')
    @if ($approved)
        <span style="display:inline-block; padding:4px 12px; border-radius:999px; background-color:#E6F2DD; color:#2F6B12; font-size:12px; font-weight:bold;">&#10003; Request approved</span>
    @else
        <span style="display:inline-block; padding:4px 12px; border-radius:999px; background-color:#FCE7E7; color:#A32D2D; font-size:12px; font-weight:bold;">Request not approved</span>
    @endif

    <h1 style="margin:14px 0 8px; font-size:22px; line-height:28px; color:#111111;">{{ $approved ? 'Your request has been approved' : "We can't take this request" }}</h1>
    <p style="margin:0 0 18px; font-size:15px; line-height:22px; color:#333333;">
        Hi {{ $firstName }},
        @if ($approved)
            our team reviewed your request and approved it. The next step is a 1-hour consultation to talk through your request.
        @else
            our team reviewed your request, and we're sorry we can't take it. Please see the remarks below.
        @endif
    </p>

    @if (! $approved && $remarks)
        <p style="margin:0 0 4px; font-size:12px; color:#666666;">Remarks from our team</p>
        <p style="margin:0 0 18px; padding:10px 14px; background-color:#FFF7F7; border-left:3px solid #A32D2D; font-size:14px; line-height:21px; color:#333333; white-space:pre-line;">{{ $remarks }}</p>
    @endif

    {{-- The project (approved) or the request (rejected). --}}
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 18px; background-color:#FBF7EE; border:1px solid #EADFC2; border-radius:12px;">
        <tr>
            <td style="padding:14px 16px;">
                <p style="margin:0 0 6px; font-size:11px; letter-spacing:1px; font-weight:bold; color:#8B6914; text-transform:uppercase;">{{ $approved ? 'Your project' : 'Your request' }}</p>
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px; line-height:20px;">
                    @foreach ($rows as [$label, $value])
                        <tr>
                            <td valign="top" style="padding:4px 12px 4px 0; width:38%; color:#777777;">{{ $label }}</td>
                            <td valign="top" style="padding:4px 0; color:#111111; {{ $loop->first ? 'font-weight:bold;' : '' }}">{{ $value }}</td>
                        </tr>
                    @endforeach
                </table>
            </td>
        </tr>
    </table>

    @if ($approved)
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 20px; border:2px solid #C9A013; border-radius:12px;">
            <tr>
                <td style="padding:14px 16px;">
                    <p style="margin:0; font-size:15px; font-weight:bold; color:#111111;">Next step: book your consultation</p>
                    <p style="margin:4px 0 12px; font-size:13px; line-height:19px; color:#555555;">Pick a time that works for you, online or face to face.</p>
                    <table role="presentation" cellpadding="0" cellspacing="0">
                        <tr>
                            <td style="border-radius:8px; background-color:#C9A013;">
                                <a href="{{ $buttonUrl }}" style="display:inline-block; padding:11px 20px; font-size:14px; font-weight:bold; color:#FFFFFF; text-decoration:none; border-radius:8px;">{{ $buttonText }}</a>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>

        <p style="margin:0 0 6px; font-size:13px; font-weight:bold; color:#111111;">What happens after</p>
        <table role="presentation" cellpadding="0" cellspacing="0" style="font-size:13px; line-height:20px; color:#555555;">
            @foreach (['Consultation with our team', 'Reservation fee, then our team visits the venue', 'Proposal and quotation for your approval'] as $step)
                <tr>
                    <td valign="top" style="padding:2px 10px 2px 0; color:#C9A013; font-weight:bold;">{{ $loop->iteration }}</td>
                    <td valign="top" style="padding:2px 0;">{{ $step }}</td>
                </tr>
            @endforeach
        </table>
    @else
        <table role="presentation" cellpadding="0" cellspacing="0">
            <tr>
                <td style="border-radius:8px; border:1px solid #C9A013;">
                    <a href="{{ $buttonUrl }}" style="display:inline-block; padding:10px 18px; font-size:14px; font-weight:bold; color:#8B6914; text-decoration:none; border-radius:8px;">{{ $buttonText }}</a>
                </td>
            </tr>
        </table>
    @endif

    <p style="margin:18px 0 0; font-size:12px; line-height:18px; color:#666666;">Button not working? Open: <a href="{{ $buttonUrl }}" style="color:#8B6914; word-break:break-all;">{{ $buttonUrl }}</a></p>
@endsection

@section('footer')
    <p style="margin:0;">You got this because you sent a service request.</p>
@endsection
