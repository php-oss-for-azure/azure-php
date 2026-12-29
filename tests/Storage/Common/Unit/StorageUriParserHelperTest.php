<?php

declare(strict_types=1);

namespace AzureOss\Tests\Storage\Common\Unit;

use AzureOss\Storage\Common\Helpers\StorageUriParserHelper;
use GuzzleHttp\Psr7\Uri;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class StorageUriParserHelperTest extends TestCase
{
    #[Test]
    public function development_uri_works(): void
    {
        self::assertTrue(StorageUriParserHelper::isDevelopmentUri(
            new Uri('http://127.0.0.1:10000/devstoreaccount1/container/blob'),
        ));
        self::assertTrue(StorageUriParserHelper::isDevelopmentUri(
            new Uri('http://azurite:8080/devstoreaccount1/queue'),
        ));
        self::assertFalse(StorageUriParserHelper::isDevelopmentUri(
            new Uri('http://127.0.0.1:10000/another-account/container/blob'),
        ));
        self::assertFalse(StorageUriParserHelper::isDevelopmentUri(
            new Uri('https://account.blob.core.windows.net/container/blob'),
        ));
    }

    #[Test]
    public function account_name_is_read_from_the_host_or_the_development_path(): void
    {
        $cases = [
            'https://account.blob.core.windows.net/container/blob' => 'account',
            'https://account-secondary.blob.core.windows.net/container' => 'account',
            'https://account-secondary-ipv6.blob.core.windows.net' => 'account',
            'https://account-dualstack.blob.core.windows.net' => 'account',
            'https://account.z12.blob.storage.azure.net/container' => 'account',
            'https://account.blob.core.chinacloudapi.cn/container' => 'account',
            'http://127.0.0.1:10000/devstoreaccount1/container/blob' => 'devstoreaccount1',
            'https://files.example.com/container/blob' => null,
            'https://account.file.core.windows.net/share' => null,
            'https://localhost/container' => null,
        ];

        foreach ($cases as $uri => $accountName) {
            self::assertSame($accountName, StorageUriParserHelper::getAccountName(new Uri($uri), 'blob'), $uri);
        }

        self::assertSame('account', StorageUriParserHelper::getAccountName(new Uri('https://account.file.core.windows.net/share'), 'file'));
    }
}
