<?php

declare(strict_types=1);

namespace AzureOss\Storage\Blob\Helpers;

use AzureOss\Storage\Blob\Exceptions\InvalidBlobUriException;
use AzureOss\Storage\Common\Helpers\StorageUriParserHelper;
use Psr\Http\Message\UriInterface;

/**
 * @internal
 */
final class BlobUriParserHelper
{
    public static function getContainerName(UriInterface $uri): string
    {
        $segments = self::getPathSegments($uri);

        if (StorageUriParserHelper::isDevelopmentUri($uri)) {
            array_shift($segments);
        }

        if (count($segments) === 0) {
            throw new InvalidBlobUriException;
        }

        return $segments[0];
    }

    public static function getBlobName(UriInterface $uri): string
    {
        $segments = self::getPathSegments($uri);

        if (StorageUriParserHelper::isDevelopmentUri($uri)) {
            array_shift($segments);
        }

        array_shift($segments);

        if (count($segments) === 0) {
            throw new InvalidBlobUriException;
        }

        return implode('/', $segments);
    }

    /**
     * Returns the storage account name from a development URI or a service URI such as
     * `https://{account}.blob.core.windows.net`.
     */
    public static function getAccountName(UriInterface $uri): string
    {
        if (StorageUriParserHelper::isDevelopmentUri($uri)) {
            return self::getPathSegments($uri)[0];
        }

        return explode('.', $uri->getHost())[0];
    }

    /**
     * @return string[]
     */
    private static function getPathSegments(UriInterface $uri): array
    {
        return array_values(
            array_filter(
                explode('/', $uri->getPath()),
                fn (string $value) => $value !== '',
            ),
        );
    }
}
