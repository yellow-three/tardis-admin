<?php

declare(strict_types=1);

namespace Tardis\Media;

/**
 * Resizes and re-encodes raster images with PHP's GD extension.
 *
 * Processing is optional: without GD, or for a format GD cannot read (SVG,
 * a corrupt file), every method answers null and the caller keeps the
 * original bytes. Images are never enlarged.
 */
class ImageProcessor
{
    /** Formats GD can read and write back in the same format. */
    private const FORMATS = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    public function available(): bool
    {
        return extension_loaded('gd') && function_exists('imagecreatefromstring');
    }

    public function supports(?string $mimeType): bool
    {
        return $this->available() && in_array($mimeType, self::FORMATS, true);
    }

    /**
     * Fit the image inside $width x $height, keeping its proportions. With
     * $crop, fill the box exactly instead, cutting the overflow from the
     * centre. A missing side is free.
     *
     * @return string|null the encoded image, or null when it could not be processed
     */
    public function resize(string $contents, string $mimeType, ?int $width, ?int $height, int $quality = 90, bool $crop = false): ?string
    {
        if (! $this->supports($mimeType) || ($width === null && $height === null)) {
            return null;
        }

        $source = $this->open($contents);

        if ($source === null) {
            return null;
        }

        [$srcW, $srcH] = [imagesx($source), imagesy($source)];
        [$x, $y, $cutW, $cutH, $dstW, $dstH] = $this->geometry($srcW, $srcH, $width, $height, $crop);

        $target = imagecreatetruecolor($dstW, $dstH);
        $this->preserveAlpha($target, $mimeType);

        imagecopyresampled($target, $source, 0, 0, $x, $y, $dstW, $dstH, $cutW, $cutH);

        return $this->encode($target, $mimeType, $quality);
    }

    /**
     * Cut the box $x, $y, $width x $height out of the image at its natural
     * size. GIF is refused on purpose: GD keeps only the first frame, so an
     * animated image would silently lose its animation.
     *
     * @return string|null the encoded image, or null when it could not be processed
     */
    public function crop(string $contents, string $mimeType, int $x, int $y, int $width, int $height, int $quality = 90): ?string
    {
        if (! $this->supports($mimeType) || $mimeType === 'image/gif'
            || $x < 0 || $y < 0 || $width < 1 || $height < 1) {
            return null;
        }

        $source = $this->open($contents);

        if ($source === null) {
            return null;
        }

        if ($x + $width > imagesx($source) || $y + $height > imagesy($source)) {
            return null;
        }

        $target = imagecreatetruecolor($width, $height);
        $this->preserveAlpha($target, $mimeType);

        imagecopyresampled($target, $source, 0, 0, $x, $y, $width, $height, $width, $height);

        return $this->encode($target, $mimeType, $quality);
    }

    /**
     * The image's width and height the way a browser shows it: a photo whose
     * EXIF data turns it on its side has the two swapped.
     *
     * @return array{0: int, 1: int}|null width and height, or null when GD cannot read it
     */
    public function dimensions(string $contents): ?array
    {
        if (! $this->available()) {
            return null;
        }

        $info = @getimagesizefromstring($contents);

        if (! is_array($info)) {
            return null;
        }

        return $this->orientation($contents) >= 5
            ? [(int) $info[1], (int) $info[0]]
            : [(int) $info[0], (int) $info[1]];
    }

