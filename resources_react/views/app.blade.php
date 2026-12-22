<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta http-equiv="X-UA-Compatible" content="ie=edge">

        <!-- Meta: description, social networks, structured data -->
        @include('creopse::head')

        @if(class_exists(\Illuminate\Foundation\Vite\ViteFonts::class))
            @fonts
        @endif

        <meta name="inertia-progress-color" content="{{ data_get($page['props'], 'config.frontend.progressColor', '#29d') }}">

        <!-- Put your styles here -->
        <link rel="stylesheet" href="{{ asset('assets/css/main.css') }}" />

        <!-- Put your scripts here -->
        <script src="{{ asset('assets/js/main.js') }}"></script>

        <!-- RSS Feed -->
        @include('feed::links')

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx'])
        <x-inertia::head>
            @if(isset($page['props']['meta']) || isset($page['props']['defaultMeta']))
            <title>{{ data_get($page['props'], 'meta.title', data_get($page['props'], 'defaultMeta.title')) }}</title>
            @endif
        </x-inertia::head>
    </head>
    <body>
        <x-inertia::app />
    </body>
</html>
