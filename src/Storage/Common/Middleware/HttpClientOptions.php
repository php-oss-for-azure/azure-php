<?php

declare(strict_types=1);

namespace AzureOss\Storage\Common\Middleware;

/**
 * Configures http client options.
 */
final readonly class HttpClientOptions
{
    /**
     * @param  int|null  $maxRetryAttempts  Retries after the initial request. 0 disables them; null keeps the default of 10.
     *
     * @throws \InvalidArgumentException When $maxRetryAttempts is negative.
     */
    public function __construct(
        public ?int $timeout = null,
        public ?int $connectTimeout = null,
        public ?bool $verifySsl = null,
        public ?int $maxRetryAttempts = null,
    ) {
        if ($maxRetryAttempts !== null && $maxRetryAttempts < 0) {
            throw new \InvalidArgumentException('The maximum number of retry attempts must be 0 or greater.');
        }
    }

    /**
     * @return array{timeout?: int, connect_timeout?: int, verify?: bool, max_retry_attempts?: int}
     */
    public function toGuzzleHttpClientConfig(): array
    {
        return array_filter([
            'timeout' => $this->timeout,
            'connect_timeout' => $this->connectTimeout,
            'verify' => $this->verifySsl,
            'max_retry_attempts' => $this->maxRetryAttempts,
        ], fn ($value) => $value !== null);
    }
}
