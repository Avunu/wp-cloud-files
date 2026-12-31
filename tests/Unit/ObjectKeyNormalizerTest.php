<?php

declare(strict_types=1);

namespace Avunu\WPCloudFiles\Tests\Unit;

use Avunu\WPCloudFiles\ObjectKeyNormalizer;
use Avunu\WPCloudFiles\Tests\Support\UnitTestCase;
use League\Flysystem\CorruptedPathDetected;
use League\Flysystem\PathTraversalDetected;

/**
 * @covers \Avunu\WPCloudFiles\ObjectKeyNormalizer
 */
final class ObjectKeyNormalizerTest extends UnitTestCase
{
    public function testANameWithAnInvisibleCharacterIsKeptAsItIs(): void
    {
        $key = "2024/04/Patio-In-PA\u{200B}-300x225.jpeg";

        self::assertSame($key, (new ObjectKeyNormalizer())->normalizePath($key));
    }

    public function testDotsAndRepeatedSlashesAreResolved(): void
    {
        self::assertSame('2024/05/a.jpg', (new ObjectKeyNormalizer())->normalizePath('/2024//04/../05/./a.jpg'));
    }

    public function testAControlCharacterIsRefused(): void
    {
        $this->expectException(CorruptedPathDetected::class);
        (new ObjectKeyNormalizer())->normalizePath("2024/04/a\n.jpg");
    }

    public function testBrokenUtf8IsRefused(): void
    {
        $this->expectException(CorruptedPathDetected::class);
        (new ObjectKeyNormalizer())->normalizePath("2024/04/a\xC3.jpg");
    }

    public function testLeavingTheBucketIsRefused(): void
    {
        $this->expectException(PathTraversalDetected::class);
        (new ObjectKeyNormalizer())->normalizePath('2024/../../secret');
    }
}
