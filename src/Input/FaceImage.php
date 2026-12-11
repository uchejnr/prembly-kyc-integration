<?php

declare(strict_types=1);

namespace PremblyKyc\Input;

use PremblyKyc\Exception\InvalidInput;
use SensitiveParameter;

/** JPEG or PNG only, the formats Prembly accepts, detected from the file signature. */
final class FaceImage
{
    private const string JPEG_SIGNATURE = "\xFF\xD8\xFF";

    private const string PNG_SIGNATURE = "\x89PNG\r\n\x1A\n";

    private function __construct(
        #[SensitiveParameter] private readonly string $bytes,
        public readonly string $mimeType,
    ) {}

    public static function fromBytes(#[SensitiveParameter] string $bytes, int $maxBytes): self
    {
        if ($maxBytes < 1) {
            throw new InvalidInput('The image size limit must be positive.');
        }
        if ($bytes === '') {
            throw new InvalidInput('The face image is empty.');
        }
        if (strlen($bytes) > $maxBytes) {
            throw new InvalidInput('The face image is too large.');
        }
        $mime = match (true) {
            str_starts_with($bytes, self::JPEG_SIGNATURE) => 'image/jpeg',
            str_starts_with($bytes, self::PNG_SIGNATURE) => 'image/png',
            default => throw new InvalidInput('The face image must be a JPEG or PNG.'),
        };

        return new self($bytes, $mime);
    }

    public function dataUri(): string
    {
        return "data:{$this->mimeType};base64,".base64_encode($this->bytes);
    }

    public function size(): int
    {
        return strlen($this->bytes);
    }

    /** @return array{mime: string, bytes: int} */
    public function __debugInfo(): array
    {
        return ['mime' => $this->mimeType, 'bytes' => $this->size()];
    }

    /** @return array<never, never> */
    public function __serialize(): array
    {
        throw new InvalidInput('Face images cannot be serialised.');
    }
}
