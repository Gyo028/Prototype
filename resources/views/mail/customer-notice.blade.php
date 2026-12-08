{{-- A short customer email (App\Mail\CustomerNoticeMail): badge, heading, one paragraph, details, one button. --}}
@extends('mail.layout')

@php
    [$badgeBg, $badgeText] = match ($tone) {
        'success' => ['#E6F2DD', '#2F6B12'],
        'danger' => ['#FCE7E7', '#A32D2D'],
        default => ['#FDF0D5', '#8B5A00'],
    };
@endphp

@section('title', $heading)
@section('preview', $heading)

@section('content')
    <span style="display:inline-block; padding:4px 12px; border-radius:999px; background-color:{{ $badgeBg }}; color:{{ $badgeText }}; font-size:12px; font-weight:bold;">{{ $badge }}</span>

    <h1 style="margin:14px 0 8px; font-size:22px; line-height:28px; color:#111111;">{{ $heading }}</h1>
    <p style="margin:0 0 18px; font-size:15px; line-height:22px; color:#333333;">Hi {{ $firstName }}, {{ $intro }}</p>

    @if (count($rows))
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 20px; background-color:#FBF7EE; border:1px solid #EADFC2; border-radius:12px;">
            <tr>
                <td style="padding:12px 16px;">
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
    @endif

    <table role="presentation" cellpadding="0" cellspacing="0">
        <tr>
            <td style="border-radius:8px; background-color:#C9A013;">
                <a href="{{ $buttonUrl }}" style="display:inline-block; padding:11px 20px; font-size:14px; font-weight:bold; color:#FFFFFF; text-decoration:none; border-radius:8px;">{{ $buttonText }}</a>
            </td>
        </tr>
    </table>
    <p style="margin:18px 0 0; font-size:12px; line-height:18px; color:#666666;">Button not working? Open: <a href="{{ $buttonUrl }}" style="color:#8B6914; word-break:break-all;">{{ $buttonUrl }}</a></p>
@endsection

@section('footer')
    <p style="margin:0;">{{ $why }}</p>
@endsection
