---
sidebar_position: 2
title: Generating SAS URLs
---

Use this package to generate Azure Files shared access signature (SAS) URLs.

## What this supports

The current package supports service SAS and user delegation SAS generation for Azure Files resources.

You can generate SAS URLs for:

- A share
- A file

A service SAS requires a shared key credential. With Microsoft Entra ID, generate a user delegation SAS instead. A client created from a SAS-only connection string can use that SAS, but it cannot generate a new one.

## Example

```php
use AzureOss\Storage\File\Share\Sas\ShareFileSasPermissions;
use AzureOss\Storage\File\Share\Sas\ShareSasBuilder;
use AzureOss\Storage\File\Share\ShareServiceClient;

$service = ShareServiceClient::fromConnectionString($_ENV['AZURE_STORAGE_CONNECTION_STRING']);

$file = $service
    ->getShareClient('documents')
    ->getFileClient('reports/2026/summary.txt');

$sasUri = $file->generateSasUri(
    ShareSasBuilder::new()
        ->setPermissions(new ShareFileSasPermissions(read: true))
        ->setExpiresOn(new DateTimeImmutable('+15 minutes')),
);
```

## User delegation SAS (Microsoft Entra ID)

Request a user delegation key with a token credential and sign the SAS with it. The key can sign any number of SAS URLs until it expires, at most seven days ahead, so reuse it instead of requesting one per SAS.

```php
use AzureOss\Identity\DefaultAzureCredential;
use AzureOss\Storage\File\Share\Models\ShareGetUserDelegationKeyOptions;
use AzureOss\Storage\File\Share\Sas\ShareFileSasPermissions;
use AzureOss\Storage\File\Share\Sas\ShareSasBuilder;
use AzureOss\Storage\File\Share\ShareServiceClient;
use GuzzleHttp\Psr7\Uri;

$service = new ShareServiceClient(
    new Uri('https://{account}.file.core.windows.net'),
    new DefaultAzureCredential(),
);

$key = $service->getUserDelegationKey(
    new ShareGetUserDelegationKeyOptions(expiresOn: new DateTimeImmutable('+1 hour')),
);

$sasUri = $service
    ->getShareClient('documents')
    ->getFileClient('reports/2026/summary.txt')
    ->generateUserDelegationSasUri(
        ShareSasBuilder::new()
            ->setPermissions(new ShareFileSasPermissions(read: true))
            ->setExpiresOn(new DateTimeImmutable('+15 minutes')),
        $key,
    );
```

A SAS cannot outlive the key that signs it, and grants at most the permissions the identity holds. Call `setDelegatedUserObjectId()` on the builder to bind the SAS to one Microsoft Entra user.
