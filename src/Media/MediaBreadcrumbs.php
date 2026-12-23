<?php

declare(strict_types=1);

namespace Tardis\Media;

/** The breadcrumb trail for a media folder path. */
final class MediaBreadcrumbs
{
    /**
     * @return list<array{label: string, path: string}>
     */
    public static function forPath(string $path): array
    {
        $parts = $path ? explode('/', $path) : [];
        $breadcrumbs = [['label' => 'Home', 'path' => '']];

        $current = '';
        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }
            $current = $current ? $current.'/'.$part : $part;
            $breadcrumbs[] = ['label' => $part, 'path' => $current];
        }

        return $breadcrumbs;
    }
}
