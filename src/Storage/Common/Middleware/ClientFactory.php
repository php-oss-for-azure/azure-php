<?php

declare(strict_types=1);

namespace AzureOss\Storage\Common\Middleware;

use AzureOss\Identity\TokenCredential;
use AzureOss\Storage\Common\ApiVersion;
use AzureOss\Storage\Common\Auth\StorageSharedKeyCredential;
use AzureOss\Storage\Common\Exceptions\RequestExceptionDeserializer;
use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use GuzzleRetry\GuzzleRetryMiddleware;
use Psr\Http\Message\UriInterface;

/**
 * @internal
 */
final class ClientFactory
{
    /** Retries after the initial request, matching the Azure SDK for .NET storage clients. */
    public const DEFAULT_MAX_RETRY_ATTEMPTS = 5;

    private const INITIAL_RETRY_DELAY_SECONDS = 0.8;

    private const MAX_RETRY_DELAY_SECONDS = 60.0;

    /** Each delay is randomly shortened or lengthened by up to this fraction so clients do not retry in lockstep. */
    private const RETRY_DELAY_JITTER = 0.2;

    public function create(?UriInterface $uri = null, StorageSharedKeyCredential|TokenCredential|null $credential = null, ?RequestExceptionDeserializer $exceptionDeserializer = null, HttpClientOptions $options = new HttpClientOptions, ?ApiVersion $apiVersion = null): Client
    {
        $handlerStack = HandlerStack::create();

        if ($exceptionDeserializer !== null) {
            $handlerStack->before('http_errors', new DeserializeExceptionMiddleware($exceptionDeserializer));
        }

        $handlerStack->push(new AddXMsClientRequestIdMiddleware);
        $handlerStack->push(new AddXMsDateHeaderMiddleware);
        $handlerStack->push(new AddXMsVersionMiddleware($apiVersion));

        if ($uri !== null) {
            $handlerStack->push(new AddDefaultQueryParamsMiddleware($uri->getQuery()));
        }

        if ($credential instanceof StorageSharedKeyCredential) {
            $handlerStack->push(new AddSharedKeyAuthorizationHeaderMiddleware($credential));
        } elseif ($credential instanceof TokenCredential) {
            $handlerStack->push(new AddEntraIdAuthorizationHeaderMiddleware($credential));
        }

        $handlerStack->push($this->createRetryMiddleware());

        return new Client(array_merge(['handler' => $handlerStack], $options->toGuzzleHttpClientConfig()));
    }

    private function createRetryMiddleware(): \Closure
    {
        return GuzzleRetryMiddleware::factory([
            'retry_on_status' => [
                408, // Request Timeout
                429, // Too Many Requests
                500, // Internal Server Error
                502, // Bad Gateway
                503, // Service Unavailable
                504, // Gateway Timeout
            ],
            'retry_on_timeout' => true,
            'max_retry_attempts' => self::DEFAULT_MAX_RETRY_ATTEMPTS,
            'default_retry_multiplier' => self::retryDelayInSeconds(...),
        ]);
    }

    /**
     * Exponential backoff used when the response has no Retry-After header: 0.8s, 1.6s, 3.2s, 6.4s, 12.8s, ...
     * with up to 20% of random jitter in either direction.
     */
    private static function retryDelayInSeconds(int $retryCount): float
    {
        $delay = self::INITIAL_RETRY_DELAY_SECONDS * 2 ** max($retryCount - 1, 0);
        $jitter = 1 + self::RETRY_DELAY_JITTER * (2 * mt_rand() / mt_getrandmax() - 1);

        return min($delay * $jitter, self::MAX_RETRY_DELAY_SECONDS);
    }
}
