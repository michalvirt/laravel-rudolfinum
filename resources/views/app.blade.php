@php
    $colorScheme = $page['props']['active_color_scheme'] ?? 'light';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"@if ($colorScheme !== 'system') data-mui-color-scheme="{{ $colorScheme }}" style="color-scheme: {{ $colorScheme }}"@endif>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        @if ($colorScheme === 'system')
            <script>
                document.documentElement.setAttribute('data-mui-color-scheme', window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
            </script>
        @endif

        @if (filled(config('app.icon')))
            @php
                $iconVersion = md5((string) config('app.icon'));
            @endphp
            <link rel="icon" href="/app-icon/favicon.ico?v={{ $iconVersion }}" sizes="any">
            <link rel="icon" href="/app-icon/favicon.svg?v={{ $iconVersion }}" type="image/svg+xml">
            <link rel="apple-touch-icon" href="/app-icon/apple-touch-icon.png?v={{ $iconVersion }}">
        @else
            <link rel="icon" href="/favicon.ico" sizes="any">
            <link rel="icon" href="/favicon.svg" type="image/svg+xml">
            <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        @endif

        @fonts

        @viteReactRefresh
        @vite(['resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>{{ config('app.name', 'Laravel') }}</title>
        </x-inertia::head>
    </head>
    <body>
        <x-inertia::app />
    </body>
</html>
