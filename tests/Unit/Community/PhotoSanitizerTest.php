<?php

declare(strict_types=1);

namespace App\Tests\Unit\Community;

use App\Service\Community\PhotoSanitizer;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class PhotoSanitizerTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        $this->path = tempnam(sys_get_temp_dir(), 'oa-photo-');
    }

    protected function tearDown(): void
    {
        unlink($this->path);
    }

    public function testReencodingDiscardsMetadataAndOpaqueMasksReplacePixels(): void
    {
        $image = imagecreatetruecolor(100, 100);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imagefilledrectangle($image, 30, 30, 69, 69, imagecolorallocate($image, 255, 0, 0));
        ob_start();
        imagejpeg($image, null, 95);
        $raw = ob_get_clean();
        $metadata = "Exif\0\0SYNTHETIC-PRIVATE-METADATA";
        file_put_contents($this->path, substr($raw, 0, 2)."\xff\xe1".pack('n', strlen($metadata) + 2).$metadata.substr($raw, 2).'TRAILING-PRIVATE-MARKER');

        $service = new PhotoSanitizer();
        $photo = $service->sanitize(new UploadedFile($this->path, 'untrusted-name.jpg', 'image/jpeg', test: true));
        self::assertSame(100, $photo->width);
        self::assertSame(100, $photo->height);
        self::assertStringNotContainsString('SYNTHETIC-PRIVATE-METADATA', $photo->content);
        self::assertStringNotContainsString('TRAILING-PRIVATE-MARKER', $photo->content);

        $redacted = $service->redact($photo, $service->parseMasks('30,30,40,40', $photo));
        self::assertNotSame($photo->sha256, $redacted->sha256);
        $pixels = imagecreatefromstring($redacted->content);
        self::assertLessThan(0x101010, imagecolorat($pixels, 50, 50) & 0xffffff);
        self::assertGreaterThan(0xeeeeee, imagecolorat($pixels, 5, 5) & 0xffffff);
    }

    public function testDisguisedSvgIsRejected(): void
    {
        file_put_contents($this->path, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->expectException(InvalidArgumentException::class);
        (new PhotoSanitizer())->sanitize(new UploadedFile($this->path, 'pretend.png', 'image/png', test: true));
    }

    public function testExcessiveDimensionsAreRejected(): void
    {
        imagepng(imagecreatetruecolor(6001, 1), $this->path);
        $this->expectException(InvalidArgumentException::class);
        (new PhotoSanitizer())->sanitize(new UploadedFile($this->path, 'wide.png', 'image/png', test: true));
    }

    public function testOutOfBoundsMaskIsRejected(): void
    {
        imagepng(imagecreatetruecolor(100, 100), $this->path);
        $service = new PhotoSanitizer();
        $photo = $service->sanitize(new UploadedFile($this->path, 'image.png', 'image/png', test: true));
        $this->expectException(InvalidArgumentException::class);
        $service->parseMasks('90,90,20,20', $photo);
    }
}
