<?php

declare(strict_types=1);

namespace Tardis\Support;

use RuntimeException;

final class Directory
{
    /**
     * Create a directory unless it exists. Two processes may both find it
     * missing; the one that loses the race must not fail on "File exists".
     */
    public static function ensure(string $path): void
    {
        if (! is_dir($path) && ! @mkdir($path, 0755, true) && ! is_dir($path)) {
            throw new RuntimeException("The directory [{$path}] could not be created.");
        }
    }
}
