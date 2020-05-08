<?php

namespace App\Services;

use Storage;

class ImageService
{
    public static function url($key)
    {
        return Storage::disk('qiniu')->getDriver()->downloadUrl($key);
    }

    public static function square($key, $width=200)
    {
        if (!$key) {
            return '';
        }

        $suffix = "?imageView2/2/w/{$width}/h/{$width}";
        return self::url($key) . $suffix;
    }
}
