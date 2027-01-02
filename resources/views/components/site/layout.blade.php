@use('Illuminate\Support\Facades\Vite')

@props(['title', 'description', 'url'])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="motion-safe:scroll-smooth">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ $title }}</title>

        {{-- Every installation serves this same page, so search engines are pointed to a single address. --}}
        <link rel="canonical" href="{{ $url }}">

        @include('partials.link-preview', ['title' => $title, 'description' => $description, 'url' => $url])

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        @fonts

        {{ $head ?? '' }}

        {{-- The styles travel inside the page: a copy cached before a deploy keeps working after the hashed CSS file is gone. --}}
        @if (Vite::isRunningHot())
            @vite('resources/css/app.css')
        @else
            <style>{!! Vite::content('resources/css/app.css') !!}</style>
        @endif

        @fluxAppearance
    </head>
    {{-- The body shares the sky's blue, so overscrolling past either end of the page stays in the same color. --}}
    <body class="min-h-screen bg-blue-700 antialiased">
        {{-- The sky, the night and the footer are always dark: only the lit house follows the appearance setting. --}}
        <div class="overflow-x-clip bg-white text-zinc-800 [--site-surface:var(--color-white)] dark:bg-zinc-800 dark:text-white dark:[--site-surface:var(--color-zinc-800)]">
            <main>
                {{ $slot }}
            </main>

            <x-site.footer />
        </div>

        {{ $scripts ?? '' }}
    </body>
</html>