    /**
     * Decode the image upright. Phones store the sensor's pixels plus an EXIF
     * note on how to turn them; browsers follow the note, GD ignores it and
     * drops it when it encodes. Without turning the pixels here, a crop would
     * cut another area than the one selected and a thumbnail would lie on its
     * side.
     */
    private function open(string $contents): ?\GdImage
    {
        $image = @imagecreatefromstring($contents);

        if ($image === false) {
            return null;
        }

        $orientation = $this->orientation($contents);

        $angle = match ($orientation) {
            3 => 180,
            5, 6 => -90,
            7, 8 => 90,
            default => 0,
        };

        if ($angle !== 0) {
            $image = imagerotate($image, $angle, 0) ?: $image;
        }

        if (in_array($orientation, [2, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        } elseif ($orientation === 4) {
            imageflip($image, IMG_FLIP_VERTICAL);
        }

        return $image;
    }

    /**
     * The EXIF orientation (1-8) of a JPEG, 1 when there is none. Read from
     * the bytes because the exif extension is not a requirement of Tardis.
     */
    private function orientation(string $contents): int
    {
        if (! str_starts_with($contents, "\xFF\xD8")) {
            return 1;
        }

        $offset = 2;

        while (substr($contents, $offset, 1) === "\xFF" && strlen($contents) >= $offset + 4) {
            $marker = ord($contents[$offset + 1]);
            $length = $this->integer($contents, $offset + 2, 2);

            // Image data starts here; EXIF always comes before it.
            if ($marker === 0xDA || $length < 2) {
                return 1;
            }

            if ($marker === 0xE1 && substr($contents, $offset + 4, 6) === "Exif\0\0") {
                return $this->tiffOrientation(substr($contents, $offset + 10, $length - 8));
            }

            $offset += 2 + $length;
        }

        return 1;
    }

    /** Find tag 0x0112 in the first directory of an EXIF block. */
    private function tiffOrientation(string $tiff): int
    {
        $little = str_starts_with($tiff, 'II');
        $directory = $this->integer($tiff, 4, 4, $little);
        $entries = $this->integer($tiff, $directory, 2, $little);

        for ($i = 0; $i < $entries; $i++) {
            $entry = $directory + 2 + $i * 12;

            if ($entry + 12 > strlen($tiff)) {
                break;
            }

            if ($this->integer($tiff, $entry, 2, $little) === 0x0112) {
                $value = $this->integer($tiff, $entry + 8, 2, $little);

                return $value >= 1 && $value <= 8 ? $value : 1;
            }
        }

        return 1;
    }

    /** An unsigned integer of $size bytes, 0 when the data ends before it. */
    private function integer(string $bytes, int $offset, int $size, bool $little = false): int
    {
        $part = substr($bytes, $offset, $size);

        if (strlen($part) < $size) {
            return 0;
        }

        return (int) hexdec(bin2hex($little ? strrev($part) : $part));
    }

    /**
     * @return array{0: int, 1: int, 2: int, 3: int, 4: int, 5: int} source x, y, cut width, cut height, target width, target height
     */
    private function geometry(int $srcW, int $srcH, ?int $width, ?int $height, bool $crop): array
    {
        $width = $width !== null && $width > 0 ? $width : null;
        $height = $height !== null && $height > 0 ? $height : null;

        if ($crop && $width !== null && $height !== null) {
            $dstW = min($width, $srcW);
            $dstH = min($height, $srcH);
            $scale = max($dstW / $srcW, $dstH / $srcH);
            $cutW = (int) round($dstW / $scale);
            $cutH = (int) round($dstH / $scale);

            return [intdiv($srcW - $cutW, 2), intdiv($srcH - $cutH, 2), $cutW, $cutH, $dstW, $dstH];
        }

        $scale = min(1, $width !== null ? $width / $srcW : 1, $height !== null ? $height / $srcH : 1);

        return [0, 0, $srcW, $srcH, max(1, (int) round($srcW * $scale)), max(1, (int) round($srcH * $scale))];
    }

    /**
     * Give a fresh truecolor canvas a transparent background for the formats
     * that can carry one, so a crop or resize keeps PNG/WebP transparency.
     */
    private function preserveAlpha(\GdImage $image, string $mimeType): void
    {
        if (in_array($mimeType, ['image/png', 'image/webp', 'image/gif'], true)) {
            imagealphablending($image, false);
            imagesavealpha($image, true);
            imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        }
    }

    private function encode(\GdImage $image, string $mimeType, int $quality): ?string
    {
        $quality = max(1, min(100, $quality));

        ob_start();

        $ok = match ($mimeType) {
            'image/jpeg' => imagejpeg($image, null, $quality),
            'image/png' => imagepng($image, null, (int) round((100 - $quality) * 9 / 100)),
            'image/webp' => imagewebp($image, null, $quality),
            'image/gif' => imagegif($image),
            default => false,
        };

        $bytes = (string) ob_get_clean();

        return $ok && $bytes !== '' ? $bytes : null;
    }
}
