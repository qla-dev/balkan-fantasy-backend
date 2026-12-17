<?php

declare(strict_types=1);

// Balkan Fantasy follows the Foot90 shared-hosting deployment.
if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Accel-Buffering: no');
    header('X-Robots-Tag: noindex, nofollow');
    ini_set('display_errors', '0');
    if ($_SERVER['REQUEST_METHOD'] === 'HEAD') {
        exit;
    }
    if (! in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
        header('Allow: GET, HEAD, POST');
        http_response_code(405);
        exit;
    }
}

$unavailableFunctions = array_filter(
    ['exec', 'proc_open', 'putenv'],
    static fn (string $function): bool => ! function_exists($function),
);

if ($unavailableFunctions !== []) {
    if (PHP_SAPI !== 'cli') {
        http_response_code(500);
    }

    echo 'Redeploy requires PHP functions unavailable in this environment: '
        .implode(', ', $unavailableFunctions).". Run the deploy from a shell with these functions enabled.\n";
    exit(1);
}

set_time_limit(0);
ini_set('memory_limit', '512M');
ini_set('output_buffering', '0');
ini_set('zlib.output_compression', '0');

$baseDir = dirname(__DIR__);
if (! chdir($baseDir)) {
    echo "Could not enter the backend directory.\n";
    exit(1);
}

$composerHome = $baseDir.DIRECTORY_SEPARATOR.'.composer';
$composerCache = $composerHome.DIRECTORY_SEPARATOR.'cache';
if (! is_dir($composerCache) && ! @mkdir($composerCache, 0755, true) && ! is_dir($composerCache)) {
    echo "Could not create the Composer cache directory.\n";
    exit(1);
}

$deployLock = @fopen($composerHome.DIRECTORY_SEPARATOR.'deploy.lock', 'c');
if ($deployLock === false || ! flock($deployLock, LOCK_EX | LOCK_NB)) {
    echo "Could not acquire the deploy lock. Check for a running deploy or a permissions issue.\n";
    exit(1);
}

putenv('COMPOSER_ALLOW_SUPERUSER=1');
putenv('COMPOSER_NO_INTERACTION=1');
putenv('GIT_TERMINAL_PROMPT=0');

// Guard against a DB_HOST accidentally saved with an http(s):// prefix.
$environmentFile = $baseDir.DIRECTORY_SEPARATOR.'.env';
if (is_file($environmentFile)) {
    $environment = file_get_contents($environmentFile);

    if (is_string($environment)) {
        $normalizedEnvironment = preg_replace('/^(DB_HOST=)https?:\/\//m', '$1', $environment);

        if (is_string($normalizedEnvironment) && $normalizedEnvironment !== $environment) {
            file_put_contents($environmentFile, $normalizedEnvironment, LOCK_EX);
        }
    }
}

putenv('COMPOSER_HOME='.$composerHome);
putenv('COMPOSER_CACHE_DIR='.$composerCache);
putenv('COMPOSER_MEMORY_LIMIT=512M');

while (ob_get_level() > 0) {
    ob_end_flush();
}
ob_implicit_flush(true);

$startedAt = time();
$log = $baseDir.'/storage/logs/deploy.log';
$write = static function (string $message) use ($log): void {
    file_put_contents($log, $message, FILE_APPEND | LOCK_EX);
    echo $message;
    flush();
};
// Keep command output (including exception details) in the private log.
$archiveError = false;
$output = static function (string $message) use ($log, $write, &$archiveError): void {
    if (str_contains($message, 'Cannot open phar archive')) {
        $archiveError = true;
    }
    if (PHP_SAPI === 'cli') {
        $write($message);
    } else {
        file_put_contents($log, $message, FILE_APPEND | LOCK_EX);
    }
};
$shellArg = static fn (string $value): string => escapeshellarg($value);

