<?php

namespace Avunu\WPCloudFiles;

use Aws\S3\S3Client as AwsS3Client;
use Composer\Autoload\ClassLoader;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;

/**
 * Keeps the AWS SDK in one piece.
 *
 * Another plugin can bundle its own, older SDK, and a Composer autoloader puts
 * itself in front of those registered before it. Classes of both copies then mix,
 * and the first request to the bucket is a fatal error. So the plugin remembers at
 * load time which autoloader has its SDK, without loading any of it, and puts that
 * one in front when it is about to talk to the bucket. A request that does not
 * leaves the other plugin with its own libraries, all of them.
 */
final class SdkLoader
{
    /** What a request to the bucket is made of. Versions of these do not mix. */
    private const NAMESPACES = ['Aws\\', 'GuzzleHttp\\', 'JmesPath\\', 'League\\Flysystem\\', 'Psr\\Http\\'];

    private static ?ClassLoader $owner = null;

    /** @var (\Closure(string): void)|null */
    private static ?\Closure $loader = null;

    /**
     * Find the plugin's own SDK. Returns whether there is one.
     */
    public static function locate(): bool
    {
        foreach (spl_autoload_functions() as $function) {
            $loader = is_array($function) ? $function[0] : null;
            if (
                $loader instanceof ClassLoader
                && $loader->findFile(AwsS3Client::class) !== false
                && $loader->findFile(AwsS3V3Adapter::class) !== false
            ) {
                self::$owner = $loader;
                return true;
            }
        }

        // Provided by something other than Composer's autoloader.
        return class_exists(AwsS3Client::class) && class_exists(AwsS3V3Adapter::class);
    }

    /**
     * Take the SDK, and the libraries it is built on, from the plugin's own copy
     * from here on.
     */
    public static function prefer(): void
    {
        $owner = self::$owner;
        if ($owner === null || (self::$loader !== null && spl_autoload_functions()[0] === self::$loader)) {
            return;
        }

        if (self::$loader !== null) {
            spl_autoload_unregister(self::$loader);
        }
        self::$loader = static function (string $class) use ($owner): void {
            foreach (self::NAMESPACES as $namespace) {
                if (str_starts_with($class, $namespace)) {
                    $owner->loadClass($class);
                    return;
                }
            }
        };
        spl_autoload_register(self::$loader, true, true);
    }
}
