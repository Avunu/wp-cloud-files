<?php

namespace Avunu\WPCloudFiles;

use Aws\S3\S3Client as AwsS3Client;
use Composer\Autoload\ClassLoader;

/**
 * Keeps the AWS SDK in one piece.
 *
 * Another plugin can bundle its own, older SDK, and a Composer autoloader puts
 * itself in front of those registered before it. The classes this plugin had
 * already loaded then come from one copy and every later one from the other,
 * and the first request to the bucket is a fatal error. Once Aws\S3\S3Client is
 * loaded, every other Aws\ class is taken from the copy it came from.
 */
final class SdkLoader
{
    /** @var (\Closure(string): void)|null */
    private static ?\Closure $loader = null;

    /**
     * Put the loader of the SDK in use in front. Cheap to call again: another
     * plugin may have registered its autoloader since.
     */
    public static function prefer(): void
    {
        $registered = spl_autoload_functions();
        if (self::$loader !== null && ($registered[0] ?? null) === self::$loader) {
            return;
        }

        $owner = self::owner($registered);
        if ($owner === null) {
            return;
        }

        if (self::$loader !== null) {
            spl_autoload_unregister(self::$loader);
        }
        self::$loader = static function (string $class) use ($owner): void {
            if (str_starts_with($class, 'Aws\\')) {
                $owner->loadClass($class);
            }
        };
        spl_autoload_register(self::$loader, true, true);
    }

    /**
     * The Composer autoloader that the loaded S3Client came from.
     *
     * @param array<int, mixed> $registered
     */
    private static function owner(array $registered): ?ClassLoader
    {
        $loaded = (new \ReflectionClass(AwsS3Client::class))->getFileName();
        foreach ($registered as $function) {
            $loader = is_array($function) ? ($function[0] ?? null) : null;
            if (!$loader instanceof ClassLoader) {
                continue;
            }
            $file = $loader->findFile(AwsS3Client::class);
            if ($file !== false && $loaded !== false && realpath($file) === realpath($loaded)) {
                return $loader;
            }
        }

        return null;
    }
}
