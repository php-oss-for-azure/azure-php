---
sidebar_position: 2
title: Shared access signature (SAS)
---

import SasAuthorizePage from '@site/src/components/docs/authorize/SasAuthorizePage';

<SasAuthorizePage
  supportsGeneration={true}
  usingIntro="This SDK supports SAS authentication."
  usingScopes={[
    {
      title: 'Single blob (Blob SAS URL)',
      code: `
<?php

use AzureOss\\Storage\\Blob\\BlobClient;
use GuzzleHttp\\Psr7\\Uri;

$blob = new BlobClient(new Uri(getenv('AZURE_BLOB_SAS_URL')));
$content = $blob->downloadStreaming()->content->getContents();
`,
    },
    {
      title: 'Container (Container SAS URL)',
      code: `
<?php

use AzureOss\\Storage\\Blob\\BlobContainerClient;
use GuzzleHttp\\Psr7\\Uri;

$container = new BlobContainerClient(new Uri(getenv('AZURE_BLOB_CONTAINER_SAS_URL')));

foreach ($container->getBlobs() as $item) {
    echo $item->name.PHP_EOL;
}
`,
    },
  ]}
  connectionStringIntro="If your connection string contains `SharedAccessSignature=...`, `BlobServiceClient::fromConnectionString()` uses it for authentication."
  connectionStringEnvExample={`
AZURE_STORAGE_CONNECTION_STRING="DefaultEndpointsProtocol=https;AccountName=...;EndpointSuffix=core.windows.net;SharedAccessSignature=sv=...&ss=...&srt=...&sp=...&se=...&st=...&spr=https&sig=..."
`}
  connectionStringPhpExample={`
<?php

use AzureOss\\Storage\\Blob\\BlobServiceClient;

$service = BlobServiceClient::fromConnectionString(
    getenv('AZURE_STORAGE_CONNECTION_STRING')
);
`}
  endpointUrlIntro="You can also create a service client from a SAS endpoint URL by including the SAS query string in the URI."
  endpointUrlPhpExample={`
<?php

use AzureOss\\Storage\\Blob\\BlobServiceClient;
use GuzzleHttp\\Psr7\\Uri;

$endpoint = new Uri(getenv('AZURE_BLOB_SAS_ENDPOINT')); // https://{account}.blob.core.windows.net/?sv=...&sig=...
$service = new BlobServiceClient($endpoint);
`}
  serviceClientUsagePhpExample={`
$container = $service->getContainerClient('quickstart');
$blob = $container->getBlobClient('hello.txt');

$content = $blob->downloadStreaming()->content->getContents();
`}
  generationIntro="A service SAS or an account SAS requires a shared key credential. With Microsoft Entra ID, generate a user delegation SAS instead."
  generationSections={[
    {
      title: 'Generate a blob SAS URL',
      code: `
<?php

use AzureOss\\Storage\\Blob\\BlobServiceClient;
use AzureOss\\Storage\\Blob\\Sas\\BlobSasBuilder;

$service = BlobServiceClient::fromConnectionString(getenv('AZURE_STORAGE_CONNECTION_STRING'));
$blob = $service->getContainerClient('quickstart')->getBlobClient('hello.txt');

$blobSas = $blob->generateSasUri(
    BlobSasBuilder::new()
        ->setPermissions('r')
        ->setExpiresOn(new \\DateTimeImmutable('+15 minutes'))
);
`,
    },
    {
      title: 'Generate a container SAS URL',
      code: `
use AzureOss\\Storage\\Blob\\Sas\\BlobSasBuilder;

$container = $service->getContainerClient('quickstart');

$containerSas = $container->generateSasUri(
    BlobSasBuilder::new()
        ->setPermissions('rl')
        ->setExpiresOn(new \\DateTimeImmutable('+15 minutes'))
);
`,
    },
    {
      title: 'Generate a user delegation SAS URL (Microsoft Entra ID)',
      code: `
<?php

use AzureOss\\Identity\\DefaultAzureCredential;
use AzureOss\\Storage\\Blob\\BlobServiceClient;
use AzureOss\\Storage\\Blob\\Models\\BlobGetUserDelegationKeyOptions;
use AzureOss\\Storage\\Blob\\Sas\\BlobSasBuilder;
use GuzzleHttp\\Psr7\\Uri;

$service = new BlobServiceClient(
    new Uri('https://{account}.blob.core.windows.net'),
    new DefaultAzureCredential()
);

// The key can sign SAS tokens until it expires, at most seven days ahead. Reuse it rather than requesting one per SAS.
$key = $service->getUserDelegationKey(
    new BlobGetUserDelegationKeyOptions(expiresOn: new \\DateTimeImmutable('+1 hour'))
);

$blob = $service->getContainerClient('uploads')->getBlobClient('video.mp4');

$uploadSas = $blob->generateUserDelegationSasUri(
    BlobSasBuilder::new()
        ->setPermissions('cw')
        ->setExpiresOn(new \\DateTimeImmutable('+15 minutes')),
    $key
);

// A SAS cannot outlive the key that signs it. With a custom domain the account name is not in the URL:
// sign with BlobSasBuilder::buildWithUserDelegationKey($key, $accountName) instead.
`,
    },
    {
      title: 'Generate an account SAS URL',
      code: `
use AzureOss\\Storage\\Common\\Sas\\AccountSasBuilder;
use AzureOss\\Storage\\Common\\Sas\\AccountSasPermissions;
use AzureOss\\Storage\\Common\\Sas\\AccountSasResourceTypes;

$accountSas = $service->generateAccountSasUri(
    AccountSasBuilder::new()
        ->setPermissions(new AccountSasPermissions(list: true, read: true))
        ->setResourceTypes(new AccountSasResourceTypes(service: true, container: true, object: true))
        ->setExpiresOn(new \\DateTimeImmutable('+15 minutes'))
);
`,
    },
  ]}
/>
