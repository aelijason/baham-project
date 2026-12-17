<?php

namespace App\Modules\Verification\Images;

use App\Modules\Verification\SyntheticPreview;

class ImagePrototypeGuard
{
    public static function enabled(): bool
    {
        return app()->environment('testing') || (app()->environment('local')
            && config('image_prototype.local_preview') && SyntheticPreview::enabled());
    }

    public static function sample(): string
    {
        if (! extension_loaded('gd')) {
            abort(503);
        }
        $canvas = imagecreatetruecolor(320, 200);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 245, 248, 243));
        imagestring($canvas, 5, 30, 85, 'GENERATED TEST ONLY', imagecolorallocate($canvas, 20, 60, 45));
        ob_start();
        imagepng($canvas);
        $bytes = ob_get_clean();
        imagedestroy($canvas);

        return $bytes;
    }
}
