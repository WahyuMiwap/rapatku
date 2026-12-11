<?php

namespace App\Services;

/**
 * Membuat salinan pratinjau tanda tangan dengan watermark diagonal sedang.
 *
 * File tanda tangan asli tidak diubah, sehingga ekspor resmi tetap bersih.
 * Watermark hanya dibakar ke gambar yang dikirim ke browser admin.
 */
final class SignatureWatermark
{
    /**
     * Alpha GD: 0 = pekat, 127 = transparan.
     * Nilai 98 setara opasitas sekitar 23% (watermark sedang).
     */
    private const WATERMARK_ALPHA = 98;

    private const MAX_WIDTH = 1200;

    private const MAX_HEIGHT = 600;

    public function render(string $rawImage, string $primaryText, string $secondaryText): ?string
    {
        if (! extension_loaded('gd')) {
            return null;
        }

        $source = @imagecreatefromstring($rawImage);
        if ($source === false) {
            return null;
        }

        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        if ($sourceWidth < 1 || $sourceHeight < 1) {
            return null;
        }

        $scale = min(
            1,
            self::MAX_WIDTH / $sourceWidth,
            self::MAX_HEIGHT / $sourceHeight
        );
        $width = max(1, (int) round($sourceWidth * $scale));
        $height = max(1, (int) round($sourceHeight * $scale));

        $canvas = imagecreatetruecolor($width, $height);
        if ($canvas === false) {
            return null;
        }

        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefilledrectangle($canvas, 0, 0, $width, $height, $white);
        imagealphablending($canvas, true);
        imagecopyresampled(
            $canvas,
            $source,
            0,
            0,
            0,
            0,
            $width,
            $height,
            $sourceWidth,
            $sourceHeight
        );

        $this->drawWatermark($canvas, $width, $height, $primaryText, $secondaryText);

        ob_start();
        $encoded = imagepng($canvas, null, 6);
        $png = ob_get_clean();

        return $encoded && is_string($png) && $png !== '' ? $png : null;
    }

    private function drawWatermark(
        \GdImage $canvas,
        int $width,
        int $height,
        string $primaryText,
        string $secondaryText
    ): void {
        $font = $this->fontPath();
        $navy = imagecolorallocatealpha($canvas, 15, 47, 91, self::WATERMARK_ALPHA);
        $red = imagecolorallocatealpha($canvas, 174, 32, 49, self::WATERMARK_ALPHA);

        if ($navy === false || $red === false) {
            return;
        }

        if ($font !== null) {
            $fontSize = max(13, min(24, (int) round($width / 34)));
            $lineGap = (int) round($fontSize * 3.4);
            $row = 0;

            for ($y = -$height; $y <= $height * 2; $y += $lineGap, $row++) {
                $text = $row % 2 === 0 ? $primaryText : $secondaryText;
                $color = $row % 2 === 0 ? $navy : $red;
                $box = imagettfbbox($fontSize, 24, $font, $text);
                $textWidth = $box === false
                    ? (int) round($width * 0.8)
                    : max(1, abs($box[2] - $box[0]));
                $offset = ($row % 2) * (int) round($textWidth * 0.35);

                for ($x = -$width - $offset; $x <= $width; $x += $textWidth + 70) {
                    imagettftext($canvas, $fontSize, 24, $x, $y, $color, $font, $text);
                }
            }

            return;
        }

        // Fallback bila font TrueType tidak ditemukan: teks bawaan GD
        // dibuat sebagai tile transparan, diputar, lalu diulang.
        $this->drawBuiltInWatermark($canvas, $width, $height, $primaryText);
    }

    private function drawBuiltInWatermark(
        \GdImage $canvas,
        int $width,
        int $height,
        string $text
    ): void {
        $tileWidth = max(220, strlen($text) * 9 + 24);
        $tileHeight = 28;
        $tile = imagecreatetruecolor($tileWidth, $tileHeight);
        if ($tile === false) {
            return;
        }

        imagealphablending($tile, false);
        imagesavealpha($tile, true);
        $transparent = imagecolorallocatealpha($tile, 255, 255, 255, 127);
        imagefilledrectangle($tile, 0, 0, $tileWidth, $tileHeight, $transparent);
        imagealphablending($tile, true);

        $navy = imagecolorallocate($tile, 15, 47, 91);
        if ($navy !== false) {
            imagestring($tile, 5, 8, 6, $text, $navy);
        }

        $rotated = imagerotate($tile, 24, $transparent);
        if ($rotated === false) {
            return;
        }

        $rotatedWidth = imagesx($rotated);
        $rotatedHeight = imagesy($rotated);
        for ($y = -$rotatedHeight; $y <= $height; $y += 92) {
            for ($x = -$rotatedWidth; $x <= $width; $x += $rotatedWidth + 36) {
                imagecopymerge(
                    $canvas,
                    $rotated,
                    $x,
                    $y,
                    0,
                    0,
                    $rotatedWidth,
                    $rotatedHeight,
                    23
                );
            }
        }
    }

    private function fontPath(): ?string
    {
        $candidates = [
            resource_path('fonts/DejaVuSans-Bold.ttf'),
            '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
            'C:\\Windows\\Fonts\\arialbd.ttf',
            'C:\\Windows\\Fonts\\arial.ttf',
            '/System/Library/Fonts/Supplemental/Arial Bold.ttf',
            '/System/Library/Fonts/Supplemental/Arial.ttf',
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
