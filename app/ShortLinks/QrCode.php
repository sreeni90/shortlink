<?php

namespace App\ShortLinks;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * QR codes for the printed address. They encode the alias address only, so
 * a later change of destination never invalidates printed material.
 */
class QrCode
{
    private const QUIET_ZONE = 4;

    public static function svg(string $text, int $size = 512): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle($size, self::QUIET_ZONE), new SvgImageBackEnd));

        return $writer->writeString($text, 'UTF-8', ErrorCorrectionLevel::M());
    }

    public static function canRenderPng(): bool
    {
        return function_exists('imagecreate') && function_exists('imagepng');
    }

    /** A PNG drawn from the QR matrix with GD, so no Imagick extension is needed. */
    public static function png(string $text, int $moduleSize = 16): string
    {
        $matrix = Encoder::encode($text, ErrorCorrectionLevel::M(), 'UTF-8')->getMatrix();
        $modules = $matrix->getWidth();
        $pixels = ($modules + 2 * self::QUIET_ZONE) * $moduleSize;

        $image = imagecreate($pixels, $pixels);
        imagecolorallocate($image, 255, 255, 255);
        $black = imagecolorallocate($image, 0, 0, 0);

        for ($y = 0; $y < $modules; $y++) {
            for ($x = 0; $x < $modules; $x++) {
                if ($matrix->get($x, $y) === 1) {
                    $left = ($x + self::QUIET_ZONE) * $moduleSize;
                    $top = ($y + self::QUIET_ZONE) * $moduleSize;
                    imagefilledrectangle($image, $left, $top, $left + $moduleSize - 1, $top + $moduleSize - 1, $black);
                }
            }
        }

        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        imagedestroy($image);

        return $png;
    }
}
