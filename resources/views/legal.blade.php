<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('legal.'.$document.'.title') }} · Balkan Fantasy</title>
    <style>
        :root { color-scheme: light dark; --ink: #191722; --copy: #474452; --accent: #bd0d30; --line: #e6e3ea; }
        * { box-sizing: border-box; }
        body { margin: 0; font: 1rem/1.6 system-ui, sans-serif; color: var(--ink); }
        header { background: linear-gradient(145deg,#311322,#14121f 78%); color: white; }
        header > div, main, footer { margin: auto; padding: 0 1.4rem; max-width: 43rem; }
        header > div { padding-block: 1.6rem 2.1rem; }
        header a { display: inline-flex; align-items: center; min-height: 44px; font-weight: 800; color: inherit; text-decoration: none; }
        header a::before { content: ""; width: .3rem; height: 1em; margin-right: .55rem; background: #ff3051; transform: skew(-12deg); }
        h1 { font-size: clamp(1.6rem, 6vw, 2.45rem); line-height: 1.15; margin: .8rem 0 0; letter-spacing: -.035em; overflow-wrap: anywhere; }
        h2 { font-size: 1.1rem; margin: 1.7rem 0 .35rem; }
        p { margin: 0; color: var(--copy); overflow-wrap: anywhere; }
        a { color: var(--accent); text-underline-offset: .22em; }
        footer { margin-block: 2rem; }
        nav { display: flex; flex-wrap: wrap; gap: 0 1.2rem; padding-top: .75rem; border-top: 1px solid var(--line); }
        nav a { display: flex; align-items: center; min-height: 44px; font-size: .92rem; font-weight: 600; }
        @media (prefers-color-scheme: dark) {
            :root { --ink: #faf9fc; --copy: #ccc8d6; --accent: #ff7790; --line: #383440; }
            body { background: #111018; }
        }
    </style>
</head>
<body>
<header>
    <div>
        <a href="/login">Balkan Fantasy</a>
        <h1>{{ __('legal.'.$document.'.title') }}</h1>
    </div>
</header>
<main>
    @foreach (__('legal.'.$document.'.sections', ['session' => config('session.cookie'), 'minutes' => config('session.lifetime')]) as $heading => $text)
        <section>
            <h2>{{ $heading }}</h2>
            <p>{{ $text }}</p>
        </section>
    @endforeach
</main>
<footer>
    <nav>
        <a href="/login">{{ __('legal.back') }}</a>
        @foreach (['privacy', 'terms', 'cookies'] as $page)
            @if ($page !== $document)
                <a href="/{{ $page }}?lang={{ app()->getLocale() }}">{{ __('legal.'.$page.'.title') }}</a>
            @endif
        @endforeach
    </nav>
</footer>
</body>
</html>