$findExecutable = static function (array $commands): ?string {
    foreach ($commands as $command) {
        if (str_contains($command, DIRECTORY_SEPARATOR) && is_file($command) && is_executable($command)) {
            return $command;
        }

        $check = PHP_OS_FAMILY === 'Windows'
            ? 'where '.escapeshellarg($command)
            : 'command -v '.escapeshellarg($command);
        $output = [];
        exec($check, $output, $exitCode);
        if ($exitCode === 0 && isset($output[0]) && $output[0] !== '') {
            return trim($output[0]);
        }
    }

    return null;
};

$downloadComposer = static function (string $targetFile, callable $write): bool {
    $composerUrl = 'https://getcomposer.org/download/latest-stable/composer.phar';
    $write("Composer was not found. Downloading local composer.phar...\n");

    $composerPhar = @file_get_contents($composerUrl);

    if ($composerPhar === false) {
        $write("Could not download Composer from {$composerUrl}.\n");
        $write("Ensure allow_url_fopen is enabled, or upload composer.phar to the project root.\n");

        return false;
    }

    $temporaryFile = tempnam(dirname($targetFile), 'composer-');
    if ($temporaryFile === false) {
        $write("Could not create a temporary Composer download file.\n");

        return false;
    }

    if (@file_put_contents($temporaryFile, $composerPhar) !== strlen($composerPhar)
        || ! @rename($temporaryFile, $targetFile)) {
        @unlink($temporaryFile);
        $write("Could not write Composer to {$targetFile}. Check directory permissions.\n");

        return false;
    }

    $write("Saved local Composer to {$targetFile}.\n");

    return true;
};

$php = null;
foreach (array_filter([
    PHP_SAPI === 'cli' ? PHP_BINARY : null,
    'php',
    '/usr/local/bin/php',
    '/usr/bin/php',
    '/opt/cpanel/ea-php83/root/usr/bin/php',
    '/opt/cpanel/ea-php84/root/usr/bin/php',
    '/opt/cpanel/ea-php82/root/usr/bin/php',
]) as $candidate) {
    $executable = $findExecutable([$candidate]);
    if ($executable === null) {
        continue;
    }

    $check = 'exit(PHP_SAPI === \'cli\' && PHP_VERSION_ID >= 80200 && PHP_VERSION_ID < 90000 ? 0 : 1);';
    exec($shellArg($executable).' -r '.$shellArg($check).' 2>&1', $versionOutput, $versionExit);
    if ($versionExit === 0) {
        $php = $executable;
        break;
    }
}

if ($php === null) {
    $write("Could not find CLI PHP compatible with the application's PHP 8.2+ requirement.\n");
    exit(127);
}

$phpCommand = $shellArg($php);

$runCommand = static function (string $command, string $cwd, callable $write): int {
    $process = proc_open($command, [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        // On Windows two blocking pipes can deadlock when Composer fills stderr.
        2 => ['redirect', 1],
    ], $pipes, $cwd);

    if (! is_resource($process)) {
        $write("Failed to start command: {$command}\n");

        return 1;
    }

    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    $lastOutputAt = time();
    $exitCode = null;

    do {
        while (($line = fgets($pipes[1])) !== false) {
            $lastOutputAt = time();
            $write($line);
        }

        $status = proc_get_status($process);
        if (! $status['running']) {
            $exitCode = $status['exitcode'];
            break;
        }

        if (time() - $lastOutputAt >= 15) {
            $lastOutputAt = time();
            $write('... still running at '.date('H:i:s')."\n");
        }
        usleep(100000);
    } while (true);

    while (($line = fgets($pipes[1])) !== false) {
        $write($line);
    }
    fclose($pipes[1]);

    $closeCode = proc_close($process);

    return is_int($exitCode) && $exitCode >= 0 ? $exitCode : $closeCode;
};

if (PHP_SAPI !== 'cli' || ! in_array('--no-pull', $argv, true)) {
    $write("\n=== Pulling latest code ===\n");
    $pullExit = $runCommand('git pull --ff-only', $baseDir, $output);
    if ($pullExit !== 0) {
        $write("Pulling latest code failed with exit code {$pullExit}. Check storage/logs/deploy.log.\n");
        exit($pullExit);
    }
}
if (! is_file($environmentFile)) {
    $write("Create the production .env before deployment.\n");
    exit(1);
}

