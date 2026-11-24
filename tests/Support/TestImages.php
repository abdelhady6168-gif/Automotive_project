<?php

namespace Tests\Support;

use Illuminate\Http\UploadedFile;

/**
 * Real image files for upload tests, made without the GD extension (which
 * this server does not have, so UploadedFile::fake()->image() cannot be used).
 *
 *   png() / webp()  minimal but valid files: PHP's fileinfo recognises their
 *                   type and getimagesize() reads their width and height.
 *   jpeg()          a temporary COPY of one of the project's photographs
 *                   (the original file is never touched).
 */
class TestImages
{
    public static function png(int $width, int $height = 20, string $name = 'photo.png'): UploadedFile
    {
        $chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $row = "\x00".str_repeat("\x00\x00\x00", $width); // filter byte + black RGB pixels

        $bytes = "\x89PNG\r\n\x1a\n"
            .$chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0))
            .$chunk('IDAT', gzcompress(str_repeat($row, $height)))
            .$chunk('IEND', '');

        return self::file($bytes, $name, 'image/png');
    }

    public static function webp(int $width, int $height = 900, string $name = 'photo.webp'): UploadedFile
    {
        $vp8x = 'VP8X'.pack('V', 10)."\x00\x00\x00\x00"
            .substr(pack('V', $width - 1), 0, 3).substr(pack('V', $height - 1), 0, 3);

        return self::file('RIFF'.pack('V', 4 + strlen($vp8x)).'WEBP'.$vp8x, $name, 'image/webp');
    }

    /** A copy of a committed 1,920 px JPEG, optionally padded to a larger file size. */
    public static function jpeg(string $name = 'photo.jpg', int $extraBytes = 0): UploadedFile
    {
        $bytes = file_get_contents(public_path('images/vehicles/aston-martin-db12/exterior-01.jpg'));

        return self::file($bytes.str_repeat("\x00", $extraBytes), $name, 'image/jpeg');
    }

    /** Any bytes, with any name and claimed MIME type (for disguised files). */
    public static function file(string $bytes, string $name, string $claimedMime): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'upl');
        file_put_contents($path, $bytes);

        return new UploadedFile($path, $name, $claimedMime, null, true); // true = test mode
    }
}
