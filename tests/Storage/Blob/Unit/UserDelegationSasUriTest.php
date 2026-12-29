<?php

declare(strict_types=1);

namespace AzureOss\Tests\Storage\Blob\Unit;

use AzureOss\Storage\Blob\BlobClient;
use AzureOss\Storage\Blob\BlobContainerClient;
use AzureOss\Storage\Blob\Exceptions\UnableToGenerateSasException;
use AzureOss\Storage\Blob\Models\UserDelegationKey;
use AzureOss\Storage\Blob\Sas\BlobSasBuilder;
use GuzzleHttp\Psr7\Query;
use GuzzleHttp\Psr7\Uri;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class UserDelegationSasUriTest extends TestCase
{
    #[Test]
    public function blob_uri_is_signed_for_the_blob_in_the_account_from_the_host(): void
    {
        $blob = new BlobClient(new Uri('https://acct.blob.core.windows.net/cont/uploads/abc.mp4'));

        $uri = $blob->generateUserDelegationSasUri($this->builder(), $this->key());

        self::assertSame('/cont/uploads/abc.mp4', $uri->getPath());
        self::assertEquals(
            Query::parse($this->builder()->setContainerName('cont')->setBlobName('uploads/abc.mp4')->buildWithUserDelegationKey($this->key(), 'acct')),
            Query::parse($uri->getQuery()),
        );
    }

    #[Test]
    public function blob_uri_keeps_the_snapshot_and_signs_it(): void
    {
        $blob = new BlobClient(new Uri('https://acct.blob.core.windows.net/cont/abc.mp4?snapshot=2026-11-27T10%3A20%3A30.1234567Z'));

        $query = Query::parse($blob->generateUserDelegationSasUri($this->builder(), $this->key())->getQuery());

        self::assertSame('2026-11-27T10:20:30.1234567Z', $query['snapshot'] ?? null);
        self::assertSame('bs', $query['sr'] ?? null);
    }

    #[Test]
    public function a_sas_the_client_uri_carries_is_replaced(): void
    {
        $blob = new BlobClient(new Uri('https://acct.blob.core.windows.net/cont/abc.mp4?versionid=v1&sv=2020-01-01&st=2020-01-01T00%3A00%3A00Z&sip=1.2.3.4&si=policy&sp=r&sr=b&sig=old'));
        $container = new BlobContainerClient(new Uri('https://acct.blob.core.windows.net/cont?sv=2020-01-01&sip=1.2.3.4&si=policy&sp=r&sr=c&sig=old'));

        foreach ([$blob, $container] as $client) {
            $query = Query::parse($client->generateUserDelegationSasUri($this->builder(), $this->key())->getQuery());

            self::assertArrayNotHasKey('si', $query);
            self::assertArrayNotHasKey('sip', $query);
            self::assertArrayNotHasKey('st', $query);
            self::assertSame('cw', $query['sp'] ?? null);
            self::assertNotSame('old', $query['sig'] ?? null);
            self::assertArrayHasKey('skoid', $query);
        }

        self::assertSame('v1', Query::parse($blob->generateUserDelegationSasUri($this->builder(), $this->key())->getQuery())['versionid'] ?? null);
    }

    #[Test]
    public function container_uri_is_signed_for_the_container(): void
    {
        $container = new BlobContainerClient(new Uri('https://acct.blob.core.windows.net/cont'));

        $uri = $container->generateUserDelegationSasUri($this->builder()->setBlobName('ignored'), $this->key());

        self::assertEquals(
            Query::parse($this->builder()->setContainerName('cont')->buildWithUserDelegationKey($this->key(), 'acct')),
            Query::parse($uri->getQuery()),
        );
        self::assertSame('c', Query::parse($uri->getQuery())['sr'] ?? null);
    }

    #[Test]
    public function development_uri_allows_http(): void
    {
        $blob = new BlobClient(new Uri('http://127.0.0.1:10000/devstoreaccount1/cont/abc.mp4'));

        $query = Query::parse($blob->generateUserDelegationSasUri($this->builder(), $this->key())->getQuery());

        self::assertSame('https,http', $query['spr'] ?? null);
    }

    #[Test]
    public function secondary_endpoint_is_signed_for_the_account(): void
    {
        $blob = new BlobClient(new Uri('https://acct-secondary.blob.core.windows.net/cont/abc.mp4'));

        self::assertEquals(
            Query::parse($this->builder()->setContainerName('cont')->setBlobName('abc.mp4')->buildWithUserDelegationKey($this->key(), 'acct')),
            Query::parse($blob->generateUserDelegationSasUri($this->builder(), $this->key())->getQuery()),
        );
    }

    #[Test]
    public function custom_domain_cannot_name_the_account(): void
    {
        $container = new BlobContainerClient(new Uri('https://files.example.com/cont'));

        $this->expectException(UnableToGenerateSasException::class);
        $this->expectExceptionMessage('The storage account name cannot be read from the client URI.');

        $container->generateUserDelegationSasUri($this->builder(), $this->key());
    }

    #[Test]
    public function container_client_creates_its_parent_service_client(): void
    {
        $service = (new BlobContainerClient(new Uri('https://acct.blob.core.windows.net/cont?sv=2026-06-06&sig=abc')))->getParentBlobServiceClient();
        $development = (new BlobContainerClient(new Uri('http://127.0.0.1:10000/devstoreaccount1/cont')))->getParentBlobServiceClient();

        self::assertSame('https://acct.blob.core.windows.net/?sv=2026-06-06&sig=abc', (string) $service->uri);
        self::assertSame('http://127.0.0.1:10000/devstoreaccount1/', (string) $development->uri);
    }

    private function builder(): BlobSasBuilder
    {
        return BlobSasBuilder::new()
            ->setPermissions('cw')
            ->setExpiresOn(new \DateTimeImmutable('2026-11-27T10:15:00Z'));
    }

    private function key(): UserDelegationKey
    {
        return new UserDelegationKey(
            '11111111-1111-1111-1111-111111111111',
            '22222222-2222-2222-2222-222222222222',
            new \DateTimeImmutable('2026-11-27T10:00:00Z'),
            new \DateTimeImmutable('2026-11-27T11:00:00Z'),
            'b',
            '2026-06-06',
            base64_encode(str_repeat('k', 32)),
        );
    }
}
