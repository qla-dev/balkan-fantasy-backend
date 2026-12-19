<?php

return [
    'back' => 'Back to sign in',
    'links' => ['privacy' => 'Privacy', 'terms' => 'Terms', 'cookies' => 'Cookies'],
    'privacy' => [
        'title' => 'Privacy policy',
        'sections' => [
            'Advertising' => 'When enabled, match screens in Croatian, English and German use Google AdSense on the web and Google AdMob in the app. Google and its partners may process IP addresses, device identifiers and ad impressions.',
            'Sign-in' => 'Apple or Google confirms your identity. Balkan Fantasy checks the signed token and stores your sign-in provider, a hashed profile identifier and any name in the token in your session. If the provider shares your name, we use it to fill in the manager field. You can edit it. You enter your password only with Apple or Google.',
            'Profile and squad' => 'Your manager name and preferences stay on your device. After setup, the server stores your team name, crest, chosen country, lineups and league memberships under your account identifier to calculate points and rankings. Other managers see the team name, crest, optional country flag and points in standings. Members can see their private league code. Anyone with that code can join.',
            'Live scores' => 'The app connects to a server hosted on Northflank for live scores. When you open a match, the app sends its match ID to receive statistics and events.',
            'Your choices' => 'You can edit your profile or restart team setup in Settings. Clearing the app or site data on your device also removes locally saved teams.',
            'Deleting your profile' => 'Choose “Delete profile” in Settings and confirm. We remove your profile from this device and the server, along with your lineups and league memberships. Your leagues pass to the longest-standing remaining member. Leagues with no other members are deleted.',
        ],
    ],
    'terms' => [
        'title' => 'Terms of use',
        'sections' => [
            'The game' => 'Balkan Fantasy lets you pick a squad from five leagues and follow the players’ performances. You can view scores without signing in. To manage a team, sign in with Apple or Google.',
            'Using your account' => 'Use your own account and sign out after playing on a shared device. Keep offensive language and other people’s personal details out of manager and team names.',
            'Scores and points' => 'Fixtures, lineups and scores depend on the match data we receive. Live updates may be delayed and corrections may change points.',
            'Keeping your progress' => 'Signing in on another device does not transfer your team. Clearing site or app data may erase your progress.',
        ],
    ],
    'cookies' => [
        'title' => 'Cookies',
        'sections' => [
            'Advertising' => 'Google and its partners may use cookies to deliver and measure ads, prevent fraud and, with your consent, personalise ads on the web.',
            'Sign-in and security' => 'The :session cookie connects your browser to your session. XSRF-TOKEN helps protect against requests other sites might try to send on your behalf. Both cookies expire after :minutes minutes of inactivity.',
            'Staying signed in on your phone' => 'The iOS and Android apps use a protected bf_device cookie to restore your sign-in. The server stores a hash of the device token, your account identifier, the provider and the expiry date. The cookie lasts up to 365 days and is renewed when you use the app. Signing out removes access on that device. Deleting your profile cancels all remembered device logins.',
            'Signing in with other services' => 'When you open the sign-in window, Apple or Google may use their own cookies on their sites.',
            'Managing your data' => 'You can delete or block cookies in your browser settings. Sign-in may stop working if you block them. Your squad is stored separately in browser storage. Clearing site data removes your local copy of the squad. League memberships and previously submitted lineups remain on the server.',
        ],
    ],
];
