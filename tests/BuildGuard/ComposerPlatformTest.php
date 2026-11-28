<?php

declare(strict_types=1);

namespace App\Tests\BuildGuard;

use PHPUnit\Framework\TestCase;

/**
 * `config.platform.php` decides which PHP composer resolves dependencies for. Production and staging run
 * PHP 8.4 (shared `nginx_fpm_shared`), so a platform below 8.4 makes composer refuse packages that need 8.4
 * and lets the lock drift away from the runtime. The pin must not fall back under 8.4.
 */
final class ComposerPlatformTest extends TestCase
{
    private const string MIN_PLATFORM = '8.4';

    public function testPlatformPhpIsAtLeastTheRuntimeVersion(): void
    {
        $composer = json_decode((string) file_get_contents(__DIR__ . '/../../composer.json'), true, 512, JSON_THROW_ON_ERROR);

        $platform = $composer['config']['platform']['php'] ?? null;

        self::assertIsString($platform, 'composer.json must pin config.platform.php.');
        self::assertTrue(
            version_compare($platform, self::MIN_PLATFORM, '>='),
            sprintf('config.platform.php is %s, but production runs PHP %s — resolve dependencies for the runtime.', $platform, self::MIN_PLATFORM),
        );
    }

    public function testBuildVendorRunnerIsAtLeastTheRuntimeVersion(): void
    {
        // The lock requires PHP >= 8.4 (vendor/composer/platform_check.php), and build-vendor runs `composer install`
        // with auto-scripts (cache:clear) on the runner — a runner below 8.4 fails the release build.
        $workflow = (string) file_get_contents(__DIR__ . '/../../.github/workflows/build-vendor.yml');

        preg_match_all('/default:\s*"(\d+\.\d+)"/', $workflow, $defaults);
        preg_match_all('/php-version:\s*\$\{\{\s*inputs\.php_version\s*\|\|\s*\'(\d+\.\d+)\'/', $workflow, $fallbacks);
        $versions = array_merge($defaults[1], $fallbacks[1]);

        self::assertNotEmpty($fallbacks[1], 'build-vendor.yml must set php-version from inputs.php_version with a fallback.');
        foreach ($versions as $version) {
            self::assertTrue(
                version_compare($version, self::MIN_PLATFORM, '>='),
                sprintf('build-vendor.yml uses PHP %s, but the lock needs PHP %s.', $version, self::MIN_PLATFORM),
            );
        }
    }
}
