<svg viewBox="0 0 88 76" aria-hidden="true" class="tactics {{ $kind }}" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
    <g opacity=".34" stroke-width="1.6">
        <rect x="4" y="5" width="80" height="66" rx="8"/>
        <path d="M4 38H84M26 5V17H62V5M26 71V59H62V71"/>
        <circle cx="44" cy="38" r="10"/>
    </g>
    <g stroke-width="3">
        @switch ($kind)
            @case ('budget')
                <g fill="var(--paper)">
                    <path d="M17 38V55a17 6 0 0 0 34 0V38Z"/>
                    <ellipse cx="34" cy="38" rx="17" ry="6"/>
                    <path d="M17 46a17 6 0 0 0 34 0"/>
                    <circle cx="55" cy="31" r="18"/>
                </g>
                <path d="M47 36V25L55 33L63 25V36"/>
                @break
            @case ('squad')
                @foreach ([[26,29],[62,29],[44,47]] as [$x,$y])
                    <g transform="translate({{ $x }} {{ $y }}) scale(.55)">
                        <use href="#kit" fill="{{ $x === 44 ? 'currentColor' : 'var(--paper)' }}" stroke-width="5"/>
                        <path d="M-9-24Q0-9 9-24" stroke="{{ $x === 44 ? 'white' : 'currentColor' }}" stroke-width="4"/>
                    </g>
                @endforeach
                @break
            @case ('shape')
                <path d="M20 50L32 31L55 26L68 14M59 14H68V23" stroke-dasharray="4 5"/>
                <g fill="currentColor" stroke="none">
                    @foreach ([[44,13],[20,27],[36,27],[52,27],[68,27],[25,44],[44,44],[63,44],[25,60],[44,60],[63,60]] as [$x,$y])
                        <circle cx="{{ $x }}" cy="{{ $y }}" r="4.1"/>
                    @endforeach
                </g>
                @break
            @case ('captain')
                <g transform="rotate(-14 44 40)">
                    <path d="M19 23Q42 14 69 23V56Q44 47 19 56Z" fill="var(--paper)"/>
                    <path d="M19 29Q42 20 69 29M19 49Q44 41 69 49" opacity=".65"/>
                    <circle cx="44" cy="35" r="15" fill="currentColor"/>
                    <path d="M49 30a7 7 0 1 0 0 10" stroke="white" stroke-width="4"/>
                </g>
                @break
            @case ('deadline')
                <path d="M39 12H49M44 13V20M60 25L65 20M62 17L68 23M12 34H22M9 44H18M15 54H24"/>
                <circle cx="44" cy="41" r="21" fill="var(--paper)"/>
                <path d="M44 28V41L55 46"/>
                <circle cx="44" cy="41" r="2" fill="currentColor"/>
                @break
            @case ('bench')
                <path d="M18 43V35Q18 31 22 31H66Q70 31 70 35V43M15 44H73V51H15ZM20 51V58M68 51V58M35 32V42M53 32V42" fill="var(--paper)"/>
                <path d="M25 24L33 16L41 24M33 16V28M47 16L55 24L63 16"/>
                @break
            @case ('classic')
                <path d="M18 54H70M24 45V38M40 45V31M56 45V20M18 28L37 18L45 20L65 9M56 8L65 9L62 17"/>
                @break
            @case ('duels')
                <circle cx="21" cy="52" r="5" fill="currentColor"/>
                <path d="M23 43L39 20M27 22L39 20L41 32M64 30L48 53M46 41L48 53L60 51M60 14L70 24M60 24L70 14"/>
                @break
        @endswitch
    </g>
</svg>
