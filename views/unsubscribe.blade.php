<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('creopse::newsletter.unsubscribe') }} - {{ $name }}</title>
    <style>
        :root { color-scheme: light dark; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; font: 16px/1.5 system-ui, sans-serif; }
        main { max-width: 26rem; padding: 1.5rem; text-align: center; }
        h1 { font-size: 1.35rem; margin: 0 0 .75rem; }
        p { margin: 0 0 1.5rem; }
        button { font: inherit; padding: .6rem 1.4rem; border: 1px solid; border-radius: .4rem; background: none; color: inherit; cursor: pointer; }
        a { color: inherit; }
    </style>
</head>
<body>
    <main>
        <h1>{{ $name }}</h1>
        @if($done)
            <p>{{ __('creopse::newsletter.done') }}</p>
            <a href="{{ url('/') }}">{{ __('creopse::newsletter.back') }}</a>
        @else
            <p>{{ __('creopse::newsletter.confirm') }}</p>
            <form method="post" action="{{ $action }}">
                <button type="submit">{{ __('creopse::newsletter.unsubscribe') }}</button>
            </form>
        @endif
    </main>
</body>
</html>
