<?php

declare(strict_types=1);

namespace AzureOss\Tests\Storage\BlobFlysystem\Functional;

use AzureOss\Identity\AccessToken;
use AzureOss\Identity\TokenCredential;
use AzureOss\Identity\TokenRequestContext;
use AzureOss\Storage\Blob\BlobContainerClient;
use AzureOss\Storage\BlobFlysystem\AzureBlobStorageAdapter;
use AzureOss\Tests\Storage\TestServer;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Server\Server;
use League\Flysystem\Config;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AzureBlobStorageAdapterCopyTest extends TestCase
{
    protected function setUp(): void
    {
        TestServer::start();
    }

    protected function tearDown(): void
    {
        TestServer::stop();
    }

    #[Test]
    public function copy_with_entra_id_credential_copies_server_side_without_a_sas(): void
    {
        Server::enqueue([
            new Response(202, [
                'x-ms-copy-id' => 'copy-id',
                'x-ms-copy-status' => 'success',
            ]),
            new Response(200, [
                'Content-Length' => '0',
                'Last-Modified' => 'Wed, 21 Oct 2015 07:28:00 GMT',
                'x-ms-copy-id' => 'copy-id',
                'x-ms-copy-status' => 'success',
            ]),
        ]);

        $adapter = new AzureBlobStorageAdapter(
            new BlobContainerClient(
                new Uri(Server::$url.'devstoreaccount1/test-container'),
                $this->tokenCredential(),
            ),
            'tenant-a',
        );

        $adapter->copy('source.txt', 'destination.txt', new Config);

        $requests = Server::received();

        self::assertCount(2, $requests);
        self::assertSame('PUT', $requests[0]->getMethod());
        self::assertSame('/devstoreaccount1/test-container/tenant-a/destination.txt', $requests[0]->getUri()->getPath());
        self::assertSame(
            Server::$url.'devstoreaccount1/test-container/tenant-a/source.txt',
            $requests[0]->getHeaderLine('x-ms-copy-source'),
        );
        self::assertSame('Bearer test-token', $requests[0]->getHeaderLine('Authorization'));
        self::assertSame('HEAD', $requests[1]->getMethod());
        self::assertSame('/devstoreaccount1/test-container/tenant-a/destination.txt', $requests[1]->getUri()->getPath());
    }

    private function tokenCredential(): TokenCredential
    {
        return new class implements TokenCredential
        {
            public function getToken(TokenRequestContext $context): AccessToken
            {
                return new AccessToken('test-token', new \DateTimeImmutable('+1 hour'), 'Bearer');
            }
        };
    }
}
