<?php

declare(strict_types=1);

namespace AzureOss\Tests\Storage\Blob\Unit;

use AzureOss\Storage\Blob\Exceptions\InvalidBlobUriException;
use AzureOss\Storage\Blob\Helpers\BlobUriParserHelper;
use GuzzleHttp\Psr7\Uri;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BlobUriParserTest extends TestCase
{
    #[Test]
    public function get_container_name_works(): void
    {
        $uri = new Uri('https://testing.blob.core.windows.net/testing');

        self::assertEquals('testing', BlobUriParserHelper::getContainerName($uri));
    }

    #[Test]
    public function get_container_name_works_for_government_endpoints(): void
    {
        $uri = new Uri('https://blob.core.usgovcloudapi.net/testing');

        self::assertEquals('testing', BlobUriParserHelper::getContainerName($uri));
    }

    #[Test]
    public function get_container_name_works_for_dev_account(): void
    {
        $uri = new Uri('http://127.0.0.1:10000/devstoreaccount1/testing');

        self::assertEquals('testing', BlobUriParserHelper::getContainerName($uri));
    }

    #[Test]
    public function get_container_throws_if_it_is_not_a_valid_blob_uri(): void
    {
        $uri = new Uri('http://127.0.0.1:10000');

        $this->expectException(InvalidBlobUriException::class);

        BlobUriParserHelper::getContainerName($uri);
    }

    #[Test]
    public function get_blob_name_works(): void
    {
        $uri = new Uri('https://testing.blob.core.windows.net/testing/file.txt');

        self::assertEquals('file.txt', BlobUriParserHelper::getBlobName($uri));

        $uri = new Uri('https://testing.blob.core.windows.net/testing/some/file.txt');

        self::assertEquals('some/file.txt', BlobUriParserHelper::getBlobName($uri));

        $uri = new Uri('https://testing.blob.core.windows.net/testing/some/deep/file.txt');

        self::assertEquals('some/deep/file.txt', BlobUriParserHelper::getBlobName($uri));
    }

    #[Test]
    public function get_blob_name_works_for_dev_account(): void
    {
        $uri = new Uri('http://127.0.0.1:10000/devstoreaccount1/testing/file.txt');

        self::assertEquals('file.txt', BlobUriParserHelper::getBlobName($uri));

        $uri = new Uri('http://127.0.0.1:10000/devstoreaccount1/testing/some/file.txt');

        self::assertEquals('some/file.txt', BlobUriParserHelper::getBlobName($uri));

        $uri = new Uri('http://127.0.0.1:10000/devstoreaccount1/testing/some/deep/file.txt');

        self::assertEquals('some/deep/file.txt', BlobUriParserHelper::getBlobName($uri));
    }

    #[Test]
    public function get_blob_name_throws_if_it_is_not_a_valid_blob_uri(): void
    {
        $uri = new Uri('http://127.0.0.1:10000');

        $this->expectException(InvalidBlobUriException::class);

        BlobUriParserHelper::getBlobName($uri);
    }

    #[Test]
    public function get_account_name_works(): void
    {
        $uri = new Uri('https://testing.blob.core.windows.net/container/blob');

        self::assertSame('testing', BlobUriParserHelper::getAccountName($uri));
    }

    #[Test]
    public function get_account_name_works_for_dev_account(): void
    {
        $uri = new Uri('http://127.0.0.1:10000/devstoreaccount1/container/blob');

        self::assertSame('devstoreaccount1', BlobUriParserHelper::getAccountName($uri));
    }
}
