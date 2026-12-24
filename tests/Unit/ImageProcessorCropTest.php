<?php

declare(strict_types=1);

use Tardis\Media\ImageProcessor;

beforeEach(function () {
    if (! app(ImageProcessor::class)->available()) {
        $this->markTestSkipped('The GD extension is not installed.');
    }
});

/** Encode a GD canvas in one of the formats the processor writes back. */
function cropTestEncode(GdImage $image, string $mimeType): string
{
    ob_start();

    match ($mimeType) {
        'image/jpeg' => imagejpeg($image, null, 90),
        'image/png' => imagepng($image),
        'image/webp' => imagewebp($image, null, 90),
        'image/gif' => imagegif($image),
    };

    return (string) ob_get_clean();
}

/** A solid image of the given size, encoded for the format under test. */
function cropTestImage(string $mimeType, int $width, int $height): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, imagecolorallocate($image, 30, 120, 200));

    return cropTestEncode($image, $mimeType);
}

function cropTestSize(string $bytes): array
{
    $info = getimagesizefromstring($bytes);

    return [$info[0], $info[1]];
}

test('crop returns exactly the requested box', function (string $mimeType) {
    $processor = app(ImageProcessor::class);

    $cropped = $processor->crop(cropTestImage($mimeType, 120, 90), $mimeType, 10, 20, 30, 40);

    expect($cropped)->not->toBeNull()
        ->and(cropTestSize($cropped))->toBe([30, 40]);
})->with(['image/jpeg', 'image/png']);

test('crop keeps PNG transparency', function () {
    $processor = app(ImageProcessor::class);

    $image = imagecreatetruecolor(40, 40);
    imagealphablending($image, false);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
    imagefilledrectangle($image, 0, 0, 9, 9, imagecolorallocatealpha($image, 255, 0, 0, 0));
    $png = cropTestEncode($image, 'image/png');

    $cropped = $processor->crop($png, 'image/png', 20, 20, 10, 10);

    expect($cropped)->not->toBeNull();

    $out = imagecreatefromstring((string) $cropped);
    $pixel = imagecolorat($out, 5, 5);

    // The top byte of a GD truecolor pixel holds the 7-bit alpha channel:
    // 127 is fully transparent, 0 fully opaque.
    expect(($pixel >> 24) & 0x7F)->toBe(127);
});

test('crop refuses a box outside the image or with invalid bounds', function () {
    $processor = app(ImageProcessor::class);
    $png = cropTestImage('image/png', 100, 80);

    expect($processor->crop($png, 'image/png', 81, 0, 20, 20))->toBeNull()
        ->and($processor->crop($png, 'image/png', 0, 61, 20, 20))->toBeNull()
        ->and($processor->crop($png, 'image/png', -1, 0, 20, 20))->toBeNull()
        ->and($processor->crop($png, 'image/png', 0, 0, 0, 20))->toBeNull();
});

test('crop refuses GIF and formats GD cannot read', function () {
    $processor = app(ImageProcessor::class);

    expect($processor->crop(cropTestImage('image/gif', 40, 40), 'image/gif', 0, 0, 10, 10))->toBeNull()
        ->and($processor->crop('<svg xmlns="http://www.w3.org/2000/svg"/>', 'image/svg+xml', 0, 0, 10, 10))->toBeNull()
        ->and($processor->crop('not an image', 'image/png', 0, 0, 10, 10))->toBeNull();
});

test('dimensions reads the real size from the bytes', function () {
    $processor = app(ImageProcessor::class);

    expect($processor->dimensions(cropTestImage('image/jpeg', 33, 21)))->toBe([33, 21])
        ->and($processor->dimensions('not an image'))->toBeNull();
});

/** A 40x20 JPEG, red on the left and blue on the right, with an EXIF orientation. */
function cropTestPhoto(int $orientation, bool $littleEndian = false): string
{
    $image = imagecreatetruecolor(40, 20);
    imagefilledrectangle($image, 0, 0, 19, 19, imagecolorallocate($image, 230, 20, 20));
    imagefilledrectangle($image, 20, 0, 39, 19, imagecolorallocate($image, 20, 20, 230));
    // The bottom half is lighter, so a mirrored result differs from a turned one.
    imagefilledrectangle($image, 0, 10, 19, 19, imagecolorallocate($image, 230, 160, 160));
    imagefilledrectangle($image, 20, 10, 39, 19, imagecolorallocate($image, 160, 160, 230));

    $jpeg = cropTestEncode($image, 'image/jpeg');
    [$short, $long] = $littleEndian ? ['v', 'V'] : ['n', 'N'];
    $tiff = ($littleEndian ? 'II' : 'MM').pack($short, 42).pack($long, 8).pack($short, 1)
        .pack($short, 0x0112).pack($short, 3).pack($long, 1).pack($short, $orientation).pack($short, 0).pack($long, 0);
    $segment = "Exif\0\0".$tiff;

    return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($segment) + 2).$segment.substr($jpeg, 2);
}

/** Which quarter of the photo a corner shows: R(ed), B(lue), r(ed, light) or b(lue, light). */
function cropTestCorners(string $bytes): string
{
    $image = imagecreatefromstring($bytes);
    [$w, $h] = [imagesx($image), imagesy($image)];
    $corners = '';

    foreach ([[3, 3], [$w - 4, 3], [3, $h - 4], [$w - 4, $h - 4]] as [$x, $y]) {
        $pixel = imagecolorat($image, $x, $y);
        $letter = (($pixel >> 16) & 0xFF) > ($pixel & 0xFF) ? 'r' : 'b';
        $corners .= (($pixel >> 8) & 0xFF) > 90 ? $letter : strtoupper($letter);
    }

    return $corners;
}

test('a photo is cropped the way its EXIF orientation shows it', function (int $orientation, string $corners) {
    $processor = app(ImageProcessor::class);
    $photo = cropTestPhoto($orientation);
    $size = in_array($orientation, [5, 6, 7, 8], true) ? [20, 40] : [40, 20];

    expect($processor->dimensions($photo))->toBe($size);

    $cropped = $processor->crop($photo, 'image/jpeg', 0, 0, ...$size);

    expect($cropped)->not->toBeNull()
        ->and(cropTestSize($cropped))->toBe($size)
        ->and(cropTestCorners($cropped))->toBe($corners);
})->with([
    'upright' => [1, 'RBrb'],
    'mirrored' => [2, 'BRbr'],
    'upside down' => [3, 'brBR'],
    'flipped' => [4, 'rbRB'],
    'transposed' => [5, 'RrBb'],
    'turned right' => [6, 'rRbB'],
    'transversed' => [7, 'bBrR'],
    'turned left' => [8, 'BbRr'],
    'invalid value' => [9, 'RBrb'],
]);

test('a little endian photo is turned too, and a thumbnail stands upright', function () {
    $thumbnail = app(ImageProcessor::class)->resize(cropTestPhoto(6, littleEndian: true), 'image/jpeg', 20, 20);

    expect(cropTestSize((string) $thumbnail))->toBe([10, 20]);
});

test('broken EXIF data leaves the image as it is', function () {
    $photo = cropTestPhoto(6);
    $broken = str_replace("Exif\0\0MM\0\x2A\0\0\0\x08", "Exif\0\0MM\0\x2A\xFF\xFF\xFF\xFF", $photo);

    expect($broken)->not->toBe($photo)
        ->and(app(ImageProcessor::class)->dimensions($broken))->toBe([40, 20]);
});
