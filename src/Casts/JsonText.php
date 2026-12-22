<?php

declare(strict_types=1);

namespace Tardis\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * The array/json cast with readable text in the database: Eloquent's default
 * json_encode escapes Turkish characters as \u00fc, which makes the stored
 * value impossible to find with a plain LIKE search. Values written here stay
 * UTF-8; old escaped values still decode on read.
 *
 * @implements CastsAttributes<array<string, mixed>|null, mixed>
 */
final class JsonText implements CastsAttributes
{
    public const FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    public function get(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        $decoded = json_decode((string) $value, true);

        return is_array($decoded) ? $decoded : null;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $encoded = json_encode($value, self::FLAGS);

        return $encoded === false ? null : $encoded;
    }
}
