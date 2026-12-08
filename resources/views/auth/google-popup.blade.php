{{--
    The last page of "Continue with Google" in the small window (GoogleController::finish).
    It hands the next address (the dashboard, or the login page with the message) to the
    page that opened the window, shows the result for a moment, then closes. Opened as a
    tab (phones) or with the opener gone, it goes to that address itself.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $error ? 'Couldn\'t sign in' : 'Signed in' }} - {{ config('app.name') }}</title>
    <link rel="icon" href="/favicon.ico" sizes="any">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px; font-family: 'Instrument Sans', system-ui, -apple-system, 'Segoe UI', sans-serif; background: #FBF7EE; color: #1F2023; }
        main { width: 100%; max-width: 340px; text-align: center; }
        .brand { display: flex; align-items: center; justify-content: center; gap: 10px; margin-bottom: 28px; }
        .brand img { width: 40px; height: 40px; border-radius: 50%; object-fit: cover; }
        .brand span { font-weight: 800; letter-spacing: .02em; }
        .mark { width: 56px; height: 56px; border-radius: 50%; display: grid; place-items: center; margin: 0 auto 14px; }
        .ok { background: #E6F2DD; color: #2F6B12; }
        .fail { background: #FCE7E7; color: #A32D2D; }
        h1 { margin: 0 0 6px; font-size: 19px; }
        p { margin: 0; font-size: 14px; line-height: 1.5; color: #5C5A55; }
        .bar { height: 4px; border-radius: 4px; background: rgba(0,0,0,.08); overflow: hidden; margin: 18px auto 0; width: 70%; }
        .bar i { display: block; height: 100%; width: 0; background: #C99A2E; animation: fill 1.2s ease-out forwards; }
        @keyframes fill { to { width: 100%; } }
        button, a.btn { margin-top: 18px; display: inline-block; border: 0; border-radius: 8px; padding: 10px 18px; font: inherit; font-size: 14px; font-weight: 700; cursor: pointer; background: #C99A2E; color: #fff; text-decoration: none; }
        .small { margin-top: 14px; font-size: 12px; }
        .small a { color: #A67C1F; font-weight: 700; }
    </style>
</head>
<body>
    <main>
        <div class="brand">
            <img src="/images/Logo.png" alt="">
            <span>GR3AT A's</span>
        </div>

        @if ($error)
            <div class="mark fail" aria-hidden="true">
                <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M18 6 6 18M6 6l12 12"/></svg>
            </div>
            <h1>Couldn't sign you in</h1>
            <p>{{ $error }}</p>
            <button type="button" onclick="window.close()">Close this window</button>
        @else
            <div class="mark ok" aria-hidden="true">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
            </div>
            <h1>{{ $welcome ? 'Your account is ready' : "You're signed in" }}</h1>
            <p>Taking you to your dashboard. This window closes by itself.</p>
            <div class="bar" aria-hidden="true"><i></i></div>
        @endif

        <p class="small">Still open? <a href="{{ $target }}" target="_top">Continue here</a></p>
    </main>

    <script>
        (function () {
            var target = @json($target);
            var failed = @json((bool) $error);
            var opener = null;
            try { opener = window.opener && !window.opener.closed ? window.opener : null; } catch (e) {}

            if (!opener) {
                // Opened as a tab, or the page that opened it is gone: continue here.
                setTimeout(function () { window.location.replace(target); }, failed ? 2500 : 1200);
                return;
            }

            // The page behind moves on right away; this window shows the result, then closes.
            opener.postMessage({ type: 'google-signin', target: target }, window.location.origin);
            setTimeout(function () { window.close(); }, failed ? 4000 : 1200);
        })();
    </script>
</body>
</html>
