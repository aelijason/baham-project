<?php

namespace App\Modules\Verification\Images;

use finfo;
use GdImage;

class ImagePreparer
{
    // Technical resource ceilings for safe synthetic development; not quality acceptance criteria.
    private const MAX_BYTES = 5 * 1024 * 1024;

    private const MAX_DIMENSION = 4096;

    private const MAX_PIXELS = 12000000;

    public function prepare(string $bytes): PreparedImage
    {
        if (! extension_loaded('gd') || ! extension_loaded('fileinfo')) {
            throw new ImagePreparationException('Image processing is unavailable.');
        }
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            throw new ImagePreparationException('Invalid image size.');
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new ImagePreparationException('Unsupported image format.');
        }
        $info = @getimagesizefromstring($bytes);
        if ($info === false || ($info['mime'] ?? null) !== $mime) {
            throw new ImagePreparationException('Invalid image data.');
        }
        [$width, $height] = $info;
        if ($width < 1 || $height < 1 || $width > self::MAX_DIMENSION || $height > self::MAX_DIMENSION || $width * $height > self::MAX_PIXELS) {
            throw new ImagePreparationException('Image dimensions are unsupported.');
        }
        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            throw new ImagePreparationException('Image could not be decoded.');
        }
        $orientation = $this->orientation($bytes, $mime);
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            if (! imageflip($source, in_array($orientation, [2, 5, 7], true) ? IMG_FLIP_HORIZONTAL : IMG_FLIP_VERTICAL)) {
                imagedestroy($source);
                throw new ImagePreparationException('Image orientation could not be corrected.');
            }
        }
        $rotation = match ($orientation) {
            3 => 180, 5, 8 => 90, 6, 7 => -90, default => 0
        };
        if ($rotation !== 0) {
            $rotated = imagerotate($source, $rotation, 0);
            if ($rotated === false) {
                imagedestroy($source);
                throw new ImagePreparationException('Image orientation could not be corrected.');
            }
            imagedestroy($source);
            $source = $rotated;
        }
        $width = imagesx($source);
        $height = imagesy($source);
        // Re-render pixels onto an opaque canvas; source EXIF and ancillary metadata are not copied.
        $canvas = imagecreatetruecolor($width, $height);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $source, 0, 0, 0, 0, $width, $height);
        $score = $this->edgeScore($canvas, $width, $height);
        ob_start();
        try {
            if (! imagejpeg($canvas, null, 90)) {
                throw new ImagePreparationException('Image could not be encoded.');
            }
            $jpeg = ob_get_contents();
        } finally {
            ob_end_clean();
            imagedestroy($source);
            imagedestroy($canvas);
        }
        if (! is_string($jpeg) || $jpeg === '') {
            throw new ImagePreparationException('Image could not be encoded.');
        }

        return new PreparedImage($jpeg, $width, $height, $score);
    }

    private function orientation(string $bytes, string $mime): int
    {
        $length = strlen($bytes);
        $exif = null;
        if ($mime === 'image/jpeg') {
            $offset = 2;
            while ($offset + 4 <= $length && ord($bytes[$offset]) === 255) {
                $marker = ord($bytes[$offset + 1]);
                if (in_array($marker, [0xDA, 0xD9], true)) {
                    break;
                }
                $size = unpack('n', substr($bytes, $offset + 2, 2))[1];
                if ($size < 2 || $offset + 2 + $size > $length) {
                    break;
                }
                $chunk = substr($bytes, $offset + 4, $size - 2);
                if ($marker === 0xE1 && str_starts_with($chunk, "Exif\0\0")) {
                    $exif = substr($chunk, 6);
                    break;
                }
                $offset += 2 + $size;
            }
        } elseif ($mime === 'image/png') {
            for ($offset = 8; $offset + 12 <= $length;) {
                $size = unpack('N', substr($bytes, $offset, 4))[1];
                if ($size > $length - $offset - 12) {
                    break;
                }
                if (substr($bytes, $offset + 4, 4) === 'eXIf') {
                    $exif = substr($bytes, $offset + 8, $size);
                    break;
                }
                $offset += $size + 12;
            }
        } elseif ($mime === 'image/webp') {
            for ($offset = 12; $offset + 8 <= $length;) {
                $size = unpack('V', substr($bytes, $offset + 4, 4))[1];
                if ($size > $length - $offset - 8) {
                    break;
                }
                if (substr($bytes, $offset, 4) === 'EXIF') {
                    $exif = substr($bytes, $offset + 8, $size);
                    break;
                }
                $offset += 8 + $size + ($size % 2);
            }
        }
        if (! is_string($exif)) {
            return 1;
        }
        if (str_starts_with($exif, "Exif\0\0")) {
            $exif = substr($exif, 6);
        }
        $length = strlen($exif);
        $order = substr($exif, 0, 2);
        if ($length < 8 || ! in_array($order, ['II', 'MM'], true)) {
            return 1;
        }
        $short = $order === 'II' ? 'v' : 'n';
        $long = $order === 'II' ? 'V' : 'N';
        if (unpack($short, substr($exif, 2, 2))[1] !== 42) {
            return 1;
        }
        $offset = unpack($long, substr($exif, 4, 4))[1];
        if ($offset > $length - 2) {
            return 1;
        }
        $count = min(unpack($short, substr($exif, $offset, 2))[1], 256);
        for ($i = 0; $i < $count; $i++) {
            $entry = $offset + 2 + $i * 12;
            if ($entry > $length - 12) {
                break;
            }
            if (unpack($short, substr($exif, $entry, 2))[1] === 0x0112 && unpack($short, substr($exif, $entry + 2, 2))[1] === 3 && unpack($long, substr($exif, $entry + 4, 4))[1] === 1) {
                $value = unpack($short, substr($exif, $entry + 8, 2))[1];

                return $value >= 1 && $value <= 8 ? $value : 1;
            }
        }

        return 1;
    }

    private function edgeScore(GdImage $image, int $width, int $height): float
    {
        $size = 96;
        $sample = imagecreatetruecolor($size, $size);
        imagecopyresampled($sample, $image, 0, 0, 0, 0, $size, $size, $width, $height);
        $total = 0;
        for ($y = 0; $y < $size; $y++) {
            for ($x = 1; $x < $size; $x++) {
                $a = imagecolorat($sample, $x - 1, $y);
                $b = imagecolorat($sample, $x, $y);
                $luma = fn ($c) => ((($c >> 16) & 255) * 299 + (($c >> 8) & 255) * 587 + ($c & 255) * 114) / 1000;
                $total += abs($luma($a) - $luma($b));
            }
        }
        imagedestroy($sample);

        // Descriptive signal only; never assert that the image is sharp or genuine.
        return round($total / ($size * ($size - 1)), 2);
    }
}
