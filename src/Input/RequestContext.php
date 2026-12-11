<?php

declare(strict_types=1);

namespace PremblyKyc\Input;

use PremblyKyc\Exception\InvalidInput;

/**
 * The caller's identifiers for one logical verification, so every HTTP
 * attempt it makes can be tied back to it (retries included). `checkId` is
 * the caller's own reference (for example a ULID). Both it and `metadata`
 * are sent to Prembly as `metadata` and echoed back, so they must NEVER hold
 * personal data: no names, numbers, phone numbers or emails.
 */
final readonly class RequestContext
{
    private const int MAX_ENTRIES = 10;

    private const int MAX_LENGTH = 100;

    /**
     * @param  array<string, string|int|bool>  $metadata
     */
    public function __construct(
        public ?string $checkId = null,
        public array $metadata = [],
    ) {
        if ($checkId !== null && ! self::isSafeText($checkId)) {
            throw new InvalidInput('The check id must be 1-100 letters, digits, dashes, dots or underscores.');
        }
        if (count($metadata) > self::MAX_ENTRIES) {
            throw new InvalidInput('At most 10 metadata entries may be sent.');
        }
        foreach ($metadata as $key => $value) {
            if (! self::isSafeText($key) || (is_string($value) && mb_strlen($value) > self::MAX_LENGTH)) {
                throw new InvalidInput('Metadata keys must be short identifiers and values at most 100 characters.');
            }
        }
    }

    /**
     * What is sent as Prembly's `metadata`: the caller's entries, the check
     * id and the application tag (the caller's entries never override them).
     *
     * @return array<string, string|int|bool>
     */
    public function toMetadata(?string $appTag): array
    {
        $metadata = $this->metadata;
        if ($this->checkId !== null) {
            $metadata['check_id'] = $this->checkId;
        }
        if ($appTag !== null && $appTag !== '') {
            $metadata['app'] = $appTag;
        }

        return $metadata;
    }

    private static function isSafeText(string $value): bool
    {
        return preg_match('/\A[A-Za-z0-9_.\-]{1,100}\z/', $value) === 1;
    }
}
