<?php

namespace Tests\Feature;

use App\Modules\Verification\Images\EncryptedQuarantine;
use App\Modules\Verification\Images\ImagePreparationException;
use App\Modules\Verification\Images\ImagePreparer;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VerificationImagePreparationTest extends TestCase
{
    private function generatedPng(bool $pattern): string
    {
        $image = imagecreatetruecolor(192, 192);
        $white = imagecolorallocate($image, 255, 255, 255);
        $black = imagecolorallocate($image, 0, 0, 0);
        imagefill($image, 0, 0, $white);
        if ($pattern) {
            for ($x = 0; $x < 192; $x += 8) {
                imagefilledrectangle($image, $x, 0, $x + 3, 191, $black);
            }
        }
        ob_start();
        imagepng($image);
        $bytes = ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }

    public function test_generated_images_are_decoded_reencoded_and_metadata_is_removed(): void
    {
        $preparer = app(ImagePreparer::class);
        $flat = $preparer->prepare($this->generatedPng(false).'synthetic-metadata-marker');
        $pattern = $preparer->prepare($this->generatedPng(true));
        $this->assertSame(192, $flat->width);
        $this->assertSame(192, $flat->height);
        $this->assertSame('image/jpeg', (new \finfo(FILEINFO_MIME_TYPE))->buffer($flat->jpeg));
        $this->assertStringNotContainsString('synthetic-metadata-marker', $flat->jpeg);
        $this->assertGreaterThan($flat->edgeScore, $pattern->edgeScore);
    }

    public function test_non_image_corrupt_and_large_input_are_rejected(): void
    {
        $preparer = app(ImagePreparer::class);
        foreach (['not an image', substr($this->generatedPng(false), 0, 33), str_repeat('x', 5 * 1024 * 1024 + 1)] as $invalid) {
            try {
                $preparer->prepare($invalid);
                $this->fail('Invalid image accepted.');
            } catch (ImagePreparationException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_rotated_phone_jpeg_is_reoriented_and_metadata_removed(): void
    {
        $image = imagecreatetruecolor(60, 30);
        imagefill($image, 0, 0, imagecolorallocate($image, 20, 30, 230));
        imagefilledrectangle($image, 0, 0, 20, 14, imagecolorallocate($image, 230, 20, 20));
        ob_start();
        imagejpeg($image, null, 100);
        $jpeg = ob_get_clean();
        imagedestroy($image);
        foreach ([1 => [5, 5], 2 => [55, 5], 3 => [55, 25], 4 => [5, 25], 5 => [5, 5], 6 => [25, 5], 7 => [25, 55], 8 => [5, 55]] as $orientation => [$x, $y]) {
            $tiff = 'II'.pack('vVv', 42, 8, 1).pack('vvVvv', 0x0112, 3, 1, $orientation, 0).pack('V', 0);
            $exif = "Exif\0\0".$tiff;
            $input = substr($jpeg, 0, 2)."\xff\xe1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
            $prepared = app(ImagePreparer::class)->prepare($input);
            $this->assertSame($orientation >= 5 ? 30 : 60, $prepared->width);
            $this->assertSame($orientation >= 5 ? 60 : 30, $prepared->height);
            $this->assertStringNotContainsString("Exif\0\0", $prepared->jpeg);
            $rotated = imagecreatefromstring($prepared->jpeg);
            $pixel = imagecolorat($rotated, $x, $y);
            $this->assertGreaterThan(($pixel & 255), ($pixel >> 16) & 255, 'Orientation '.$orientation);
            imagedestroy($rotated);
        }
    }

    public function test_quarantine_encrypts_generated_image_and_is_not_public(): void
    {
        Storage::fake('local');
        $image = app(ImagePreparer::class)->prepare($this->generatedPng(true));
        $key = app(EncryptedQuarantine::class)->store($image);
        $stored = Storage::disk('local')->get($key);
        $this->assertStringNotContainsString($image->jpeg, $stored);
        $this->assertSame($image->jpeg, base64_decode(Crypt::decryptString($stored), true));
        $this->get('/storage/'.$key)->assertNotFound();
    }

    public function test_quarantine_is_disabled_outside_automated_testing(): void
    {
        $image = app(ImagePreparer::class)->prepare($this->generatedPng(false));
        $this->app->instance('env', 'local');
        try {
            $this->expectException(ImagePreparationException::class);
            app(EncryptedQuarantine::class)->store($image);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }
}
