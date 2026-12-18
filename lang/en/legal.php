<?php

return [
    'back' => 'Back to sign in',
    'links' => ['privacy' => 'Privacy', 'terms' => 'Terms', 'cookies' => 'Cookies'],
    'privacy' => [
        'title' => 'Privacy policy',
        'sections' => [
            'Sign-in' => 'Apple or Google confirms your identity when you sign in. Balkan Fantasy checks the signed token and stores your sign-in provider and a hashed profile identifier in your session. You enter your password only with Apple or Google.',
            'Profile and squad' => 'Your manager name, team name, squad and preferences stay in the app or browser on this device. Signing out ends your session and keeps these details. They do not automatically appear on a different device.',
            'Live scores' => 'The app connects to a server hosted on Northflank for live scores. When you open a match, the app sends its match ID to receive statistics and events.',
            'Your choices' => 'You can edit your profile or restart team setup in Settings. Clearing the app or site data on your device also removes locally saved teams.',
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
            'Sign-in and security' => 'The :session cookie connects your browser to your session. XSRF-TOKEN helps protect against requests other sites might try to send on your behalf. Both cookies expire after :minutes minutes of inactivity.',
            'Signing in with other services' => 'When you open the sign-in window, Apple or Google may use their own cookies on their sites.',
            'Managing your data' => 'You can delete or block cookies in your browser settings. Sign-in may stop working if you block them. Your squad is stored separately in browser storage. Clearing all site data also removes your squad.',
        ],
    ],
];
