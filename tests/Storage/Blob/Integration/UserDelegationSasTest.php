<?php

declare(strict_types=1);

namespace AzureOss\Tests\Storage\Blob\Integration;

use AzureOss\Identity\ClientSecretCredential;
use AzureOss\Storage\Blob\BlobClient;
use AzureOss\Storage\Blob\BlobContainerClient;
use AzureOss\Storage\Blob\BlobServiceClient;
use AzureOss\Storage\Blob\Models\BlobGetUserDelegationKeyOptions;
use AzureOss\Storage\Blob\Models\UserDelegationKey;
use AzureOss\Storage\Blob\Sas\BlobContainerSasPermissions;
use AzureOss\Storage\Blob\Sas\BlobSasBuilder;
use AzureOss\Storage\Blob\Sas\BlobSasPermissions;
use AzureOss\Tests\Storage\CreatesTempContainers;
use AzureOss\Tests\Storage\RetryableAssertions;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class UserDelegationSasTest extends TestCase
{
    use CreatesTempContainers, RetryableAssertions;

    #[Test]
    public function blob_user_delegation_sas_can_upload_a_blob(): void
    {
        $key = $this->userDelegationKey();
        $container = $this->tempContainer('user-delegation-');
        $blobClient = $container->getBlobClient('upload.txt');

        $sas = $blobClient->generateUserDelegationSasUri(
            BlobSasBuilder::new()
                ->setPermissions(new BlobSasPermissions(create: true, write: true))
                ->setExpiresOn(new \DateTimeImmutable('+15 minutes')),
            $key,
        );

        // Azure can transiently reject signed requests while the SAS becomes available.
        self::assertEventuallySucceeds(
            callback: function () use ($sas): void {
                (new BlobClient($sas))->upload('uploaded with a user delegation SAS');
            },
            maxAttempts: 30,
        );

        self::assertSame('uploaded with a user delegation SAS', $blobClient->downloadStreaming()->content->getContents());
    }

    #[Test]
    public function container_user_delegation_sas_can_list_blobs(): void
    {
        $key = $this->userDelegationKey();
        $container = $this->tempContainer('user-delegation-');
        $container->getBlobClient('listed.txt')->upload('listed');

        $sas = $container->generateUserDelegationSasUri(
            BlobSasBuilder::new()
                ->setPermissions(new BlobContainerSasPermissions(list: true))
                ->setExpiresOn(new \DateTimeImmutable('+15 minutes')),
            $key,
        );

        $names = [];
        self::assertEventuallySucceeds(
            callback: function () use ($sas, &$names): void {
                $names = array_map(fn ($blob) => $blob->name, iterator_to_array((new BlobContainerClient($sas))->getBlobs()));
            },
            maxAttempts: 30,
        );
        self::assertSame(['listed.txt'], $names);
    }

    private function userDelegationKey(): UserDelegationKey
    {
        $tenantId = self::getRequiredEnvironmentVariable('AZURE_TENANT_ID');
        $clientId = self::getRequiredEnvironmentVariable('AZURE_CLIENT_ID');
        $clientSecret = self::getRequiredEnvironmentVariable('AZURE_CLIENT_SECRET');

        $service = new BlobServiceClient(
            $this->service()->uri,
            new ClientSecretCredential($tenantId, $clientId, $clientSecret),
        );

        return $service->getUserDelegationKey(new BlobGetUserDelegationKeyOptions(new \DateTimeImmutable('+1 hour')));
    }
}
