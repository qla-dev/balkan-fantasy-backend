@php
    $market = $copy['market'];
    $asOf = new DateTimeImmutable($directory['asOf']);
@endphp
<section class="wrap" id="transfers">
    <div class="kicker">{{ $copy['guide'] }}</div>
    <div class="workshop">
        <div class="tutorial">
            @foreach ($copy['tutorial'] as $question => $instructions)
                <h2>{{ $question }}</h2>
                <ol>
                    @foreach ($instructions as $step)
                        <li>{{ $step }}</li>
                    @endforeach
                </ol>
            @endforeach
        </div>
        <div class="market">
            <div class="market-top">
                <h2>{{ $copy['trial'] }}</h2>
                <span>{{ $market['bank'] }} <b id="bank">{{ number_format((1000 - array_sum(array_column($squad, 'cost'))) / 10, 1, $lang === 'en' ? '.' : ',') }}m</b></span>
            </div>
            <p>{{ $copy['trialIntro'] }}</p>
            <div id="last-swap" role="status"></div>
            <div class="market-info">{{ $copy['players'] }} · {{ $playerCount }} &nbsp; {{ $copy['clubs'] }} · {{ count($directory['clubs']) }}</div>
            <input type="search" id="search" aria-label="{{ $market['search'] }}" placeholder="{{ $market['search'] }}" autocomplete="off">
            <div class="filters">
                <select id="club" aria-label="{{ $market['allClubs'] }}">
                    <option value="">{{ $market['allClubs'] }}</option>
                    @foreach ($leagues as $i => [$country, $flag, $name])
                        <optgroup label="{{ $name }}">
                            @foreach ($directory['clubs'] as $club)
                                @if ($club['country'] === $country)
                                    <option>{{ $club['name'] }}</option>
                                @endif
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
                <select id="role" aria-label="{{ $market['allPositions'] }}">
                    <option value="">{{ $market['allPositions'] }}</option>
                    @foreach (array_combine(['GKP','DEF','MID','FWD'], $copy['positions']) as $code => $title)
                        <option value="{{ $code }}">{{ $title }}</option>
                    @endforeach
                </select>
            </div>
            <div id="players"></div>
            <div class="pages">
                <button type="button" id="previous" aria-label="{{ $market['prev'] }}"><svg aria-hidden="true"><use href="#arrow"/></svg></button>
                <span id="range" aria-live="polite"></span>
                <button type="button" id="next" aria-label="{{ $market['next'] }}"><svg aria-hidden="true"><use href="#arrow"/></svg></button>
            </div>
            <div class="market-foot">
                <a href="#formation">{{ $market['view'] }} ↑</a>
                <button id="reset" type="button" hidden>{{ $market['reset'] }}</button>
            </div>
            <small>{{ $market['asOf'] }} <time datetime="{{ $directory['asOf'] }}">{{ $asOf->format($lang === 'en' ? 'j M Y' : 'd.m.Y.') }}</time></small>
        </div>
    </div>
    <dialog id="swap" aria-labelledby="swap-title">
        <h2 id="swap-title">{{ $copy['trial'] }}</h2>
        <div class="market-info">{{ $market['incoming'] }}</div>
        <strong id="incoming"></strong>
        <label class="market-info" for="outgoing">{{ $market['outgoing'] }}</label>
        <select id="outgoing"></select>
        <p aria-live="polite" id="balance"></p>
        <div class="market-actions">
            <button id="cancel" type="button">{{ $market['cancel'] }}</button>
            <button id="confirm" type="button">{{ $market['confirm'] }}</button>
        </div>
    </dialog>
    <script type="application/json" id="directory">@json($directory, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE)</script>
    <script type="application/json" id="terms">@json($market)</script>
</section>
