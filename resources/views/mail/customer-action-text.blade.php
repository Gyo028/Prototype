{!! $kicker !!}

{!! $heading !!}

Hi {!! $recipientName !!}, {!! $intro !!}

@foreach ($rows as [$label, $value])
{!! $label !!}: {!! $value !!}
@endforeach
@if ($quote)

{!! $quoteLabel ?? 'In their words' !!}:
{!! $quote !!}
@endif

{!! $button !!}: {!! $url !!}

--
{!! $why !!}
