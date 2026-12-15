<!DOCTYPE html>
<html lang="ar" dir="rtl">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csp-nonce" content="{{ Vite::cspNonce() }}">
        <meta name="business-timezone" content="{{ config('app.business_timezone') }}">
        <meta name="robots" content="noindex, nofollow">
        <meta name="referrer" content="no-referrer">

        {{-- No manifest, no icons, no application name: the public pages say nothing about the internal system. --}}
        <style nonce="{{ Vite::cspNonce() }}">
            html {
                background-color: oklch(1 0 0);
            }
        </style>

        <title data-inertia>طلب مساعدة</title>

        @viteReactRefresh
        @vite(['resources/js/intake.tsx', "resources/js/pages/{$page['component']}.tsx"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
