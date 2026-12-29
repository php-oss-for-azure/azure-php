<?php

declare(strict_types=1);

namespace AzureOss\Tests\Storage\BlobLaravel\Integration;

use AzureOss\Storage\BlobLaravel\AzureStorageBlobServiceProvider;
use AzureOss\Tests\Storage\TestServer;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Server\Server;
use Illuminate\Support\Facades\Storage;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class AzureStorageBlobRetryTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [AzureStorageBlobServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();

        TestServer::start();
    }

    protected function tearDown(): void
    {
        TestServer::stop();

        parent::tearDown();
    }

    /**
     * @return iterable<string, array{array{max_retry_attempts?: int}, int}>
     */
    public static function retryLimits(): iterable
    {
        yield 'retries disabled' => [['max_retry_attempts' => 0], 1];
        yield 'two retries' => [['max_retry_attempts' => 2], 3];
        yield 'default' => [[], 6];
    }

    /**
     * @param  array{max_retry_attempts?: int}  $config
     */
    #[Test]
    #[DataProvider('retryLimits')]
    public function disk_configuration_limits_the_requests_sent(array $config, int $expectedRequests): void
    {
        // "Retry-After: 0" makes the client retry without waiting.
        Server::enqueue(array_fill(0, 12, new Response(503, ['Retry-After' => '0', 'Content-Length' => '0'])));

        config(['filesystems.disks.azure' => [
            'driver' => 'azure-storage-blob',
            'connection_string' => 'DefaultEndpointsProtocol=http;AccountName=devstoreaccount1;AccountKey=Eby8vdM02xNOcqFlqUwJPLlmEtlCDXJ1OUzFT50uSRZ6IFsuFq2UVErCz4I6tq/K1SZFPTOtr/KBHBeksoGMGw==;BlobEndpoint='.Server::$url.'devstoreaccount1;',
            'container' => 'test',
            ...$config,
        ]]);

        self::assertFalse(Storage::disk('azure')->put('file.txt', 'content'));
        self::assertCount($expectedRequests, Server::received());
    }
}
