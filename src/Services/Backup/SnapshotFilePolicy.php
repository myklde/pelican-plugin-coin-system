<?php

namespace CoinSystem\Services\Backup;

use Illuminate\Support\Facades\File;

/**
 * Defines which files are unsafe to include in plugin source snapshots or
 * restore from a snapshot. This is shared by snapshot creation, verification
 * and rollback so secret-bearing files cannot be copied accidentally.
 */
final class SnapshotFilePolicy
{
    /** Directory names that are never included in a plugin source snapshot. */
    private const EXCLUDED_DIRECTORIES = [
        'vendor',
        'node_modules',
        'storage',
        'tests',
        'scripts',
        'dist',
    ];

    /** Exact file names that are considered credential/secret bearing. */
    private const EXCLUDED_BASENAMES = [
        'panel.env',
        'env',
        'auth.json',
        'credentials.json',
        'secrets.json',
        'composer-auth.json',
        'gh-token',
        'github-token',
        'phpunit.xml',
        'phpunit-mariadb.xml',
        'agents.md',
        'releasing.md',
    ];

    private const EXCLUDED_SUFFIXES = [
        '.env',
        '.pem',
        '.key',
        '.p12',
        '.pfx',
        '.ppk',
        '.jks',
        '.keystore',
        '.kdbx',
        '.kdb',
        '.crt',
        '.cer',
        '.der',
        '.csr',
        '.sql',
        '.sql.gz',
        '.dump',
        '.dump.gz',
        '.bak',
        '.backup',
        '.log',
        '.zip',
        '.tar.gz',
        '.tgz',
    ];

    public static function isExcluded(string $relativePath): bool
    {
        $relative = ltrim(str_replace('\\', '/', $relativePath), '/');
        if ($relative === '') {
            return true;
        }

        $parts = explode('/', $relative);
        foreach ($parts as $part) {
            if ($part === '' || str_starts_with($part, '.')) {
                return true;
            }

            if (in_array(strtolower($part), self::EXCLUDED_DIRECTORIES, true)) {
                return true;
            }
        }

        $base = strtolower((string) end($parts));

        if (in_array($base, self::EXCLUDED_BASENAMES, true)) {
            return true;
        }

        if (str_ends_with($base, '.env')) {
            return true;
        }

        if (preg_match('/^(id_rsa|id_dsa|id_ecdsa|id_ed25519)(\.|$)/', $base) === 1) {
            return true;
        }

        if (str_starts_with($base, 'service-account') && str_ends_with($base, '.json')) {
            return true;
        }

        foreach (self::EXCLUDED_SUFFIXES as $suffix) {
            if (str_ends_with($base, $suffix)) {
                return true;
            }
        }

        return false;
    }

    public static function containsSensitiveContent(string $path): bool
    {
        if (! is_file($path)) {
            return false;
        }

        $extension = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        if (in_array($extension, ['gz', 'zip', 'png', 'jpg', 'jpeg', 'gif', 'ico', 'woff', 'woff2', 'ttf', 'eot', 'pdf', 'phar', 'sqlite', 'db'], true)) {
            return false;
        }

        $contents = @file_get_contents($path);
        if ($contents === false || $contents === '') {
            return false;
        }

        return self::containsSensitiveText($contents);
    }

    public static function containsSensitiveText(string $contents): bool
    {
        if ($contents === '' || str_contains($contents, "\0")) {
            return false;
        }

        if (preg_match('/-----BEGIN (?:RSA |OPENSSH |EC |PGP )?PRIVATE KEY-----/', $contents) === 1) {
            return true;
        }

        return preg_match(
            '/(?i)\b(?:APP_KEY|DB_PASSWORD|DISCORD_BOT_TOKEN|DISCORD_WEBHOOK_URL|MAIL_PASSWORD|REDIS_PASSWORD|STRIPE_SECRET|PAYPAL_CLIENT_SECRET)[ \t]*=[ \t]*\S+/',
            $contents
        ) === 1;
    }

    /** @return list<string> */
    public static function findSensitivePluginFiles(string $directory): array
    {
        if (! is_dir($directory)) {
            return [];
        }

        $findings = [];

        foreach (File::allFiles($directory, true) as $file) {
            $relative = str_replace('\\', '/', $file->getRelativePathname());

            if (self::isExcluded($relative) || self::containsSensitiveContent($file->getPathname())) {
                $findings[] = $relative;
            }
        }

        sort($findings);

        return $findings;
    }
}
