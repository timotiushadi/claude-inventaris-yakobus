<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">
        <title>{{ __('portal.title') }}</title>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">

        @fonts

        @vite(['resources/css/portal.css', 'resources/js/portal/sign-in.ts'])
    </head>
    <body class="font-sans antialiased">
        <main class="mx-auto flex min-h-dvh max-w-md flex-col justify-center gap-4 p-6">
            <h1 class="text-h4 font-extrabold">{{ __('portal.title') }}</h1>
            <p id="portal-sign-in-status" class="text-body text-neutral-700">{{ __('portal.sign_in.checking') }}</p>
            <noscript>
                <p class="text-body">{{ __('portal.sign_in.noscript') }}</p>
            </noscript>

            {{-- Tanpa @csrf: halaman ini statis dan tidak membuat sesi. Token dari fragmen diisi skrip,
                 dikirim lewat POST, lalu input dikosongkan (ADR-0013 butir 8). --}}
            <form id="portal-sign-in-form" method="post" action="/portal/masuk" autocomplete="off" hidden>
                <input type="hidden" name="token" value="" autocomplete="off">
            </form>
        </main>
    </body>
</html>
