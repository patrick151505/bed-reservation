{{-- Soft bedroom scene. Replace with public/images/login-illustration.png to use your own artwork. --}}
<svg {{ $attributes }} viewBox="0 0 600 480" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
    <defs>
        <linearGradient id="sky" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stop-color="#bfe0f5"/><stop offset="1" stop-color="#e3f2fb"/>
        </linearGradient>
        <linearGradient id="blanket" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stop-color="#ec8c8f"/><stop offset="1" stop-color="#d9464b"/>
        </linearGradient>
        <linearGradient id="wood" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stop-color="#f1d6b0"/><stop offset="1" stop-color="#e4bf8f"/>
        </linearGradient>
    </defs>

    {{-- Arched window --}}
    <path d="M360 300V120a80 80 0 0 1 160 0v180z" fill="#ecd3ad"/>
    <path d="M374 290V122a66 66 0 0 1 132 0v168z" fill="url(#sky)"/>
    <ellipse cx="410" cy="120" rx="26" ry="12" fill="#fff" opacity=".9"/>
    <ellipse cx="430" cy="114" rx="18" ry="12" fill="#fff" opacity=".9"/>
    <ellipse cx="478" cy="170" rx="20" ry="9" fill="#fff" opacity=".85"/>
    <path d="M374 290v-36c18-22 40-22 56-6 16-20 44-22 76 0v42z" fill="#9fcf95"/>
    <path d="M374 290v-20c22-10 40-8 60 2 22-12 48-12 72 2v16z" fill="#86bd7c"/>
    <rect x="436" y="58" width="8" height="232" fill="#ecd3ad"/>
    <rect x="374" y="182" width="132" height="8" fill="#ecd3ad"/>
    <rect x="350" y="296" width="180" height="12" rx="6" fill="#e2c193"/>

    {{-- Wall shelf with books & hanging plant --}}
    <rect x="40" y="150" width="130" height="10" rx="5" fill="url(#wood)"/>
    <rect x="112" y="108" width="14" height="42" rx="3" fill="#f6b6bd"/>
    <rect x="128" y="114" width="12" height="36" rx="3" fill="#f3c9a8"/>
    <rect x="142" y="104" width="12" height="46" rx="3" fill="#f3b1b3"/>
    <path d="M60 150c-4-24 10-38 26-38s28 14 24 38z" fill="#fbe2e2"/>
    <g fill="#8cc47f">
        <circle cx="70" cy="114" r="10"/><circle cx="88" cy="104" r="11"/><circle cx="102" cy="118" r="9"/>
        <circle cx="62" cy="170" r="8"/><circle cx="58" cy="190" r="7"/><circle cx="64" cy="208" r="6"/>
        <circle cx="100" cy="168" r="7"/><circle cx="104" cy="186" r="6"/>
    </g>

    {{-- Wall frame (calendar card) --}}
    <rect x="232" y="70" width="70" height="78" rx="12" fill="#f5b9bb"/>
    <rect x="258" y="60" width="18" height="16" rx="5" fill="#e7797d"/>
    <path d="M253 96c0-6 9-8 11 0 2-8 11-6 11 0 0 7-11 13-11 13s-11-6-11-13z" fill="#f59fb0"/>
    <rect x="248" y="118" width="38" height="6" rx="3" fill="#fff" opacity=".8"/>
    <rect x="248" y="130" width="26" height="6" rx="3" fill="#fff" opacity=".8"/>

    {{-- Floor --}}
    <ellipse cx="290" cy="430" rx="230" ry="16" fill="#d9b9a6" opacity=".45"/>

    {{-- Bed --}}
    <rect x="96" y="250" width="34" height="176" rx="17" fill="url(#wood)"/>
    <path d="M96 290a66 66 0 0 1 66-66h0a0 0 0 0 1 0 0v60H96z" fill="none"/>
    <rect x="80" y="236" width="70" height="120" rx="35" fill="url(#wood)"/>
    <rect x="110" y="330" width="380" height="70" rx="22" fill="#e8c79c"/>
    <rect x="118" y="304" width="364" height="52" rx="24" fill="#fffaf6"/>
    <rect x="142" y="276" width="96" height="48" rx="22" fill="#ffffff"/>
    <rect x="150" y="284" width="80" height="32" rx="16" fill="#f7efe9"/>
    <path d="M226 316c40-30 230-34 262 0v38a24 24 0 0 1-24 24H250a24 24 0 0 1-24-24z" fill="url(#blanket)"/>
    <path d="M250 340c60-8 160-8 230 0" stroke="#ffffff" stroke-opacity=".35" stroke-width="6" stroke-linecap="round"/>
    <rect x="458" y="300" width="40" height="126" rx="18" fill="url(#wood)"/>
    <rect x="124" y="396" width="14" height="30" rx="6" fill="#d9ae79"/>
    <rect x="462" y="396" width="14" height="30" rx="6" fill="#d9ae79"/>

    {{-- Side table with succulent --}}
    <rect x="510" y="356" width="76" height="70" rx="12" fill="url(#wood)"/>
    <rect x="518" y="376" width="60" height="22" rx="6" fill="#ecd0aa"/>
    <circle cx="548" cy="387" r="4" fill="#d1a571"/>
    <path d="M530 356l4-24h28l4 24z" fill="#fff"/>
    <g fill="#8cc47f"><ellipse cx="548" cy="322" rx="7" ry="16"/><ellipse cx="536" cy="326" rx="6" ry="13" transform="rotate(-30 536 326)"/><ellipse cx="560" cy="326" rx="6" ry="13" transform="rotate(30 560 326)"/></g>

    {{-- Floor plant --}}
    <path d="M24 426l6-50h52l6 50z" fill="#f2a9ac"/>
    <rect x="22" y="370" width="68" height="12" rx="6" fill="#e98184"/>
    <g fill="#79b86d">
        <path d="M56 372c-20-16-26-42-18-66 16 14 22 40 18 66z"/>
        <path d="M56 372c18-18 34-30 52-30-6 18-26 30-52 30z"/>
        <path d="M56 372c-14-6-32-6-42-20 16-6 32 2 42 20z"/>
    </g>
</svg>
