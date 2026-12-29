<?php

declare(strict_types=1);

namespace AzureOss\Tests\Storage\BlobFlysystem\Integration;

use AzureOss\Identity\ClientSecretCredential;
use AzureOss\Storage\Blob\BlobContainerClient;
use AzureOss\Storage\BlobFlysystem\AzureBlobStorageAdapter;
use AzureOss\Tests\Storage\CreatesTempContainers;
use League\Flysystem\Config;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class EntraIdCopyTest extends TestCase
{
    use CreatesTempContainers;

    #[Test]
    public function copy_with_client_secret_credential_copies_the_blob(): void
    {
        $adapter = $this->entraIdAdapter();

        $adapter->write('source.txt', 'contents to be copied', new Config);
        $adapter->copy('source.txt', 'destination.txt', new Config);

        self::assertTrue($adapter->fileExists('source.txt'));
        self::assertSame('contents to be copied', $adapter->read('destination.txt'));
    }

    #[Test]
    public function move_with_client_secret_credential_moves_the_blob(): void
    {
        $adapter = $this->entraIdAdapter();

        $adapter->write('source.txt', 'contents to be moved', new Config);
        $adapter->move('source.txt', 'destination.txt', new Config);

        self::assertFalse($adapter->fileExists('source.txt'));
        self::assertSame('contents to be moved', $adapter->read('destination.txt'));
    }

    private function entraIdAdapter(): AzureBlobStorageAdapter
    {
        $tenantId = self::getRequiredEnvironmentVariable('AZURE_TENANT_ID');
        $clientId = self::getRequiredEnvironmentVariable('AZURE_CLIENT_ID');
        $clientSecret = self::getRequiredEnvironmentVariable('AZURE_CLIENT_SECRET');

        $container = $this->tempContainer('flysystem-entra-');

        return new AzureBlobStorageAdapter(
            new BlobContainerClient(
                $container->uri,
                new ClientSecretCredential($tenantId, $clientId, $clientSecret),
            ),
        );
    }
}
