<?php
namespace Tests\Feature;

use App\Services\ImageSanitizer;
use Tests\TestCase;

class ImageSanitizerTest extends TestCase
{
    public function test_metadata_is_removed(): void
    {
        ob_start();
        imagejpeg(imagecreatetruecolor(300, 300));
        $jpeg = ob_get_clean();
        $exif = "Exif\0\0SECRET-GPS";
        $file = tempnam(sys_get_temp_dir(), 'img');
        file_put_contents($file, substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2));
        $this->assertStringContainsString('SECRET-GPS', file_get_contents($file));

        [$clean] = (new ImageSanitizer)->clean($file);
        unlink($file);

        $this->assertStringNotContainsString('SECRET-GPS', $clean);
    }
}
