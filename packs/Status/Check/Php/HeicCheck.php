<?php

namespace Pack\Status\Check\Php;

use Imagick;
use ImagickException;
use Pack\Status\Check\CheckInterface;
use Pack\Status\Check\Issue;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * HEIC decoding, for projects whose upload forms accept HEIC (the iPhone
 * camera format) and convert it with ImageMagick (pack_status.heic: true)
 *
 * It needs an ImageMagick built with HEIF support (libheif, with its HEVC
 * decoder): without it the imagick extension loads fine and every HEIC
 * upload is refused ("unable to load module .../coders/heic.la").
 *
 * Decodes a real sample rather than asking Imagick::queryFormats('HEIC'):
 * a format can be listed while its decoder is missing.
 */
final class HeicCheck implements CheckInterface
{
    /**
     * A real 16x16 HEIC image (510 bytes, base64)
     * Made with: $i = new \Imagick(); $i->newImage(16, 16, '#3a7'); $i->setImageFormat('HEIC'); base64_encode($i->getImageBlob())
     */
    private const SAMPLE =
        'AAAAHGZ0eXBoZWljAAAAAG1pZjFoZWljbWlhZgAAAaptZXRhAAAAAAAAACFoZGxyAAAAAAAAAABwaWN0AAAAAAAAAAAAAAAAAAAA'
        . 'AA5waXRtAAAAAAACAAAAEGlkYXQAAAAAABAAEAAAADhpbG9jAQAAAERAAAIAAQAAAAAAAAHOAAEAAAAAAAAAMAACAAEAAAAAAAAA'
        . 'AQAAAAAAAAAIAAAAOGlpbmYAAAAAAAIAAAAVaW5mZQIAAAEAAQAAaHZjMQAAAAAVaW5mZQIAAAAAAgAAZ3JpZAAAAADVaXBycAAA'
        . 'ALNpcGNvAAAAc2h2Y0MBA3AAAAAAAAAAAAAe8AD8/fj4AAAPAyAAAQAYQAEMAf//A3AAAAMAkAAAAwAAAwAeugJAIQABACdCAQED'
        . 'cAAAAwCQAAADAAADAB6gIIEFluqumubAgAAAAwCAAAADAIQiAAEABkQBwXPBiQAAABRpc3BlAAAAAAAAAEAAAABAAAAAFGlzcGUA'
        . 'AAAAAAAAEAAAABAAAAAQcGl4aQAAAAADCAgIAAAAGmlwbWEAAAAAAAAAAgABAoECAAICA4QAAAAaaXJlZgAAAAAAAAAOZGltZwAC'
        . 'AAEAAQAAADhtZGF0AAAALCgBrxMhXmNA9Sci9kqn+Rkf8ddlhZ3K6MFb8vrA9mSbwPOqkZ6Ah2mnMBV4';

    public function __construct(
        #[Autowire(param: 'pack_status.heic')]
        private bool $enabled,
    ) {
    }

    public static function getGroup(): string
    {
        return 'php';
    }

    public function run(): array
    {
        if (!$this->enabled) {
            return [];
        }

        if (!\extension_loaded('imagick')) {
            return ['extension imagick not loaded, HEIC uploads cannot be converted'];
        }

        try {
            (new Imagick())->readImageBlob(base64_decode(self::SAMPLE));
        } catch (ImagickException $e) {
            return [new Issue('ImageMagick cannot read HEIC images, every HEIC upload is refused', $e)];
        }

        return [];
    }
}
