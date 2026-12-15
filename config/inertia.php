<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Server Side Rendering
    |--------------------------------------------------------------------------
    |
    | These options configures if and how Inertia uses Server Side Rendering
    | to pre-render each initial request made to your application's pages
    | so that server rendered HTML is delivered for the user's browser.
    |
    | See: https://inertiajs.com/server-side-rendering
    |
    */

    'ssr' => [
        'enabled' => true,
        'url' => 'http://127.0.0.1:13714',
        // 'bundle' => base_path('bootstrap/ssr/ssr.mjs'),

    ],

    /*
    |--------------------------------------------------------------------------
    | Pages
    |--------------------------------------------------------------------------
    |
    | Where the page components live on the filesystem. Inertia v3 reads them
    | from here when it checks that a rendered component exists.
    |
    */

    'pages' => [

        'ensure_pages_exist' => false,

        'paths' => [
            resource_path('js/pages'),
        ],

        'extensions' => [
            'js',
            'jsx',
            'svelte',
            'ts',
            'tsx',
            'vue',
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Testing
    |--------------------------------------------------------------------------
    |
    | When true, `assertInertia` fails if the component it names has no file
    | under the page paths above.
    |
    */

    'testing' => [

        'ensure_pages_exist' => true,

    ],

    /*
    |--------------------------------------------------------------------------
    | Developer tools
    |--------------------------------------------------------------------------
    |
    | The tools record every request, props included, to storage for hours. Our
    | props hold personal data, so they stay off in every environment (the
    | package would turn them on in `local` when this is null) unless
    | INERTIA_DEVTOOLS_ENABLED is set on purpose.
    |
    */

    'devtools' => [

        'enabled' => (bool) env('INERTIA_DEVTOOLS_ENABLED', false),

    ],

];
