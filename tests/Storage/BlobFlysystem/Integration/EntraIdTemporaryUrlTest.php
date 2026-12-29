<?php

declare(strict_types=1);

namespace AzureOss\Tests\Storage\BlobFlysystem\Integration;

use AzureOss\Identity\ClientSecretCredential;
use AzureOss\Storage\Blob\BlobClient;
use AzureOss\Storage\Blob\BlobContainerClient;
use AzureOss\Storage\BlobFlysystem\AzureBlobStorageAdapter;
use AzureOss\Tests\Storage\CreatesTempContainers;
use AzureOss\Tests\Storage\RetryableAssertions;
use GuzzleHttp\Psr7\Uri;
use League\Flysystem\Config;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class EntraIdTemporaryUrlTest extends TestCase
{
    use CreatesTempContainers, RetryableAssertions;

    #[Test]
    public function temporary_url_with_client_secret_credential_reads_the_blob(): void
    {
        $tenantId = self::getRequiredEnvironmentVariable('AZURE_TENANT_ID');
        $clientId = self::getRequiredEnvironmentVariable('AZURE_CLIENT_ID');
        $clientSecret = self::getRequiredEnvironmentVariable('AZURE_CLIENT_SECRET');

        $adapter = new AzureBlobStorageAdapter(
            new BlobContainerClient(
                $this->tempContainer('flysystem-entra-')->uri,
                new ClientSecretCredential($tenantId, $clientId, $clientSecret),
            ),
        );
        $adapter->write('report.txt', 'read with a user delegation SAS', new Config);

        $url = $adapter->temporaryUrl('report.txt', new \DateTimeImmutable('+15 minutes'), new Config);

        $contents = null;
        // Azure can transiently reject signed requests while the SAS becomes available.
        self::assertEventuallySucceeds(
            callback: function () use ($url, &$contents): void {
                $contents = (new BlobClient(new Uri($url)))->downloadStreaming()->content->getContents();
            },
            maxAttempts: 30,
        );

        self::assertSame('read with a user delegation SAS', $contents);
    }
}
