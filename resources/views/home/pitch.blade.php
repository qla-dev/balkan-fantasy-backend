@php
    $index = 0;
@endphp
<div class="board">
    <svg viewBox="0 0 540 398" class="pitch" aria-hidden="true">
        <defs>
            <linearGradient id="grass" x2="0" y2="1">
                <stop stop-color="#087c5e"/><stop offset="1" stop-color="#17ba7b"/>
            </linearGradient>
            <linearGradient id="fabric" x2="1" y2=".5">
                <stop stop-color="#fff" stop-opacity=".27"/><stop offset=".4" stop-color="#fff" stop-opacity="0"/>
                <stop offset=".8" stop-color="#000" stop-opacity=".07"/><stop offset="1" stop-color="#000" stop-opacity=".24"/>
            </linearGradient>
            <path id="kit" d="M-9-24 Q0-20 9-24 L21-20 31-5 21 1 17-5 18 25 Q0 28-18 25 L-17-5-21 1-31-5-21-20Z"/>
        </defs>
        <path fill="#044537" d="M72 25H468L535 371Q538 392 515 392H25Q2 392 5 371Z"/>
        <path fill="url(#grass)" d="M88 16H452Q468 16 470 29L535 362Q539 382 515 382H25Q1 382 5 362L70 29Q72 16 88 16Z"/>
        <path fill="#003b34" opacity=".15" d="M70 33H470L478 74H62ZM54 115H486L494 156H46ZM38 197H502L510 238H30ZM22 279H518L526 320H14Z"/>
        <g stroke="#daffec" stroke-width="2" stroke-linejoin="round" fill="none" opacity=".66">
            <path d="M85 32H455L518 365H22ZM54 197H486M184 32L180 91H360L356 32M232 32L231 52H309L308 32M157 365L165 295H375L383 365M222 365L224 340H316L318 365"/>
            <path d="M240 91Q270 120 300 91M234 295Q270 256 306 295M84 46Q98 46 98 32M442 32Q442 46 457 46M25 348Q40 348 40 365M500 365Q500 348 515 348"/>
            <ellipse cx="270" cy="197" rx="54" ry="42"/>
            <circle cx="270" cy="197" r="3" fill="white"/>
        </g>
        <g fill="none" stroke="white" stroke-width="3" opacity=".85">
            <path d="M225 30V4H315V30M225 4L216 31M315 4L324 31"/>
        </g>
        @foreach ([1, 4, 4, 2] as $row => $count)
            @for ($col = 0; $col < $count; ++$col)
                @php
                    $player = $squad[$index++];
                    $base = $row ? $player['kit'][0] : $player['kit'][3];
                    $trim = $row ? $player['kit'][1] : '#ffffff';
                    $x = 270 + ($col - ($count - 1) / 2) * [0, 108, 112, 144][$row];
                    $y = [54, 139, 224, 311][$row];
                @endphp
                <g data-shirt transform="translate({{ $x }} {{ $y }})" style="--shirt:{{ $base }};--trim:{{ $trim }}">
                    <use href="#kit" fill="var(--shirt)" stroke="#111829" stroke-opacity=".3"/>
                    <path class="pattern" fill="var(--trim)"/>
                    <use href="#kit" fill="url(#fabric)"/>
                    <path d="M-9-24Q0-9 9-24Q0-20-9-24Z" fill="#171623"/>
                    <path d="M-9-24Q0-9 9-24M-30-7L-20-1M20-1L30-7" stroke="var(--trim)" stroke-width="2.5" fill="none"/>
                    <text class="number" y="15" font-size="24" font-weight="900" fill="var(--trim)" text-anchor="middle" stroke="var(--shirt)" stroke-width="3" paint-order="stroke">{{ $player['number'] }}</text>
                    <g class="armband" visibility="hidden">
                        <circle cx="25" cy="10" r="12" fill="#ffd250" stroke="white" stroke-width="1.6"/>
                        <text x="25" y="15" text-anchor="middle" font-size="15" font-weight="900" fill="#191723">C</text>
                    </g>
                    <rect class="tag" x="-50" y="23" width="100" height="24" rx="6" fill="#101622" fill-opacity=".96"/>
                    <text class="name" y="41" font-size="17" font-weight="700" fill="#fff" text-anchor="middle">{{ $player['short'] }}</text>
                </g>
            @endfor
        @endforeach
    </svg>
    <div class="shape-picker">
        <button type="button" data-step="-1" aria-label="{{ $copy['previous'] }}"><svg><use href="#arrow"/></svg></button>
        <span>{{ $copy['formation'] }}<strong id="shape" aria-live="polite">4-4-2</strong></span>
        <button type="button" data-step="1" aria-label="{{ $copy['next'] }}"><svg><use href="#arrow"/></svg></button>
    </div>
    <details class="bench-list">
        <summary>{{ $copy['market']['bench'] }}</summary>
        <ul id="bench-list">
            @foreach (array_slice($squad, 11) as $player)
                <li>{{ $player['short'] }}</li>
            @endforeach
        </ul>
    </details>
</div>
