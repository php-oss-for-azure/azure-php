<?php

declare(strict_types=1);

namespace AzureOss\Storage\Common\Helpers;

use Psr\Http\Message\UriInterface;

/**
 * @internal
 */
final class StorageUriParserHelper
{
    public static function isDevelopmentUri(UriInterface $uri): bool
    {
        $segments = array_values(
            array_filter(
                explode('/', $uri->getPath()),
                fn (string $value) => $value !== '',
            ),
        );

        return ($segments[0] ?? null) === 'devstoreaccount1';
    }

    /**
     * Returns the storage account name of a development URI or of a service URI such as
     * `https://{account}.blob.core.windows.net`, or null when the host does not name the account,
     * as with a custom domain.
     *
     * @param  string  $serviceSubDomain  Service label that follows the account name in the host, such as `blob` or `file`.
     */
    public static function getAccountName(UriInterface $uri, string $serviceSubDomain): ?string
    {
        if (self::isDevelopmentUri($uri)) {
            return 'devstoreaccount1';
        }

        $labels = explode('.', $uri->getHost());

        if (count($labels) < 2 || ! in_array($serviceSubDomain, array_slice($labels, 1), true)) {
            return null;
        }

        // Endpoint suffixes are trimmed in this order, since a host can carry both: "account-secondary-ipv6".
        $accountName = preg_replace('/(-ipv6|-dualstack)$/', '', $labels[0]) ?? $labels[0];
        $accountName = preg_replace('/-secondary$/', '', $accountName) ?? $accountName;

        return $accountName !== '' ? $accountName : null;
    }
}
