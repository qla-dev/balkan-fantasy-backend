@php
    $lang = app()->getLocale();
    $query = $lang === 'bs' ? '' : '?lang='.$lang;
    $leagues = [
        ['BiH', 'ba', 'WWIN Liga BiH'], ['Croatia', 'hr', 'HNL'], ['Serbia', 'rs', 'Mozzart Bet Superliga'],
        ['Slovenia', 'si', 'PrvaLiga'], ['Montenegro', 'me', 'Montenegrin First League'],
    ];
    $scores = [[1,1,1,1],[2,2,2,2],[6,6,5,4],[3,3,3,3],[4,4,1,0],[1,0,0,0],[-1,-1,0,0]];
@endphp
<!doctype html>
<html lang="{{ $lang }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#16101f">
    <meta name="google-adsense-account" content="ca-pub-2999890187609831">
    <meta name="description" content="{{ $copy['intro'] }}">
    <title>Balkan Fantasy · {{ implode(' ', $copy['title']) }}</title>
    <link rel="icon" href="/favicon.ico">
    <link rel="stylesheet" href="/home/home.css?v={{ filemtime(public_path('home/home.css')) }}">
    <script src="/home/home.js?v={{ filemtime(public_path('home/home.js')) }}" defer></script>
</head>
<body>
<svg width="0" height="0" aria-hidden="true" style="position:absolute">
    <defs>
        <symbol id="brand" viewBox="0 0 100 100" fill="currentColor">
            <path d="M34 7l9 4a3.4 3.4 0 1 0 3-2L50 1l4 8a3.4 3.4 0 1 0 3 2l9-4-5 14H39z"/>
            <path fill-rule="evenodd" d="M13 24h33v24l-7 6 7 6v39L13 72z M25 35v12h4l5-5v-7z M25 57v10l9 7V62l-5-5z"/>
            <path fill="#fa163d" d="M51 24h37L79 35H63v12h17L71 58h-8v31l-12 10z"/>
        </symbol>
        <symbol id="arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round">
            <path d="M4 12H20M13 5L20 12L13 19"/>
        </symbol>
    </defs>
</svg>
<div class="cover">
    <header class="wrap">
        <a class="brand" href="/{{ $query }}"><svg aria-hidden="true"><use href="#brand"/></svg>Balkan Fantasy</a>
        <nav>
            @foreach (['rules','transfers','scoring','competitions','leagues'] as $section)
                <a href="#{{ $section }}">{{ $copy[$section] }}</a>
            @endforeach
        </nav>
        <details class="languages">
            <summary aria-label="{{ $copy['language'] }}">{{ strtoupper($lang) }}</summary>
            <div>
                @foreach (['bs' => 'Bosanski','en' => 'English','de' => 'Deutsch'] as $code => $name)
                    <a lang="{{ $code }}" href="{{ $code === 'bs' ? '/' : '/?lang='.$code }}" @if($lang === $code) aria-current="page" @endif>{{ $name }}</a>
                @endforeach
            </div>
        </details>
        <a class="login" href="/login{{ $query }}">{{ $copy['login'] }}</a>
    </header>
    <div class="hero wrap" id="formation">
        <div class="lead">
            <div class="flags">
                @foreach ($leagues as $i => [$country, $flag, $name])
                    <img src="/home/flags/{{ $flag }}.png" width="32" height="16" alt="{{ $copy['countries'][$i] }}">
                @endforeach
            </div>
            <h1>{{ $copy['title'][0] }} <em>{{ $copy['title'][1] }}</em></h1>
            <p>{{ $copy['intro'] }}</p>
            <a class="primary" href="/login{{ $query }}">{{ $copy['start'] }}<svg aria-hidden="true"><use href="#arrow"/></svg></a>
        </div>
        @include('home.pitch')
    </div>
