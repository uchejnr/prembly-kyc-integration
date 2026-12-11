<?php

declare(strict_types=1);

namespace PremblyKyc\Tests\Unit\Input;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PremblyKyc\Exception\InvalidInput;
use PremblyKyc\Input\FaceImage;

final class FaceImageTest extends TestCase
{
    private const string JPEG = "\xFF\xD8\xFF\xE0jpeg-body";

    private const string PNG = "\x89PNG\r\n\x1A\npng-body";

    public function test_jpeg_and_png_are_recognised_by_their_signature(): void
    {
        $jpeg = FaceImage::fromBytes(self::JPEG, 1024);
        $png = FaceImage::fromBytes(self::PNG, 1024);

        $this->assertSame('image/jpeg', $jpeg->mimeType);
        $this->assertSame('data:image/jpeg;base64,'.base64_encode(self::JPEG), $jpeg->dataUri());
        $this->assertSame('image/png', $png->mimeType);
        $this->assertSame('data:image/png;base64,'.base64_encode(self::PNG), $png->dataUri());
        $this->assertSame(strlen(self::PNG), $png->size());
    }

    /** @return array<string, array{string}> */
    public static function notJpegOrPng(): array
    {
        return [
            'GIF' => ['GIF89a....'],
            'WebP' => ['RIFF....WEBPVP8 '],
            'HEIC' => ["\x00\x00\x00\x18ftypheic"],
            'base64 text' => [base64_encode(self::JPEG)],
            'data URI text' => ['data:image/jpeg;base64,'.base64_encode(self::JPEG)],
            'truncated JPEG signature' => ["\xFF\xD8"],
            'PDF' => ['%PDF-1.7'],
        ];
    }

    #[DataProvider('notJpegOrPng')]
    public function test_other_content_is_refused(string $bytes): void
    {
        $this->expectExceptionObject(new InvalidInput('The face image must be a JPEG or PNG.'));
        FaceImage::fromBytes($bytes, 1024);
    }

    public function test_an_empty_image_is_refused(): void
    {
        $this->expectExceptionObject(new InvalidInput('The face image is empty.'));
        FaceImage::fromBytes('', 1024);
    }

    public function test_the_size_limit_is_inclusive_and_checked_before_encoding(): void
    {
        $this->assertSame(strlen(self::JPEG), FaceImage::fromBytes(self::JPEG, strlen(self::JPEG))->size());

        $this->expectExceptionObject(new InvalidInput('The face image is too large.'));
        FaceImage::fromBytes(self::JPEG, strlen(self::JPEG) - 1);
    }

    public function test_the_limit_must_be_positive(): void
    {
        $this->expectException(InvalidInput::class);
        FaceImage::fromBytes(self::JPEG, 0);
    }

    public function test_the_bytes_are_hidden_from_debug_output_and_serialisation(): void
    {
        $image = FaceImage::fromBytes(self::JPEG, 1024);

        $this->assertSame(['mime' => 'image/jpeg', 'bytes' => strlen(self::JPEG)], $image->__debugInfo());
        $this->assertStringNotContainsString('jpeg-body', print_r($image, true));

        $this->expectException(InvalidInput::class);
        serialize($image);
    }
}
