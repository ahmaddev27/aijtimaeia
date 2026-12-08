<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="rtl">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>@yield('title')</title>
        <style nonce="{{ Vite::cspNonce() }}">
            body {
                margin: 0;
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                font-family: system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif;
                background: #f8fafc;
                color: #334155;
            }

            .error-box {
                text-align: center;
                padding: 1rem;
            }

            .error-code {
                font-size: 3rem;
                font-weight: 700;
                letter-spacing: 0.05em;
                direction: ltr;
                unicode-bidi: isolate;
            }

            .error-message {
                margin-top: 0.5rem;
                font-size: 1.25rem;
            }

            .error-back {
                display: inline-block;
                margin-top: 1.5rem;
                padding: 0.75rem 1.5rem;
                min-height: 44px;
                box-sizing: border-box;
                border-radius: 0.5rem;
                background: #334155;
                color: #fff;
                text-decoration: none;
            }
        </style>
    </head>
    <body>
        <div class="error-box">
            <div class="error-code">@yield('code')</div>
            <div class="error-message">@yield('message')</div>
            {{-- hasUser() never queries: a 500 from a database outage must not break this page --}}
            {{-- The host of the public request link has no sign-in and no internal page to link to. --}}
            @if (strcasecmp(request()->getHost(), (string) config('intake.domain')) === 0)
            @elseif (auth()->hasUser())
                <a class="error-back" href="{{ route('dashboard') }}">العودة إلى الرئيسية</a>
            @else
                <a class="error-back" href="{{ route('login') }}">العودة إلى تسجيل الدخول</a>
            @endif
        </div>
    </body>
</html>
