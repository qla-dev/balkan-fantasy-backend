<?php

declare(strict_types=1);

// Optional cPanel trigger. The token is provisioned separately on the server.
$root = dirname(__DIR__);
$token = trim((string) @file_get_contents($root.'/storage/app/private/deploy.token'));
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
    || empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'off'
    || strlen($token) < 32
    || ! hash_equals($token, $_SERVER['HTTP_X_DEPLOY_TOKEN'] ?? '')) {
    http_response_code(404);
    exit;
}

set_time_limit(0);
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
$log = $root.'/storage/logs/deploy.log';
$process = proc_open(['/bin/bash', 'scripts/deploy.sh', '--pull'], [
    0 => ['file', '/dev/null', 'r'],
    1 => ['file', $log, 'a'],
    2 => ['redirect', 1],
], $pipes, $root);

if (! is_resource($process) || proc_close($process) !== 0) {
    http_response_code(500);
    exit("Deployment failed. Check storage/logs/deploy.log.\n");
}
echo "Balkan Fantasy deployed.\n";
