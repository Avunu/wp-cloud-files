<?php

namespace Avunu\WPCloudFiles;

use League\Flysystem\CorruptedPathDetected;
use League\Flysystem\PathNormalizer;
use League\Flysystem\PathTraversalDetected;

/**
 * Flysystem's own normalizer refuses every name with a character of Unicode's
 * "other" categories. That covers control characters, but also the invisible
 * format characters (a zero-width space, a joiner, a direction mark) that come
 * along when a title is pasted into a file name. WordPress stores such uploads
 * and S3 holds them, so they have to be found, uploaded and deleted like any
 * other. Control characters and broken UTF-8 are still refused.
 */
class ObjectKeyNormalizer implements PathNormalizer
{
    public function normalizePath(string $path): string
    {
        // false (not UTF-8) is refused as well as 1.
        if (preg_match('#\p{Cc}#u', $path) !== 0) {
            throw CorruptedPathDetected::forPath($path);
        }

        $parts = [];

        foreach (explode('/', str_replace('\\', '/', $path)) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }

            if ($part === '..') {
                if ($parts === []) {
                    throw PathTraversalDetected::forPath($path);
                }

                array_pop($parts);
                continue;
            }

            $parts[] = $part;
        }

        return implode('/', $parts);
    }
}
