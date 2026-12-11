<?php

declare(strict_types=1);

namespace PremblyKyc\Tests\Unit\Input;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PremblyKyc\Exception\InvalidInput;
use PremblyKyc\Input\RequestContext;

final class RequestContextTest extends TestCase
{
    public function test_metadata_carries_the_check_id_and_app_tag(): void
    {
        $context = new RequestContext('01JDX7Q8M5ZK3', ['flow' => 'onboarding', 'retry' => false, 'step' => 2]);

        $this->assertSame(
            ['flow' => 'onboarding', 'retry' => false, 'step' => 2, 'check_id' => '01JDX7Q8M5ZK3', 'app' => 'example-app'],
            $context->toMetadata('example-app'),
        );
    }

    public function test_the_callers_entries_never_override_the_check_id_or_app(): void
    {
        $context = new RequestContext('check-1', ['check_id' => 'spoofed', 'app' => 'other-app']);

        $this->assertSame(['check_id' => 'check-1', 'app' => 'example-app'], $context->toMetadata('example-app'));
    }

    public function test_an_empty_context_sends_no_metadata(): void
    {
        $this->assertSame([], (new RequestContext)->toMetadata(null));
        $this->assertSame([], (new RequestContext)->toMetadata(''));
    }

    /** @return array<string, array{?string, array<string, string|int|bool>}> */
    public static function unsafe(): array
    {
        return [
            'check id with a space' => ['a b', []],
            'check id with an @' => ['user@example.com', []],
            'empty check id' => ['', []],
            'check id too long' => [str_repeat('a', 101), []],
            'metadata key with a space' => [null, ['full name' => 'x']],
            'metadata value too long' => [null, ['note' => str_repeat('x', 101)]],
            'too many entries' => [null, array_fill_keys(array_map(static fn (int $i): string => "k{$i}", range(1, 11)), 1)],
        ];
    }

    /** @param  array<string, string|int|bool>  $metadata */
    #[DataProvider('unsafe')]
    public function test_unsafe_identifiers_are_refused(?string $checkId, array $metadata): void
    {
        $this->expectException(InvalidInput::class);
        new RequestContext($checkId, $metadata);
    }
}
