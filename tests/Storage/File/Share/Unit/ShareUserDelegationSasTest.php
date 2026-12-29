<?php

declare(strict_types=1);

namespace AzureOss\Tests\Storage\File\Share\Unit;

use AzureOss\Storage\Common\Auth\StorageSharedKeyCredential;
use AzureOss\Storage\Common\Sas\SasProtocol;
use AzureOss\Storage\File\Share\Exceptions\DeserializationException;
use AzureOss\Storage\File\Share\Exceptions\UnableToGenerateSasException;
use AzureOss\Storage\File\Share\Models\UserDelegationKey;
use AzureOss\Storage\File\Share\Sas\ShareSasBuilder;
use AzureOss\Storage\File\Share\ShareClient;
use AzureOss\Storage\File\Share\ShareFileClient;
use GuzzleHttp\Psr7\Query;
use GuzzleHttp\Psr7\Uri;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ShareUserDelegationSasTest extends TestCase
{
    #[Test]
    public function it_signs_the_fields_in_the_order_of_the_dotnet_client(): void
    {
        $key = $this->key(signedDelegatedUserTenantId: '33333333-3333-3333-3333-333333333333');
        $builder = $this->builder()
            ->setShareName('share')
            ->setFilePath('dir/report.pdf')
            ->setProtocol(SasProtocol::HTTPS)
            ->setContentType('application/pdf')
            ->setDelegatedUserObjectId('44444444-4444-4444-4444-444444444444');

        $query = Query::parse($builder->buildWithUserDelegationKey($key, 'acct'));

        $stringToSign = implode("\n", [
            'r', '', '2026-11-27T10:15:00Z', '/file/acct/share/dir/report.pdf',
            '11111111-1111-1111-1111-111111111111', '22222222-2222-2222-2222-222222222222',
            '2026-11-27T10:00:00Z', '2026-11-27T11:00:00Z', 'f', '2026-06-06',
            '33333333-3333-3333-3333-333333333333', '44444444-4444-4444-4444-444444444444',
            '', 'https', '2026-06-06',
            '', '', '', '', 'application/pdf',
        ]);

        self::assertSame(base64_encode(hash_hmac('sha256', $stringToSign, str_repeat('k', 32), true)), $query['sig'] ?? null);
        self::assertSame('f', $query['sr'] ?? null);
        self::assertSame('11111111-1111-1111-1111-111111111111', $query['skoid'] ?? null);
        self::assertSame('22222222-2222-2222-2222-222222222222', $query['sktid'] ?? null);
        self::assertSame('2026-11-27T10:00:00Z', $query['skt'] ?? null);
        self::assertSame('2026-11-27T11:00:00Z', $query['ske'] ?? null);
        self::assertSame('f', $query['sks'] ?? null);
        self::assertSame('2026-06-06', $query['skv'] ?? null);
        self::assertSame('33333333-3333-3333-3333-333333333333', $query['skdutid'] ?? null);
        self::assertSame('44444444-4444-4444-4444-444444444444', $query['sduoid'] ?? null);
        self::assertArrayNotHasKey('si', $query);
    }

    #[Test]
    public function it_rejects_a_stored_access_policy_identifier(): void
    {
        $this->expectException(UnableToGenerateSasException::class);
        $this->expectExceptionMessage('A user delegation SAS cannot use a stored access policy identifier.');

        $this->builder()->setShareName('share')->setIdentifier('policy')->buildWithUserDelegationKey($this->key(), 'acct');
    }

    #[Test]
    public function it_rejects_a_service_version_without_user_delegation(): void
    {
        $this->expectException(UnableToGenerateSasException::class);
        $this->expectExceptionMessage('A user delegation SAS requires service version 2025-07-05 or later, got 2025-05-05.');

        $this->builder()->setShareName('share')->setVersion('2025-05-05')->buildWithUserDelegationKey($this->key(), 'acct');
    }

    #[Test]
    public function it_rejects_a_line_break_in_a_signed_value(): void
    {
        $this->expectException(UnableToGenerateSasException::class);
        $this->expectExceptionMessage('A value signed by the SAS cannot contain a line break.');

        $this->builder()->setShareName('share')->setFilePath("a\nb.txt")->buildWithUserDelegationKey($this->key(), 'acct');
    }

    #[Test]
    public function shared_key_sas_rejects_a_delegated_user_object_id(): void
    {
        $this->expectException(UnableToGenerateSasException::class);
        $this->expectExceptionMessage('A delegated user object ID requires a user delegation SAS.');

        $this->builder()
            ->setShareName('share')
            ->setDelegatedUserObjectId('44444444-4444-4444-4444-444444444444')
            ->build(new StorageSharedKeyCredential('acct', base64_encode(str_repeat('x', 32))));
    }

    #[Test]
    public function file_client_signs_the_file_in_the_account_from_the_host(): void
    {
        $file = new ShareFileClient(new Uri('https://acct.file.core.windows.net/share/dir/report.pdf'));

        $uri = $file->generateUserDelegationSasUri($this->builder(), $this->key());

        self::assertSame('/share/dir/report.pdf', $uri->getPath());
        self::assertEquals(
            Query::parse($this->builder()->setShareName('share')->setFilePath('dir/report.pdf')->buildWithUserDelegationKey($this->key(), 'acct')),
            Query::parse($uri->getQuery()),
        );
    }

    #[Test]
    public function share_client_signs_the_share(): void
    {
        $share = new ShareClient(new Uri('https://acct.file.core.windows.net/share'));

        $uri = $share->generateUserDelegationSasUri($this->builder()->setFilePath('ignored'), $this->key());

        self::assertEquals(
            Query::parse($this->builder()->setShareName('share')->buildWithUserDelegationKey($this->key(), 'acct')),
            Query::parse($uri->getQuery()),
        );
        self::assertSame('s', Query::parse($uri->getQuery())['sr'] ?? null);
    }

    #[Test]
    public function custom_domain_cannot_name_the_account(): void
    {
        $share = new ShareClient(new Uri('https://files.example.com/share'));

        $this->expectException(UnableToGenerateSasException::class);
        $this->expectExceptionMessage('The storage account name cannot be read from the client URI.');

        $share->generateUserDelegationSasUri($this->builder(), $this->key());
    }

    #[Test]
    public function key_rejects_a_malformed_date(): void
    {
        $this->expectException(DeserializationException::class);

        UserDelegationKey::fromXml(new \SimpleXMLElement(
            '<UserDelegationKey><SignedStart>not a date</SignedStart><SignedExpiry>2026-11-27T11:00:00Z</SignedExpiry></UserDelegationKey>',
        ));
    }

    private function builder(): ShareSasBuilder
    {
        return ShareSasBuilder::new()
            ->setPermissions('r')
            ->setExpiresOn(new \DateTimeImmutable('2026-11-27T10:15:00Z'));
    }

    private function key(?string $signedDelegatedUserTenantId = null): UserDelegationKey
    {
        return new UserDelegationKey(
            '11111111-1111-1111-1111-111111111111',
            '22222222-2222-2222-2222-222222222222',
            new \DateTimeImmutable('2026-11-27T10:00:00Z'),
            new \DateTimeImmutable('2026-11-27T11:00:00Z'),
            'f',
            '2026-06-06',
            base64_encode(str_repeat('k', 32)),
            $signedDelegatedUserTenantId,
        );
    }
}
