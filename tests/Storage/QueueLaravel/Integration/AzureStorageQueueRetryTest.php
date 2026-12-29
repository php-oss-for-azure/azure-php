<?php

declare(strict_types=1);

namespace AzureOss\Tests\Storage\QueueLaravel\Integration;

use AzureOss\Storage\QueueLaravel\AzureStorageQueueConnector;
use AzureOss\Tests\Storage\TestServer;
use GuzzleHttp\Exception\ServerException;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Server\Server;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AzureStorageQueueRetryTest extends TestCase
{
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
    public function connection_configuration_limits_the_requests_sent(array $config, int $expectedRequests): void
    {
        // "Retry-After: 0" makes the client retry without waiting.
        Server::enqueue(array_fill(0, 7, new Response(503, ['Retry-After' => '0', 'Content-Length' => '0'])));

        $queue = (new AzureStorageQueueConnector)->connect([
            'account_name' => 'devstoreaccount1',
            'account_key' => 'Eby8vdM02xNOcqFlqUwJPLlmEtlCDXJ1OUzFT50uSRZ6IFsuFq2UVErCz4I6tq/K1SZFPTOtr/KBHBeksoGMGw==',
            'queue_endpoint' => Server::$url.'devstoreaccount1',
            'queue' => 'jobs',
            ...$config,
        ]);

        try {
            $queue->size();
            self::fail('Expected the request to fail.');
        } catch (ServerException) {
            self::assertCount($expectedRequests, Server::received());
        }
    }
}
