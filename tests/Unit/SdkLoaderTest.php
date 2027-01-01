<?php

declare(strict_types=1);

namespace Avunu\WPCloudFiles\Tests\Unit;

use Avunu\WPCloudFiles\SdkLoader;
use Aws\S3\S3Client as AwsS3Client;
use Composer\Autoload\ClassLoader;
use PHPUnit\Framework\TestCase;

/**
 * Another plugin's autoloader, registered later and in front, offers its own
 * copy of an SDK class.
 */
final class SdkLoaderTest extends TestCase
{
    private ?ClassLoader $foreign = null;
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        self::assertTrue(SdkLoader::locate());
    }

    protected function tearDown(): void
    {
        $this->foreign?->unregister();
        array_map('unlink', glob($this->dir . '/*.php') ?: []);
        if ($this->dir !== '') {
            rmdir($this->dir);
        }
        parent::tearDown();
    }

    private function foreignCopyOf(string $class): void
    {
        $this->dir = sys_get_temp_dir() . '/wpcf-sdk-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        $cut = (int) strrpos($class, '\\');
        $file = $this->dir . '/Foreign.php';
        file_put_contents(
            $file,
            '<?php namespace ' . substr($class, 0, $cut) . '; class ' . substr($class, $cut + 1) . ' {}'
        );
        $this->foreign = new ClassLoader();
        $this->foreign->addClassMap([$class => $file]);
        $this->foreign->register(true);
    }

    private static function sdkDir(): string
    {
        return dirname((string) (new \ReflectionClass(AwsS3Client::class))->getFileName());
    }

    public function testTheRestOfTheSdkComesFromTheCopyInUse(): void
    {
        $class = 'Aws\\S3\\BatchDelete';
        self::assertFalse(class_exists($class, false), 'pick a class nothing has loaded yet');
        $this->foreignCopyOf($class);

        SdkLoader::prefer();

        self::assertTrue(class_exists($class));
        self::assertSame(
            self::sdkDir() . '/BatchDelete.php',
            (new \ReflectionClass($class))->getFileName()
        );
    }

    public function testAnotherPluginKeepsItsCopyUntilTheBucketIsUsed(): void
    {
        $class = 'Aws\\S3\\ObjectCopier';
        self::assertFalse(class_exists($class, false), 'pick a class nothing has loaded yet');
        $this->foreignCopyOf($class);

        self::assertTrue(SdkLoader::locate());

        self::assertTrue(class_exists($class));
        self::assertSame($this->dir . '/Foreign.php', (new \ReflectionClass($class))->getFileName());
    }

    public function testOtherLibrariesAreLeftToTheirPlugins(): void
    {
        $this->foreignCopyOf('SomePlugin\\Vendor\\Thing');
        SdkLoader::prefer();

        self::assertTrue(class_exists('SomePlugin\\Vendor\\Thing'));
    }

    public function testCallingAgainRegistersNothingMore(): void
    {
        SdkLoader::prefer();
        $count = count(spl_autoload_functions());
        SdkLoader::prefer();

        self::assertCount($count, spl_autoload_functions());
    }
}
