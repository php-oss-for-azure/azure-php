<?php

declare(strict_types=1);

namespace AzureOss\Tests\Storage\Blob\Unit;

use AzureOss\Identity\AccessToken;
use AzureOss\Identity\CredentialUnavailableException;
use AzureOss\Identity\TokenCredential;
use AzureOss\Identity\TokenRequestContext;
use AzureOss\Storage\Blob\BlobClient;
use AzureOss\Storage\Blob\BlobServiceClient;
use AzureOss\Storage\Blob\Models\BatchDeleteBlobOptions;
use AzureOss\Storage\Blob\Specialized\BlobBatchClient;
use GuzzleHttp\Psr7\Uri;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BlobBatchTest extends TestCase
{
    #[Test]
    public function request_count_returns_number_of_operations(): void
    {
        $batch = self::batchClient()->createBatch();

        self::assertSame(0, $batch->getRequestCount());

        $batch->deleteBlob('container', 'a.txt');
        $batch->deleteBlobByUri(new Uri('https://account.example.invalid/container/b.txt'));

        self::assertSame(2, $batch->getRequestCount());
    }

    #[Test]
    public function submit_batch_rejects_empty_batch(): void
    {
        $client = self::batchClient();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot submit an empty batch.');

        $client->submitBatch($client->createBatch());
    }

    #[Test]
    public function delete_blob_rejects_another_container_on_container_batch_client(): void
    {
        $batch = self::batchClient()->createBatch();

        try {
            $batch->deleteBlob('other', 'a.txt');

            self::fail('Expected adding a blob from another container to fail.');
        } catch (\InvalidArgumentException $e) {
            self::assertSame('Container "other" is not the container "container" of the batch client.', $e->getMessage());
        }

        self::assertSame(0, $batch->getRequestCount());
    }

    #[Test]
    public function delete_blob_by_uri_rejects_blob_from_another_container(): void
    {
        $service = new BlobServiceClient(new Uri('https://account.example.invalid'));
        $batch = $service->getContainerClient('container')->getBlobBatchClient()->createBatch();

        try {
            $batch->deleteBlobByUri($service->getContainerClient('other')->getBlobClient('a.txt'));

            self::fail('Expected adding a blob from another container to fail.');
        } catch (\InvalidArgumentException $e) {
            self::assertSame('Blob URI "https://account.example.invalid/other/a.txt" is not in container "container".', $e->getMessage());
        }

        self::assertSame(0, $batch->getRequestCount());
    }

    #[Test]
    public function delete_blob_by_uri_rejects_blob_on_another_endpoint(): void
    {
        $batch = self::batchClient()->createBatch();

        try {
            $batch->deleteBlobByUri(new BlobClient(new Uri('https://account.secondary.example.invalid/container/a.txt')));

            self::fail('Expected adding a blob on another endpoint to fail.');
        } catch (\InvalidArgumentException $e) {
            self::assertSame('Blob URI "https://account.secondary.example.invalid/container/a.txt" points at a different endpoint than the batch client.', $e->getMessage());
        }

        self::assertSame(0, $batch->getRequestCount());
    }

    #[Test]
    public function delete_blob_by_uri_rejects_uri_that_names_no_blob(): void
    {
        $containerBatch = self::batchClient()->createBatch();
        $accountBatch = (new BlobServiceClient(new Uri('https://account.example.invalid')))->getBlobBatchClient()->createBatch();

        foreach ([
            [$containerBatch, 'https://account.example.invalid/container/'],
            [$accountBatch, 'https://account.example.invalid/container'],
            [$accountBatch, 'https://account.example.invalid/container/'],
        ] as [$batch, $uri]) {
            try {
                $batch->deleteBlobByUri(new Uri($uri));

                self::fail("Expected adding \"{$uri}\" to fail.");
            } catch (\InvalidArgumentException $e) {
                self::assertSame("URI \"{$uri}\" does not name a blob.", $e->getMessage());
            }
        }

        self::assertSame(0, $containerBatch->getRequestCount());
        self::assertSame(0, $accountBatch->getRequestCount());
    }

    #[Test]
    public function delete_blob_rejects_empty_names(): void
    {
        $batch = self::batchClient()->createBatch();

        foreach (['', '/', '//'] as $name) {
            try {
                $batch->deleteBlob('container', $name);

                self::fail("Expected adding \"{$name}\" to fail.");
            } catch (\InvalidArgumentException $e) {
                self::assertSame('Blob name cannot be empty.', $e->getMessage());
            }
        }

        try {
            $batch->deleteBlob('', 'a.txt');

            self::fail('Expected an empty container name to fail.');
        } catch (\InvalidArgumentException $e) {
            self::assertSame('Container name cannot be empty.', $e->getMessage());
        }

        self::assertSame(0, $batch->getRequestCount());
    }

    #[Test]
    public function delete_blob_rejects_version_and_snapshot_together(): void
    {
        $batch = self::batchClient()->createBatch();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('A blob delete can select a version or a snapshot, not both.');

        $batch->deleteBlob('container', 'a.txt', new BatchDeleteBlobOptions(
            versionId: '2026-06-28T10:20:30.7654321Z',
            snapshot: '2026-06-28T10:20:30.1234567Z',
        ));
    }

    #[Test]
    public function delete_blobs_rejects_blob_names_on_account_batch_client(): void
    {
        $client = (new BlobServiceClient(new Uri('https://account.example.invalid')))->getBlobBatchClient();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('A storage account batch client cannot tell the container of blob name "container/a.txt".');

        $client->deleteBlobsAsync(['container/a.txt']);
    }

    #[Test]
    public function service_client_creates_account_batch_client(): void
    {
        $service = new BlobServiceClient(new Uri('http://127.0.0.1:10000/myaccount'));

        self::assertNull($service->getBlobBatchClient()->containerName);
    }

    #[Test]
    public function delete_blobs_async_rejects_when_token_acquisition_fails(): void
    {
        $credential = new class implements TokenCredential
        {
            public function getToken(TokenRequestContext $context): AccessToken
            {
                throw new CredentialUnavailableException('No credential.');
            }
        };
        $client = new BlobBatchClient(self::uri(), $credential, 'container');

        $promise = $client->deleteBlobsAsync(['a.txt']);

        $this->expectException(CredentialUnavailableException::class);
        $this->expectExceptionMessage('No credential.');

        $promise->wait();
    }

    private static function batchClient(): BlobBatchClient
    {
        return new BlobBatchClient(self::uri(), containerName: 'container');
    }

    private static function uri(): Uri
    {
        return new Uri('https://account.example.invalid/container');
    }
}
