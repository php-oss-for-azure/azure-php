<?php

declare(strict_types=1);

namespace AzureOss\Tests\Storage\Common\Unit;

use AzureOss\Storage\Common\Middleware\ClientFactory;
use AzureOss\Storage\Common\Middleware\HttpClientOptions;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

final class HttpClientOptionsTest extends TestCase
{
    #[Test]
    public function unset_options_are_omitted(): void
    {
        self::assertSame([], (new HttpClientOptions)->toGuzzleHttpClientConfig());
    }

    #[Test]
    public function zero_max_retry_attempts_is_preserved(): void
    {
        self::assertSame(
            ['max_retry_attempts' => 0],
            (new HttpClientOptions(maxRetryAttempts: 0))->toGuzzleHttpClientConfig(),
        );
    }

    #[Test]
    public function existing_options_are_unchanged_when_max_retry_attempts_is_set(): void
    {
        $options = new HttpClientOptions(timeout: 30, connectTimeout: 5, verifySsl: false, maxRetryAttempts: 2);

        self::assertSame(
            ['timeout' => 30, 'connect_timeout' => 5, 'verify' => false, 'max_retry_attempts' => 2],
            $options->toGuzzleHttpClientConfig(),
        );
    }

    #[Test]
    public function negative_max_retry_attempts_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The maximum number of retry attempts must be 0 or greater.');

        new HttpClientOptions(maxRetryAttempts: -1);
    }

    /**
     * @return iterable<string, array{int|null, int}>
     */
    public static function retryLimits(): iterable
    {
        yield 'retries disabled' => [0, 1];
        yield 'two retries' => [2, 3];
        yield 'default' => [null, 6];
    }

    #[Test]
    #[DataProvider('retryLimits')]
    public function max_retry_attempts_limits_retries_of_error_responses(?int $maxRetryAttempts, int $expectedRequests): void
    {
        $requests = 0;
        $client = $this->createClient($maxRetryAttempts, static function () use (&$requests): PromiseInterface {
            $requests++;

            return Create::promiseFor(new Response(503));
        });

        self::assertSame(503, $this->send($client)->getStatusCode());
        self::assertSame($expectedRequests, $requests);
    }

    #[Test]
    #[DataProvider('retryLimits')]
    public function connection_failure_is_thrown_after_max_retry_attempts(?int $maxRetryAttempts, int $expectedRequests): void
    {
        $requests = 0;
        $client = $this->createClient($maxRetryAttempts, static function (RequestInterface $request) use (&$requests): PromiseInterface {
            $requests++;

            return Create::rejectionFor(new ConnectException("Connection failure {$requests}", $request));
        });

        try {
            $this->send($client);
            self::fail('Expected the connection failure to be thrown.');
        } catch (ConnectException $e) {
            self::assertSame("Connection failure {$expectedRequests}", $e->getMessage());
        }

        self::assertSame($expectedRequests, $requests);
    }

    #[Test]
    public function retry_delay_doubles_from_800_milliseconds_with_jitter_by_default(): void
    {
        $delays = [];
        $client = $this->createClient(null, static function (RequestInterface $request, array $options) use (&$delays): PromiseInterface {
            $delays[] = $options['delay'] ?? null;

            return Create::promiseFor(new Response(503));
        });

        $this->send($client);

        self::assertCount(6, $delays);
        self::assertNull($delays[0]);

        foreach ([800, 1600, 3200, 6400, 12800] as $retry => $milliseconds) {
            $delay = $delays[$retry + 1];
            self::assertIsInt($delay);
            self::assertGreaterThanOrEqual((int) floor($milliseconds * 0.8), $delay);
            self::assertLessThanOrEqual((int) ceil($milliseconds * 1.2), $delay);
        }
    }

    #[Test]
    public function successful_response_stops_retries(): void
    {
        $requests = 0;
        $client = $this->createClient(5, static function () use (&$requests): PromiseInterface {
            $requests++;

            return Create::promiseFor(new Response($requests === 1 ? 503 : 200));
        });

        self::assertSame(200, $this->send($client)->getStatusCode());
        self::assertSame(2, $requests);
    }

    #[Test]
    public function non_retryable_response_is_not_retried(): void
    {
        $requests = 0;
        $client = $this->createClient(5, static function () use (&$requests): PromiseInterface {
            $requests++;

            return Create::promiseFor(new Response(404));
        });

        self::assertSame(404, $this->send($client)->getStatusCode());
        self::assertSame(1, $requests);
    }

    /**
     * Uses the real middleware with a fake network handler, which ignores retry delays.
     *
     * @param  \Closure(RequestInterface, array<string, mixed>): PromiseInterface  $handler
     */
    private function createClient(?int $maxRetryAttempts, \Closure $handler): Client
    {
        $client = (new ClientFactory)->create(options: new HttpClientOptions(maxRetryAttempts: $maxRetryAttempts));

        $handlerStack = $client->getConfig('handler');
        self::assertInstanceOf(HandlerStack::class, $handlerStack);
        $handlerStack->setHandler($handler);

        return $client;
    }

    private function send(Client $client): ResponseInterface
    {
        return $client->request('GET', 'https://account.blob.core.windows.net/container/blob', ['http_errors' => false]);
    }
}
