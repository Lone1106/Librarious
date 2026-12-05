<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Libraries\BookData;
use App\Libraries\CoverUpload;
use App\Libraries\ImageCompressor;
use App\Libraries\Logo;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Uploaded covers and logos are compressed into small, upright WebP images (ImageCompressor) – covers opaque, logos
 * with their transparency.
 *
 * @internal
 */
final class ImageUploadTest extends CIUnitTestCase
{
    /** @var list<string> */
    private array $cleanup = [];

    protected function tearDown(): void
    {
        foreach ($this->cleanup as $path) {
            @unlink($path);
        }
        parent::tearDown();
    }

    public function testLargeTransparentPngBecomesSmallOpaqueImage(): void
    {
        $img = imagecreatetruecolor(1200, 2000);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127)); // fully transparent
        $src = $this->tempFile('.png');
        imagepng($img, $src);

        [$w, $h, $type, $pixel] = $this->storeAndInspect($src, 'image/png');

        $this->assertSame(ImageCompressor::outputType(true)[0], $type);
        $this->assertSame([540, 900], [$w, $h]); // fits 600 × 900, ratio kept
        $this->assertGreaterThan(240, $pixel['red']); // transparent → white, not black
    }

    public function testPhoneFotoIsTurnedUprightBeforeTheLimitsApply(): void
    {
        // Landscape pixels with EXIF orientation 6 ("turn 90° clockwise") – how phones store portrait photos
        $img = imagecreatetruecolor(1200, 800);
        imagefill($img, 0, 0, imagecolorallocate($img, 200, 30, 30));
        ob_start();
        imagejpeg($img, null, 90);
        $src = $this->tempFile('.jpg');
        file_put_contents($src, self::withOrientation((string) ob_get_clean(), 6));
        $this->assertSame(6, @exif_read_data($src)['Orientation'] ?? null, 'fixture needs the EXIF tag');

        [$w, $h] = $this->storeAndInspect($src, 'image/jpeg');

        $this->assertSame([600, 900], [$w, $h]); // upright 800 × 1200, scaled to fit – not distorted
    }

    public function testSmallImageIsNotEnlarged(): void
    {
        $src = $this->tempFile('.gif');
        imagegif(imagecreatetruecolor(150, 220), $src);

        [$w, $h] = $this->storeAndInspect($src, 'image/gif');

        $this->assertSame([150, 220], [$w, $h]);
    }

    public function testLogoKeepsItsTransparency(): void
    {
        foreach (['png', 'gif'] as $format) { // GIF: CodeIgniter's resize drops its transparency unless converted first
            $img = imagecreatetruecolor(1000, 1000);
            imagesavealpha($img, true);
            imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
            imagefilledrectangle($img, 400, 400, 600, 600, imagecolorallocate($img, 200, 30, 30));
            $src = $this->tempFile('.' . $format);
            if ($format === 'gif') {
                imagecolortransparent($img, imagecolorallocatealpha($img, 0, 0, 0, 127));
                imagetruecolortopalette($img, false, 255);
                imagegif($img, $src);
            } else {
                imagepng($img, $src);
            }

            $name = Logo::store(new UploadedFile($src, 'logo.' . $format, 'image/' . $format, filesize($src), UPLOAD_ERR_OK));
            $this->assertNotNull($name, $format);
            $path            = Logo::DIR . DIRECTORY_SEPARATOR . $name;
            $this->cleanup[] = $path;
            $this->assertStringEndsWith('.' . ImageCompressor::outputType(false)[1], $name);
            [$w, $h]         = getimagesize($path);
            $this->assertSame([Logo::MAX_SIZE, Logo::MAX_SIZE], [$w, $h], $format);
            $out = imagecreatefromstring((string) file_get_contents($path));
            $this->assertSame(127, imagecolorsforindex($out, imagecolorat($out, 5, 5))['alpha'], "{$format}: corner stays transparent");
            $this->assertSame(0, imagecolorsforindex($out, imagecolorat($out, 256, 256))['alpha'], "{$format}: centre stays opaque");
        }
    }

    public function testNoFileMeansNoRules(): void
    {
        $this->assertSame([], CoverUpload::rules(null));
        $this->assertSame([], CoverUpload::rules(new UploadedFile('', '', null, 0, UPLOAD_ERR_NO_FILE)));
        $this->assertMatchesRegularExpression('/^\d+ (MB|KB)$/', CoverUpload::maxLabel());
    }

    /** @return array{int, int, int, array<string, int>} width, height, type, colour of the top-left pixel */
    private function storeAndInspect(string $src, string $mime): array
    {
        $name = CoverUpload::store(new UploadedFile($src, basename($src), $mime, filesize($src), UPLOAD_ERR_OK));
        $this->assertNotNull($name);
        $this->assertMatchesRegularExpression('/^cover-[0-9a-f]{16}\.' . ImageCompressor::outputType(true)[1] . '$/', $name);
        $path            = BookData::COVER_DIR . DIRECTORY_SEPARATOR . $name;
        $this->cleanup[] = $path;
        [$w, $h, $type]  = getimagesize($path);
        $img             = $type === IMAGETYPE_WEBP ? imagecreatefromwebp($path) : imagecreatefromjpeg($path);

        return [$w, $h, $type, imagecolorsforindex($img, imagecolorat($img, 0, 0))];
    }

    private function tempFile(string $ext): string
    {
        $path            = tempnam(sys_get_temp_dir(), 'cover') . $ext;
        $this->cleanup[] = $path;

        return $path;
    }

    /** Insert a minimal EXIF block (only the Orientation tag) right after the JPEG's start marker. */
    private static function withOrientation(string $jpeg, int $orientation): string
    {
        $tiff = "MM\x00\x2A\x00\x00\x00\x08"                  // big-endian TIFF header, first IFD at offset 8
              . "\x00\x01"                                    // one entry
              . "\x01\x12\x00\x03\x00\x00\x00\x01" . pack('n', $orientation) . "\x00\x00" // Orientation, SHORT
              . "\x00\x00\x00\x00";                           // no next IFD
        $app1 = "Exif\x00\x00" . $tiff;

        return substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1 . substr($jpeg, 2);
    }
}
