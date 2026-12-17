<?php

declare(strict_types=1);

// Keep this page usable before Composer installs Laravel.
$root = dirname(__DIR__);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$https = in_array(strtolower($_SERVER['HTTPS'] ?? ''), ['on', '1'], true);
$tokenPath = $root.'/storage/app/private/deploy.token';
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");

if ($method === 'HEAD') {
    exit;
}

if ($method === 'GET') {
    header('Content-Type: text/html; charset=utf-8');
    ?>
<!doctype html>
<html lang="bs">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Objava aplikacije · Balkan Fantasy</title>
    <style>
        * { box-sizing: border-box }
        body { margin: 0; color: #15161b; font: 16px/1.55 system-ui, sans-serif; background: #f6f6f8 }
        main { max-width: 30rem; margin: 12vh auto 0; padding: 1.5rem }
        strong { font-size: .8rem; letter-spacing: .09em; color: #cf002c }
        h1 { margin: .4rem 0; line-height: 1.2; letter-spacing: -.04em }
        p { color: #515361 }
        input, button { display: block; width: 100%; font: inherit; padding: .8rem 1rem; border-radius: .8rem }
        input { border: 1px solid #cbcbd2; margin: .4rem 0 1rem }
        button { border: 0; background: #d4002d; color: white; font-weight: 700; cursor: pointer }
        code { overflow-wrap: anywhere }
        a { color: #bb0027 }
    </style>
</head>
<body>
<main>
    <strong>BALKAN FANTASY</strong>
    <h1>Objava aplikacije</h1>
    <?php if (! $https) { ?>
        <p>Za objavu je potreban HTTPS. Ako preglednik prijavi grešku certifikata, provjeri SSL za domenu u cPanelu.</p>
        <a href="https://balkanfantasy.com/redeploy.php">Otvori sigurnu vezu</a>
    <?php } else { ?>
        <p>Preuzmi zadnju verziju s GitHuba, instaliraj pakete i pokreni preostale migracije baze.</p>
        <form method="post" action="/redeploy.php">
            <label for="token">Lozinka ili token za objavu</label>
            <input id="token" type="password" name="token" autocomplete="current-password" required>
            <button type="submit">Pokreni objavu</button>
        </form>
    <?php } ?>
</main>
</body>
</html>
    <?php
    exit;
}

header('Content-Type: text/plain; charset=utf-8');
if ($method !== 'POST') {
    header('Allow: GET, HEAD, POST');
    http_response_code(405);
    exit;
}
if (! $https) {
    http_response_code(403);
    exit("Za objavu je potreban HTTPS.\n");
}
$token = trim((string) @file_get_contents($tokenPath));
$submitted = $_SERVER['HTTP_X_DEPLOY_TOKEN'] ?? $_POST['token'] ?? '';
// A password hash replaces the generated token. Never accept the hash itself as a token.
$valid = is_string($submitted) && $submitted !== '' && (
    str_starts_with($token, '$')
        ? strlen($submitted) <= 72 && ! str_contains($submitted, "\0") && password_verify($submitted, $token)
        : strlen($token) >= 32 && hash_equals($token, $submitted)
);
if (! $valid) {
    http_response_code(403);
    exit("Provjeri lozinku ili token za objavu.\n");
}
if (! function_exists('proc_open') || ! is_executable('/bin/bash')) {
    http_response_code(503);
    exit("Hosting ne dozvoljava pokretanje skripte iz PHP-a. Koristi cPanel Git deployment.\n");
}
if (! is_dir($root.'/.git')) {
    http_response_code(409);
    exit("Za ažuriranje s GitHuba potreban je Git repozitorij na serveru.\n");
}
if (! is_file($root.'/.env')) {
    http_response_code(503);
    exit("Prvo postavi produkcijski .env na serveru.\n");
}

if (function_exists('set_time_limit')) {
    set_time_limit(0);
}
if (! is_writable($root.'/storage/logs')) {
    http_response_code(500);
    echo "PHP nema pravo pisanja u storage/logs.\n";
    exit;
}

$log = $root.'/storage/logs/deploy.log';
$process = proc_open(['/bin/bash', 'scripts/deploy.sh', '--pull'], [
    0 => ['file', '/dev/null', 'r'],
    1 => ['file', $log, 'a'],
    2 => ['redirect', 1],
], $pipes, $root);

if (! is_resource($process) || proc_close($process) !== 0) {
    http_response_code(500);
    exit("Objava nije uspjela. Provjeri storage/logs/deploy.log.\n");
}
echo "Balkan Fantasy je uspješno objavljen.\n";
