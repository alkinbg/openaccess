<?php

declare(strict_types=1);

namespace App\Service\Community;

use App\DTO\Community\SanitizedPhoto;
use finfo;
use GdImage;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class PhotoSanitizer
{
    public const int MAX_UPLOAD = 8_388_608;
    public const int MAX_STORED = 2_097_152;
    private const int MAX_PIXELS = 12_000_000;
    private const int MAX_SIDE = 1600;

    public function sanitize(UploadedFile $upload): SanitizedPhoto
    {
        if (!$upload->isValid() || $upload->getSize() <= 0 || $upload->getSize() > self::MAX_UPLOAD) {
            throw new InvalidArgumentException('community.error.photo');
        }
        $bytes = file_get_contents($upload->getPathname(), false, null, 0, self::MAX_UPLOAD + 1);
        if ($bytes === false || strlen($bytes) > self::MAX_UPLOAD) {
            throw new InvalidArgumentException('community.error.photo');
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $size = @getimagesizefromstring($bytes);
        if (!in_array($mime, ['image/jpeg', 'image/png'], true) || !$size || ($size['mime'] ?? null) !== $mime
            || $size[0] < 1 || $size[1] < 1 || $size[0] > 6000 || $size[1] > 6000
            || $size[0] * $size[1] > self::MAX_PIXELS) {
            throw new InvalidArgumentException('community.error.photo');
        }
        $source = @imagecreatefromstring($bytes);
        if (!$source instanceof GdImage) {
            throw new InvalidArgumentException('community.error.photo');
        }
        $ratio = min(1.0, self::MAX_SIDE / max($size[0], $size[1]));
        $width = max(1, (int) floor($size[0] * $ratio));
        $height = max(1, (int) floor($size[1] * $ratio));
        $canvas = imagecreatetruecolor($width, $height);
        if (!$canvas instanceof GdImage) {
            throw new InvalidArgumentException('community.error.photo');
        }
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        if (!imagecopyresampled($canvas, $source, 0, 0, 0, 0, $width, $height, $size[0], $size[1])) {
            throw new InvalidArgumentException('community.error.photo');
        }

        return $this->encode($canvas);
    }

    /** @return list<array{int,int,int,int}> */
    public function parseMasks(string $raw, SanitizedPhoto $photo): array
    {
        if (strlen($raw) > 1024) {
            throw new InvalidArgumentException('community.error.masks');
        }
        if (trim($raw) === '') {
            return [];
        }
        $lines = preg_split('/\R/', trim($raw));
        if (count($lines) > 10) {
            throw new InvalidArgumentException('community.error.masks');
        }
        $masks = [];
        foreach ($lines as $line) {
            if (!preg_match('/\A([0-9]{1,4}),([0-9]{1,4}),([0-9]{1,4}),([0-9]{1,4})\z/D', trim($line), $match)) {
                throw new InvalidArgumentException('community.error.masks');
            }
            [$x, $y, $width, $height] = array_map('intval', array_slice($match, 1));
            if ($width === 0 || $height === 0 || $x + $width > $photo->width || $y + $height > $photo->height) {
                throw new InvalidArgumentException('community.error.masks');
            }
            $masks[] = [$x, $y, $width, $height];
        }

        return $masks;
    }

    /** @param list<array{int,int,int,int}> $masks */
    public function redact(SanitizedPhoto $photo, array $masks): SanitizedPhoto
    {
        $image = @imagecreatefromstring($photo->content);
        if (!$image instanceof GdImage || imagesx($image) !== $photo->width || imagesy($image) !== $photo->height) {
            throw new InvalidArgumentException('community.error.photo');
        }
        $black = imagecolorallocate($image, 0, 0, 0);
        foreach ($masks as [$x, $y, $width, $height]) {
            if ($x < 0 || $y < 0 || $width <= 0 || $height <= 0 || $x + $width > $photo->width || $y + $height > $photo->height) {
                throw new InvalidArgumentException('community.error.masks');
            }
            // Opaque masks, padded by 8 px, are safer than a weak blur.
            imagefilledrectangle($image, max(0, $x - 8), max(0, $y - 8),
                min($photo->width - 1, $x + $width + 7), min($photo->height - 1, $y + $height + 7), $black);
        }

        return $this->encode($image);
    }

    private function encode(GdImage $image): SanitizedPhoto
    {
        ob_start();
        try {
            $ok = imagejpeg($image, null, 85);
            $bytes = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        if (!$ok || !is_string($bytes) || $bytes === '' || strlen($bytes) > self::MAX_STORED) {
            throw new InvalidArgumentException('community.error.photo');
        }

        return new SanitizedPhoto($bytes, imagesx($image), imagesy($image));
    }
}
