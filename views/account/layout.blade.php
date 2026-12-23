@php($name = \Creopse\Creopse\Models\AppInformation::where('key', 'name')->value('value') ?: config('app.name'))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="referrer" content="no-referrer">
    <title>@yield('title') - {{ $name }}</title>
    <style>
        :root { color-scheme: light dark; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; font: 16px/1.5 system-ui, sans-serif; }
        main { box-sizing: border-box; width: 100%; max-width: 26rem; padding: 1.5rem; }
        h1 { font-size: 1.35rem; margin: 0 0 .25rem; }
        p { margin: 0 0 1.5rem; }
        label { display: block; margin: 0 0 1rem; font-size: .9rem; }
        input { box-sizing: border-box; display: block; width: 100%; margin-top: .25rem; padding: .6rem .75rem; font: inherit; border: 1px solid #8a8f98; border-radius: .4rem; }
        button { width: 100%; font: inherit; padding: .65rem 1.4rem; border: 1px solid; border-radius: .4rem; background: none; color: inherit; cursor: pointer; }
        a { color: inherit; }
        .site { opacity: .7; margin: 0 0 1.5rem; }
        .error { color: #c02636; margin: 0 0 1rem; }
        @media (prefers-color-scheme: dark) { .error { color: #ff8b95; } }
    </style>
</head>
<body>
    <main>
        <p class="site">{{ $name }}</p>
        <h1>@yield('title')</h1>
        @yield('content')
    </main>
</body>
</html>
