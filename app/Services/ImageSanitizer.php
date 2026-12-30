<?php
namespace App\Services;

use InvalidArgumentException;

/** Decodes and re-encodes pixels only, so EXIF, GPS and appended data are dropped. The original is not kept. */
class ImageSanitizer
{
    /** @return array{0: string, 1: string} [bytes, extension] */
    public function clean(string $file): array
    {
        $info = @getimagesize($file);
        if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)
            || min($info[0], $info[1]) < 250 || $info[0] * $info[1] > 16_000_000 || filesize($file) > 5 * 1024 * 1024) {
            throw new InvalidArgumentException('Use a JPG or PNG, at least 250×250, at most 16 megapixels and 5 MB.');
        }
        // Decoding and rotating a 16 MP photo needs more than PHP's default 128 MB.
        if (ini_parse_quantity(ini_get('memory_limit')) !== -1 && ini_parse_quantity(ini_get('memory_limit')) < 256 * 1024 * 1024) {
            ini_set('memory_limit', '256M');
        }
        $image = @imagecreatefromstring(file_get_contents($file));
        if (! $image) {
            throw new InvalidArgumentException('The image could not be read.');
        }
        $jpeg = $info[2] === IMAGETYPE_JPEG;
        if ($jpeg && function_exists('exif_read_data')) {
            $angle = [3 => 180, 6 => -90, 8 => 90][@exif_read_data($file)['Orientation'] ?? 0] ?? 0;
            if ($angle && ($rotated = @imagerotate($image, $angle, 0))) {
                $image = $rotated;
            }
        }
        if (! $jpeg) {
            imagealphablending($image, false);
        }
        imagesavealpha($image, true);
        ob_start();
        try {
            $ok = $jpeg ? imagejpeg($image, null, 90) : imagepng($image);
            $bytes = ob_get_clean();
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        if (! $ok || $bytes === false) {
            throw new InvalidArgumentException('The image could not be encoded.');
        }

        return [$bytes, $jpeg ? 'jpg' : 'png'];
    }
}
