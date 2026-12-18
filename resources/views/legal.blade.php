<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ __('legal.'.$document.'.title') }} · Balkan Fantasy</title>
    <style>
        :root { color-scheme: light dark; --ink: #191722; --copy: #474452; --accent: #bd0d30; --line: #e6e3ea; }
        * { box-sizing: border-box; }
        body { margin: 0; font: 1rem/1.6 system-ui, sans-serif; color: var(--ink); background-color: #fff; }
        @media (max-width: 1024px) {
            #toolbar-background { position: fixed; inset: auto 0 0; height: max(8px, env(safe-area-inset-bottom, 0px)); background-color: inherit; pointer-events: none; }
        }
        header { background: linear-gradient(145deg,#311322,#14121f 78%); color: white; padding-top: env(safe-area-inset-top); }
        header > div, main, footer { margin: auto; padding-inline: max(1.25rem, env(safe-area-inset-left)) max(1.25rem, env(safe-area-inset-right)); max-width: 43rem; }
        header > div { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding-block: .875rem; }
        header a { display: inline-flex; align-items: center; min-height: 44px; color: inherit; text-decoration: none; }
        .back { flex: 0 0 44px; justify-content: center; border-radius: 50%; background: #ffffff1a; }
        .back:is(:hover, :focus-visible) { background: #ffffff30; }
        .brand { gap: .45rem; font-size: 1.15rem; font-weight: 800; letter-spacing: -.035em; }
        .brand svg { flex-shrink: 0; }
        h1 { font-size: clamp(1.45rem, 6vw, 2.25rem); line-height: 1.15; margin: 1.8rem 0 0; letter-spacing: -.035em; overflow-wrap: anywhere; }
        h2 { font-size: 1.1rem; margin: 1.7rem 0 .35rem; }
        p { margin: 0; color: var(--copy); overflow-wrap: anywhere; }
        a { color: var(--accent); text-underline-offset: .22em; }
        footer { margin-block: 2rem; padding-bottom: env(safe-area-inset-bottom); }
        nav { display: flex; align-items: center; justify-content: center; gap: .55rem; padding-top: .75rem; border-top: 1px solid var(--line); color: var(--copy); font-size: .8rem; font-weight: 600; text-align: center; overflow-wrap: anywhere; }
        nav a { display: flex; align-items: center; min-height: 44px; }
        @media (prefers-color-scheme: dark) {
            :root { --ink: #faf9fc; --copy: #ccc8d6; --accent: #ff7790; --line: #383440; }
            body { background: #111018; }
        }
    </style>
</head>
<body>
<div id="toolbar-background" aria-hidden="true"></div>
<header>
    <div>
        <a class="back" href="/login" aria-label="{{ __('legal.back') }}">
            <svg aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.35" stroke-linecap="round" stroke-linejoin="round">
                <path d="m15 18-6-6 6-6" />
            </svg>
        </a>
        <a class="brand" href="/login">
            <svg aria-hidden="true" width="36" height="36" viewBox="0 0 100 100" fill="currentColor">
                <path d="M34 7l9 4a3.4 3.4 0 1 0 3-2L50 1l4 8a3.4 3.4 0 1 0 3 2l9-4-5 14H39z" />
                <path fill-rule="evenodd" d="M13 24h33v24l-7 6 7 6v39L13 72z M25 35v12h4l5-5v-7z M25 57v10l9 7V62l-5-5z" />
                <path fill="#F20A21" d="M51 24h37L79 35H63v12h17L71 58h-8v31l-12 10z" />
            </svg>
            Balkan Fantasy
        </a>
    </div>
</header>
<main>
    <h1>{{ __('legal.'.$document.'.title') }}</h1>
    @foreach (__('legal.'.$document.'.sections', ['session' => config('session.cookie'), 'minutes' => config('session.lifetime')]) as $heading => $text)
        <section>
            <h2>{{ $heading }}</h2>
            <p>{{ $text }}</p>
        </section>
    @endforeach
</main>
<footer>
    <nav>
        @foreach (['privacy', 'terms', 'cookies'] as $page)
            @unless ($loop->first)<span aria-hidden="true">·</span>@endunless
            @if ($page === $document)
                <span aria-current="page">{{ __('legal.links.'.$page) }}</span>
            @else
                <a href="/{{ $page }}?lang={{ app()->getLocale() }}">{{ __('legal.links.'.$page) }}</a>
            @endif
        @endforeach
    </nav>
</footer>
</body>
</html>
