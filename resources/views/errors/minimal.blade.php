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
        </style>
    </head>
    <body>
        <div class="error-box">
            <div class="error-code">@yield('code')</div>
            <div class="error-message">@yield('message')</div>
        </div>
    </body>
</html>
