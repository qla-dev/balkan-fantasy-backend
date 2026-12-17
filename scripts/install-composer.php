<?php

declare(strict_types=1);

// Bootstrap a local Composer on shared hosts without a global installation.
if (PHP_SAPI !== 'cli') {
    exit(1);
}

$signature = trim((string) file_get_contents('https://composer.github.io/installer.sig'));
$installer = file_get_contents('https://getcomposer.org/installer');
if (! $installer || ! hash_equals($signature, hash('sha384', $installer))) {
    fwrite(STDERR, "Composer installer verification failed. Install composer.phar in the checkout.\n");
    exit(1);
}

$path = tempnam(sys_get_temp_dir(), 'composer-setup-');
try {
    if (! $path || file_put_contents($path, $installer) !== strlen($installer)) {
        throw new RuntimeException('Could not write the Composer installer.');
    }
    passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg($path).' --2 --filename=composer.phar', $status);
} finally {
    if ($path) {
        unlink($path);
    }
}
exit($status);
