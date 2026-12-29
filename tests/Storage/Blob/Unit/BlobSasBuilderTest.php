<?php

declare(strict_types=1);

namespace AzureOss\Tests\Storage\Blob\Unit;

use AzureOss\Storage\Blob\Exceptions\UnableToGenerateSasException;
use AzureOss\Storage\Blob\Models\UserDelegationKey;
use AzureOss\Storage\Blob\Sas\BlobSasBuilder;
use AzureOss\Storage\Blob\Sas\BlobSasPermissions;
use AzureOss\Storage\Common\Auth\StorageSharedKeyCredential;
use AzureOss\Storage\Common\Sas\SasIpRange;
use AzureOss\Storage\Common\Sas\SasProtocol;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BlobSasBuilderTest extends TestCase
{
    private StorageSharedKeyCredential $credential;

    protected function setUp(): void
    {
        $this->credential = new StorageSharedKeyCredential(
            'account',
            base64_encode(str_repeat('x', 32)),
        );
    }

    #[Test]
    public function it_signs_snapshot_and_version_resources(): void
    {
        $baseQuery = $this->buildQuery();
        $snapshotQuery = $this->buildQuery(snapshot: '2026-06-28T10:20:30.1234567Z');
        $versionQuery = $this->buildQuery(versionId: '2026-06-28T11:20:30.1234567Z');

        self::assertSame('b', $baseQuery['sr'] ?? null);
        self::assertSame('bs', $snapshotQuery['sr'] ?? null);
        self::assertSame('bv', $versionQuery['sr'] ?? null);
        self::assertNotSame($baseQuery['sig'] ?? null, $snapshotQuery['sig'] ?? null);
        self::assertNotSame($baseQuery['sig'] ?? null, $versionQuery['sig'] ?? null);
        self::assertArrayNotHasKey('sst', $snapshotQuery);
        self::assertArrayNotHasKey('sst', $versionQuery);
    }

    #[Test]
    public function it_includes_the_signed_ip_range_when_requested(): void
    {
        $builder = BlobSasBuilder::new()
            ->setContainerName('container')
            ->setBlobName('blob')
            ->setPermissions(new BlobSasPermissions(read: true))
            ->setIPRange(new SasIpRange('0.0.0.0', '255.255.255.255'))
            ->setExpiresOn(new \DateTimeImmutable('2030-01-01T00:00:00Z'));

        parse_str($builder->build($this->credential), $query);

        self::assertSame('0.0.0.0-255.255.255.255', $query['sip'] ?? null);
    }

    #[Test]
    public function it_requires_a_container_name(): void
    {
        $this->expectException(UnableToGenerateSasException::class);
        $this->expectExceptionMessage('A container name is required to generate a SAS.');

        BlobSasBuilder::new()
            ->setPermissions(new BlobSasPermissions(read: true))
            ->setExpiresOn(new \DateTimeImmutable('2030-01-01T00:00:00Z'))
            ->build($this->credential);
    }

    #[Test]
    public function it_requires_an_expiration_time_without_a_stored_access_policy(): void
    {
        $this->expectException(UnableToGenerateSasException::class);
        $this->expectExceptionMessage(
            'An expiration time is required to generate a SAS without a stored access policy identifier.',
        );

        BlobSasBuilder::new()
            ->setContainerName('container')
            ->setPermissions(new BlobSasPermissions(read: true))
            ->build($this->credential);
    }

    #[Test]
    public function user_delegation_sas_signature_matches_the_reference_sdks(): void
    {
        // Same key and parameters as azure-storage-blob 12.31.1 for Python, which signs RS4rRy…ei10=.
        parse_str($this->userDelegationBuilder()->buildWithUserDelegationKey($this->userDelegationKey(), 'acct'), $query);

        self::assertSame('RS4rRyRJSxRq5tQ2CSSvYoD/gHYlW5SKiMCM6o9ei10=', $query['sig'] ?? null);
    }

    #[Test]
    public function user_delegation_sas_carries_the_key_and_no_stored_access_policy(): void
    {
        parse_str($this->userDelegationBuilder()->buildWithUserDelegationKey($this->userDelegationKey(), 'acct'), $query);

        self::assertSame('11111111-1111-1111-1111-111111111111', $query['skoid'] ?? null);
        self::assertSame('22222222-2222-2222-2222-222222222222', $query['sktid'] ?? null);
        self::assertSame('2026-11-27T10:00:00Z', $query['skt'] ?? null);
        self::assertSame('2026-11-27T11:00:00Z', $query['ske'] ?? null);
        self::assertSame('b', $query['sks'] ?? null);
        self::assertSame('2026-06-06', $query['skv'] ?? null);
        self::assertSame('b', $query['sr'] ?? null);
        self::assertSame('cw', $query['sp'] ?? null);
        self::assertArrayNotHasKey('si', $query);
        self::assertArrayNotHasKey('skdutid', $query);
    }

    #[Test]
    public function user_delegation_sas_signs_the_delegated_user_tenant(): void
    {
        $key = $this->userDelegationKey(signedDelegatedUserTenantId: '33333333-3333-3333-3333-333333333333');

        parse_str($this->userDelegationBuilder()->buildWithUserDelegationKey($key, 'acct'), $query);

        self::assertSame('33333333-3333-3333-3333-333333333333', $query['skdutid'] ?? null);
        self::assertNotSame('RS4rRyRJSxRq5tQ2CSSvYoD/gHYlW5SKiMCM6o9ei10=', $query['sig'] ?? null);
    }

    #[Test]
    public function user_delegation_sas_rejects_a_stored_access_policy_identifier(): void
    {
        $this->expectException(UnableToGenerateSasException::class);
        $this->expectExceptionMessage('A user delegation SAS cannot use a stored access policy identifier.');

        $this->userDelegationBuilder()
            ->setIdentifier('policy')
            ->buildWithUserDelegationKey($this->userDelegationKey(), 'acct');
    }

    #[Test]
    public function user_delegation_sas_requires_permissions(): void
    {
        $this->expectException(UnableToGenerateSasException::class);

        BlobSasBuilder::new()
            ->setContainerName('cont')
            ->setExpiresOn(new \DateTimeImmutable('2026-11-27T10:15:00Z'))
            ->buildWithUserDelegationKey($this->userDelegationKey(), 'acct');
    }

    #[Test]
    public function user_delegation_sas_signs_the_delegated_user_agent_and_correlation_ids(): void
    {
        $builder = $this->userDelegationBuilder()
            ->setDelegatedUserObjectId('44444444-4444-4444-4444-444444444444')
            ->setPreauthorizedAgentObjectId('55555555-5555-5555-5555-555555555555')
            ->setCorrelationId('66666666-6666-6666-6666-666666666666');

        parse_str($builder->buildWithUserDelegationKey($this->userDelegationKey(), 'acct'), $query);

        self::assertSame('44444444-4444-4444-4444-444444444444', $query['sduoid'] ?? null);
        self::assertSame('55555555-5555-5555-5555-555555555555', $query['saoid'] ?? null);
        self::assertSame('66666666-6666-6666-6666-666666666666', $query['scid'] ?? null);

        // The fields are signed in the order of the .NET client: agent, (unused), correlation, key tenant, delegated user.
        $stringToSign = implode("\n", [
            'cw', '', '2026-11-27T10:15:00Z', '/blob/acct/cont/uploads/abc.mp4',
            '11111111-1111-1111-1111-111111111111', '22222222-2222-2222-2222-222222222222',
            '2026-11-27T10:00:00Z', '2026-11-27T11:00:00Z', 'b', '2026-06-06',
            '55555555-5555-5555-5555-555555555555', '', '66666666-6666-6666-6666-666666666666', '',
            '44444444-4444-4444-4444-444444444444',
            '', 'https', '2026-06-06', 'b', '', '', '', '', '', '', '', '', '',
        ]);

        self::assertSame(
            base64_encode(hash_hmac('sha256', $stringToSign, str_repeat('k', 32), true)),
            $query['sig'] ?? null,
        );
    }

    #[Test]
    public function user_delegation_sas_rejects_a_service_version_with_another_string_to_sign(): void
    {
        $this->expectException(UnableToGenerateSasException::class);
        $this->expectExceptionMessage('A user delegation SAS requires service version 2026-04-06 or later, got 2025-11-05.');

        $this->userDelegationBuilder()
            ->setVersion('2025-11-05')
            ->buildWithUserDelegationKey($this->userDelegationKey(), 'acct');
    }

    #[Test]
    public function user_delegation_sas_rejects_a_line_break_in_a_signed_value(): void
    {
        $this->expectException(UnableToGenerateSasException::class);
        $this->expectExceptionMessage('A value signed by the SAS cannot contain a line break.');

        $this->userDelegationBuilder()
            ->setContentDisposition("attachment\nfilename=a.txt")
            ->buildWithUserDelegationKey($this->userDelegationKey(), 'acct');
    }

    #[Test]
    public function shared_key_sas_rejects_user_delegation_properties(): void
    {
        $this->expectException(UnableToGenerateSasException::class);
        $this->expectExceptionMessage('A delegated user object ID requires a user delegation SAS.');

        $this->userDelegationBuilder()
            ->setDelegatedUserObjectId('44444444-4444-4444-4444-444444444444')
            ->build($this->credential);
    }

    private function userDelegationBuilder(): BlobSasBuilder
    {
        return BlobSasBuilder::new()
            ->setContainerName('cont')
            ->setBlobName('uploads/abc.mp4')
            ->setPermissions('cw')
            ->setExpiresOn(new \DateTimeImmutable('2026-11-27T10:15:00Z'))
            ->setProtocol(SasProtocol::HTTPS)
            ->setVersion('2026-06-06');
    }

    private function userDelegationKey(?string $signedDelegatedUserTenantId = null): UserDelegationKey
    {
        return new UserDelegationKey(
            '11111111-1111-1111-1111-111111111111',
            '22222222-2222-2222-2222-222222222222',
            new \DateTimeImmutable('2026-11-27T10:00:00Z'),
            new \DateTimeImmutable('2026-11-27T11:00:00Z'),
            'b',
            '2026-06-06',
            base64_encode(str_repeat('k', 32)),
            $signedDelegatedUserTenantId,
        );
    }

    /**
     * @return array<string, string>
     */
    private function buildQuery(?string $snapshot = null, ?string $versionId = null): array
    {
        $builder = BlobSasBuilder::new()
            ->setContainerName('container')
            ->setBlobName('blob')
            ->setPermissions(new BlobSasPermissions(read: true))
            ->setExpiresOn(new \DateTimeImmutable('2030-01-01T00:00:00Z'))
            ->setSnapshot($snapshot)
            ->setBlobVersionId($versionId);

        parse_str($builder->build($this->credential), $query);

        /** @var array<string, string> $query */
        return $query;
    }
}
