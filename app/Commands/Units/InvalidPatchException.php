<?php

namespace App\Commands\Units;

use InvalidArgumentException;

/**
 * A patch image the portal does not take ({@see PatchImage}), checked before anything is written. The messages are
 * the ones the person who uploaded it sees.
 */
class InvalidPatchException extends InvalidArgumentException
{
    public static function empty(): self
    {
        return new self('Choose an image first.');
    }

    public static function tooLarge(): self
    {
        return new self('The image is larger than 2 MB. Save it smaller and try again.');
    }

    public static function notAnImage(): self
    {
        return new self('Use a PNG, JPEG or WebP image. Other files, SVG and GIF included, are not taken.');
    }

    public static function animated(): self
    {
        return new self('Animated images are not taken. Use a still PNG, JPEG or WebP.');
    }

    public static function tooSmall(): self
    {
        return new self('The image is too small. Use one at least 16 pixels on each side.');
    }

    public static function tooManyPixels(): self
    {
        return new self('The image is too big. Use one at most 2000 pixels on each side.');
    }
}
