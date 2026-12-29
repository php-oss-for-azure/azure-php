<?php

declare(strict_types=1);

namespace AzureOss\Tests\Storage\Blob\Unit;

use AzureOss\Storage\Blob\Exceptions\DeserializationException;
use AzureOss\Storage\Blob\Models\UserDelegationKey;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class UserDelegationKeyTest extends TestCase
{
    #[Test]
    public function it_reads_the_key_from_the_service_response(): void
    {
        $key = UserDelegationKey::fromXml(new \SimpleXMLElement(<<<'XML'
            <?xml version="1.0" encoding="utf-8"?>
            <UserDelegationKey>
                <SignedOid>11111111-1111-1111-1111-111111111111</SignedOid>
                <SignedTid>22222222-2222-2222-2222-222222222222</SignedTid>
                <SignedStart>2026-11-27T10:00:00Z</SignedStart>
                <SignedExpiry>2026-11-27T11:00:00Z</SignedExpiry>
                <SignedService>b</SignedService>
                <SignedVersion>2026-06-06</SignedVersion>
                <Value>a2V5</Value>
            </UserDelegationKey>
            XML));

        self::assertSame('11111111-1111-1111-1111-111111111111', $key->signedObjectId);
        self::assertSame('22222222-2222-2222-2222-222222222222', $key->signedTenantId);
        self::assertSame('2026-11-27T10:00:00+00:00', $key->signedStartsOn->format(DATE_ATOM));
        self::assertSame('2026-11-27T11:00:00+00:00', $key->signedExpiresOn->format(DATE_ATOM));
        self::assertSame('b', $key->signedService);
        self::assertSame('2026-06-06', $key->signedVersion);
        self::assertSame('a2V5', $key->value);
        self::assertNull($key->signedDelegatedUserTenantId);
    }

    #[Test]
    public function it_reads_the_delegated_user_tenant(): void
    {
        $key = UserDelegationKey::fromXml(new \SimpleXMLElement(
            '<UserDelegationKey><SignedStart>2026-11-27T10:00:00Z</SignedStart><SignedExpiry>2026-11-27T11:00:00Z</SignedExpiry><SignedDelegatedUserTid>33333333-3333-3333-3333-333333333333</SignedDelegatedUserTid><Value>a2V5</Value></UserDelegationKey>',
        ));

        self::assertSame('33333333-3333-3333-3333-333333333333', $key->signedDelegatedUserTenantId);
    }

    #[Test]
    public function it_rejects_a_malformed_date(): void
    {
        $this->expectException(DeserializationException::class);
        $this->expectExceptionMessage('malformed date');

        UserDelegationKey::fromXml(new \SimpleXMLElement(
            '<UserDelegationKey><SignedStart>not a date</SignedStart><SignedExpiry>2026-11-27T11:00:00Z</SignedExpiry><Value>a2V5</Value></UserDelegationKey>',
        ));
    }

    #[Test]
    public function it_rejects_a_missing_date(): void
    {
        $this->expectException(DeserializationException::class);
        $this->expectExceptionMessage('without a start or expiry date');

        UserDelegationKey::fromXml(new \SimpleXMLElement(
            '<UserDelegationKey><SignedStart>2026-11-27T10:00:00Z</SignedStart><Value>a2V5</Value></UserDelegationKey>',
        ));
    }

    #[Test]
    public function it_rejects_a_missing_value(): void
    {
        $this->expectException(DeserializationException::class);
        $this->expectExceptionMessage('without a value');

        UserDelegationKey::fromXml(new \SimpleXMLElement(
            '<UserDelegationKey><SignedStart>2026-11-27T10:00:00Z</SignedStart><SignedExpiry>2026-11-27T11:00:00Z</SignedExpiry></UserDelegationKey>',
        ));
    }
}