$composerPhar = $baseDir.DIRECTORY_SEPARATOR.'composer.phar';
// Use the CLI working directory so host aliases do not affect PHP's script path.
$localComposer = $phpCommand.' '.$shellArg('composer.phar');
$composer = null;

if (is_file($composerPhar)) {
    exec($localComposer.' --version 2>&1', $composerOutput, $composerExit);
    if ($composerExit === 0) {
        $composer = $localComposer;
    } else {
        $write("The local composer.phar could not start. Looking for another Composer installation.\n");
    }
}

$fallbackPhar = null;
$fallbackComposer = static function () use ($findExecutable, $downloadComposer, $phpCommand, $shellArg, $write, &$fallbackPhar): ?string {
    $globalComposer = $findExecutable(['composer', '/opt/cpanel/composer/bin/composer']);
    if ($globalComposer !== null) {
        $composer = $shellArg($globalComposer);
    } else {
        $temporaryDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'balkan-fantasy-composer-'.bin2hex(random_bytes(12));
        if (! mkdir($temporaryDirectory, 0700)) {
            $write("Could not create a private temporary directory for Composer.\n");
            exit(1);
        }

        $fallbackPhar = $temporaryDirectory.DIRECTORY_SEPARATOR.'composer.phar';
        register_shutdown_function(static function () use ($fallbackPhar, $temporaryDirectory): void {
            if (is_file($fallbackPhar)) {
                unlink($fallbackPhar);
            }
            rmdir($temporaryDirectory);
        });

        if ($downloadComposer($fallbackPhar, $write)) {
            $composer = $phpCommand.' '.$shellArg($fallbackPhar);
        }
    }

    return $composer ?? null;
};

$composer ??= $fallbackComposer();
if ($composer === null) {
    exit(127);
}

$install = ' install --no-interaction --prefer-dist --no-progress --optimize-autoloader --no-dev --no-ansi';
$commands = [
    ['label' => 'Installing Composer dependencies', 'command' => $composer.$install],
    ['label' => 'Clearing Laravel config cache', 'command' => $phpCommand.' artisan config:clear --no-ansi'],
    ['label' => 'Running database migrations', 'command' => $phpCommand.' artisan migrate --force --no-ansi'],
    ['label' => 'Rebuilding Laravel route cache', 'command' => $phpCommand.' artisan route:cache --no-ansi'],
    ['label' => 'Clearing Laravel view cache', 'command' => $phpCommand.' artisan view:clear --no-ansi'],
    ['label' => 'Rebuilding Laravel config cache', 'command' => $phpCommand.' artisan config:cache --no-ansi'],
];

foreach ($commands as $index => $step) {
    $write("\n=== {$step['label']} ===\n");
    $output("Command: {$step['command']}\n");
    $exitCode = $runCommand($step['command'], $baseDir, $output);
    // The host can lose access to composer.phar after --version succeeds.
    if ($index === 0 && $exitCode !== 0 && $composer === $localComposer && $archiveError) {
        $write("Composer archive became unreadable during install. Retrying with the fallback.\n");
        $fallback = $fallbackComposer();
        if ($fallback !== null) {
            $exitCode = $runCommand($fallback.$install, $baseDir, $output);
        }
    }
    if ($exitCode !== 0) {
        $write("{$step['label']} failed with exit code {$exitCode}. Check storage/logs/deploy.log.\n");
        if ($index === 0) {
            clearstatcache();
            $write('Composer archive availability after failure: checkout '
                .(is_readable($composerPhar) ? 'readable' : 'unavailable')
                .', fallback '.(isset($fallbackPhar) && is_readable($fallbackPhar) ? 'readable' : 'unavailable').".\n");
        }
        exit($exitCode);
    }
}

if (function_exists('opcache_reset')) {
    opcache_reset();
    $write("OPcache cleared.\n");
}

$write("\nRedeploy completed successfully in ".(time() - $startedAt)."s.\n");
