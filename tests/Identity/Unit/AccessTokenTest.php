<?php

declare(strict_types=1);

namespace AzureOss\Tests\Identity\Unit;

use AzureOss\Identity\AccessToken;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class AccessTokenTest extends TestCase
{
    #[Test]
    public function from_token_response_accepts_expires_in(): void
    {
        $token = AccessToken::fromTokenResponse(json_encode([
            'access_token' => 'token',
            'expires_in' => 3600,
            'token_type' => 'Bearer',
        ], JSON_THROW_ON_ERROR));

        self::assertSame('token', $token->token);
        self::assertSame('Bearer', $token->tokenType);
        self::assertGreaterThan((new \DateTimeImmutable)->getTimestamp(), $token->expiresOn->getTimestamp());
    }

    /**
     * The token lifetime is stretched to end one hour after the next DST change
     * of the given timezone. Europe/Paris and Australia/Sydney change in opposite
     * directions, so on any date at least one case crosses a change where clocks
     * go back, which is the direction that made tokens look valid for too long.
     */
    #[Test]
    #[DataProvider('provideTimezonesWithDstTransitions')]
    public function from_token_response_expires_in_is_not_shifted_by_dst_transitions(string $timezone): void
    {
        $defaultTimezone = date_default_timezone_get();
        date_default_timezone_set($timezone);

        try {
            $now = time();
            $transitions = (new \DateTimeZone($timezone))->getTransitions($now, $now + 366 * 86400);

            if (! isset($transitions[1])) {
                self::markTestSkipped("{$timezone} has no DST transition in the next year.");
            }

            $expiresIn = $transitions[1]['ts'] - $now + 3600;

            $token = AccessToken::fromTokenResponse(json_encode([
                'access_token' => 'token',
                'expires_in' => $expiresIn,
                'token_type' => 'Bearer',
            ], JSON_THROW_ON_ERROR));

            self::assertEqualsWithDelta($now + $expiresIn, $token->expiresOn->getTimestamp(), 1);
        } finally {
            date_default_timezone_set($defaultTimezone);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideTimezonesWithDstTransitions(): iterable
    {
        yield 'northern hemisphere' => ['Europe/Paris'];
        yield 'southern hemisphere' => ['Australia/Sydney'];
    }

    #[Test]
    public function from_token_response_accepts_expires_on_epoch(): void
    {
        $token = AccessToken::fromTokenResponse(json_encode([
            'access_token' => 'token',
            'expires_on' => '1700000000',
            'token_type' => 'Bearer',
        ], JSON_THROW_ON_ERROR));

        self::assertSame(1700000000, $token->expiresOn->getTimestamp());
    }

    #[Test]
    public function from_token_response_accepts_expires_on_datetime_string(): void
    {
        $token = AccessToken::fromTokenResponse(json_encode([
            'access_token' => 'token',
            'expires_on' => '2026-06-30T12:34:56+00:00',
            'token_type' => 'Bearer',
        ], JSON_THROW_ON_ERROR));

        self::assertSame('2026-06-30T12:34:56+00:00', $token->expiresOn->format(DATE_ATOM));
    }

    #[Test]
    public function from_token_response_throws_when_access_token_is_missing(): void
    {
        $this->expectException(\RuntimeException::class);

        AccessToken::fromTokenResponse(json_encode([
            'expires_in' => 3600,
            'token_type' => 'Bearer',
        ], JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function from_token_response_throws_when_expiration_is_missing(): void
    {
        $this->expectException(\RuntimeException::class);

        AccessToken::fromTokenResponse(json_encode([
            'access_token' => 'token',
            'token_type' => 'Bearer',
        ], JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function from_token_response_throws_when_expires_on_is_empty(): void
    {
        $this->expectException(\RuntimeException::class);

        AccessToken::fromTokenResponse(json_encode([
            'access_token' => 'token',
            'expires_on' => '',
            'token_type' => 'Bearer',
        ], JSON_THROW_ON_ERROR));
    }
}
