{{-- A staff email about a customer's action (App\Mail\CustomerActionMail). --}}
@extends('mail.layout')

@section('title', $subjectLine)
@section('preview', $heading)

@section('content')
    <p style="margin:0 0 6px; font-size:11px; letter-spacing:1.5px; text-transform:uppercase; font-weight:bold; color:#8B6914;">{{ $kicker }}</p>
    <h1 style="margin:0 0 12px; font-size:22px; line-height:28px; color:#111111;">{{ $heading }}</h1>
    <p style="margin:0 0 16px; font-size:15px; line-height:22px; color:#333333;">Hi {{ $recipientName }}, {{ $intro }}</p>

    @if (count($rows) > 0)
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 16px; font-size:14px; line-height:20px;">
            @foreach ($rows as [$label, $value])
                <tr>
                    <td valign="top" style="padding:7px 12px 7px 0; color:#666666; white-space:nowrap; {{ $loop->first ? '' : 'border-top:1px solid #EEEEEE;' }}">{{ $label }}</td>
                    <td valign="top" align="right" style="padding:7px 0; color:#111111; font-weight:bold; {{ $loop->first ? '' : 'border-top:1px solid #EEEEEE;' }}">{{ $value }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    @if ($quote)
        <p style="margin:0 0 4px; font-size:12px; color:#666666;">{{ $quoteLabel ?? 'In their words' }}</p>
        <p style="margin:0 0 16px; padding:10px 14px; background-color:#FAF7EE; border-left:3px solid #C9A013; font-size:14px; line-height:21px; color:#333333; white-space:pre-line;">{{ $quote }}</p>
    @endif

    <table role="presentation" cellpadding="0" cellspacing="0" align="center" style="margin:8px auto 0;">
        <tr>
            <td align="center" style="border-radius:8px; background-color:#C9A013;">
                <a href="{{ $url }}" style="display:inline-block; padding:12px 22px; font-size:15px; font-weight:bold; color:#FFFFFF; text-decoration:none; border-radius:8px;">{{ $button }}</a>
            </td>
        </tr>
    </table>
    <p style="margin:14px 0 0; font-size:12px; line-height:18px; color:#666666; text-align:center;">Or open: <a href="{{ $url }}" style="color:#8B6914; word-break:break-all;">{{ $url }}</a></p>
@endsection

@section('footer')
    <p style="margin:0;">{{ $why }}</p>
@endsection