</div>
<main>
    @include('home.transfers')
    <section class="wrap" id="rules">
        <div class="kicker">{{ $copy['rules'] }}</div>
        <h2>{{ $copy['how'] }}</h2>
        <div class="cards">
            @foreach ($copy['steps'] as $kind => [$title, $text])
                <article>
                    @include('home.drawing', ['kind' => $kind])
                    <h3>{{ $title }}</h3>
                    <p>{{ $text }}</p>
                </article>
            @endforeach
        </div>
    </section>
    <div class="tint">
        <section class="wrap" id="scoring">
            <div class="kicker">{{ $copy['scoring'] }}</div>
            <h2>{{ $copy['scoringTitle'] }}</h2>
            <div class="columns scoring">
                <div>
                    <div class="positions" role="group" aria-label="{{ $copy['scoring'] }}">
                        @foreach ($copy['positions'] as $i => $position)
                            <button type="button" data-position="{{ $i }}" aria-pressed="{{ $i === 3 ? 'true' : 'false' }}">{{ $position }}</button>
                        @endforeach
                    </div>
                    <table aria-label="{{ $copy['scoring'] }}">
                        <tbody>
                        @foreach ($copy['metrics'] as $i => $label)
                            <tr><th scope="row">{{ $label }}</th><td data-points="{{ implode(',', $scores[$i]) }}">{{ $scores[$i][3] > 0 ? '+'.$scores[$i][3] : '–' }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <article class="example">
                    <div class="kicker">{{ $copy['example'] }}</div>
                    <p>{{ $copy['scenario'] }}</p>
                    <div class="sum" aria-live="polite">
                        <span id="equation">2 + 4 + 3</span> = <strong id="total">9</strong>
                    </div>
                    <div class="point-row"><b>C</b>{{ $copy['captain'] }} <strong id="captain">18</strong></div>
                    <div class="point-row"><b>3×</b>{{ $copy['triple'] }} <strong id="triple">27</strong></div>
                </article>
            </div>
        </section>
    </div>
    <section class="wrap" id="competitions">
        <div class="kicker">{{ $copy['competitions'] }}</div>
        <h2>{{ $copy['modes'] }}</h2>
        <div class="modes">
            @foreach (['classic','duels'] as $kind)
                <article>
                    @include('home.drawing', ['kind' => $kind])
                    <h3>{{ $copy[$kind] }}</h3>
                    <p>{{ $copy[$kind.'Text'] }}</p>
                </article>
            @endforeach
        </div>
        <p class="invite">{{ $copy['invite'] }}</p>
    </section>
    <section class="wrap" id="leagues">
        <h2>{{ $copy['leagues'] }}</h2>
        <div class="columns">
            <div class="league-list">
                <a href="/standings/world{{ $query }}">
                    <svg class="cup" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true">
                        <path d="M6 3h12v6a6 6 0 0 1-12 0zM6 5H2v2c0 3 2 5 5 5m11-7h4v2c0 3-2 5-5 5M12 15v4m-5 2h10m-8 0 3-3 3 3"/>
                    </svg>
                    <span>{{ $copy['world'] }}<small>Balkan Fantasy</small></span>
                    <svg aria-hidden="true"><use href="#arrow"/></svg>
                </a>
                @foreach ($leagues as $i => [$country, $flag, $name])
                    <a href="/standings/{{ $country }}{{ $query }}">
                        <img src="/home/flags/{{ $flag }}.png" width="32" height="16" alt="">
                        <span>{{ $name }}<small>{{ $copy['countries'][$i] }}</small></span>
                        <svg aria-hidden="true"><use href="#arrow"/></svg>
                    </a>
                @endforeach
            </div>
            <a class="match" href="/match/sp-17377961{{ $query }}">
                <strong>WWIN Liga BiH · 24. 10. 2026.</strong>
                <div class="result">
                    <span><svg aria-hidden="true"><use href="#kit" x="36" y="31" fill="#951937" stroke="#eeddea" stroke-width="1.5"/><path d="M28 7Q36 21 44 7M6 24L15 30M57 30L66 24" fill="none" stroke="white" stroke-width="3"/></svg>Sarajevo</span>
                    <b>2 – 0</b>
                    <span><svg aria-hidden="true"><use href="#kit" x="36" y="31" fill="#1e55a0" stroke="#b1c6e4" stroke-width="1.5"/><path d="M24 10V56M32 11V57M40 11V57M48 10V56" stroke="white" stroke-width="4"/><path d="M28 7Q36 21 44 7" stroke="#1a2958" stroke-width="4" fill="none"/></svg>Željezničar</span>
                </div>
                <span class="details">{{ $copy['details'] }} <svg aria-hidden="true"><use href="#arrow"/></svg></span>
            </a>
        </div>
    </section>
</main>
<footer>
    <div class="wrap">
        <h2>{{ $copy['ready'] }}</h2>
        <p>{{ $copy['social'] }}</p>
        <a class="primary" href="/login{{ $query }}">{{ $copy['start'] }}<svg aria-hidden="true"><use href="#arrow"/></svg></a>
        <div class="legal">
            <span class="brand"><svg aria-hidden="true"><use href="#brand"/></svg>Balkan Fantasy</span>
            @foreach (__('legal.links') as $path => $label)
                <a href="/{{ $path }}{{ $query }}">{{ $label }}</a>
            @endforeach
        </div>
    </div>
</footer>
</body>
</html>
