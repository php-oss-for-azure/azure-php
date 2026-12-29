---
sidebar_position: 5
title: Delete blobs
---

## Delete A Blob

```php
<?php

use AzureOss\Storage\Blob\BlobServiceClient;

$service = BlobServiceClient::fromConnectionString(getenv('AZURE_STORAGE_CONNECTION_STRING'));
$blob = $service->getContainerClient('my-container')->getBlobClient('hello.txt');

$blob->delete();
```

When snapshots exist, tell Azure whether to delete the base blob together with its snapshots or only the snapshots:

```php
use AzureOss\Storage\Blob\Models\DeleteBlobOptions;
use AzureOss\Storage\Blob\Models\DeleteSnapshotsOption;

$blob->delete(new DeleteBlobOptions(
    snapshotsOption: DeleteSnapshotsOption::INCLUDE_SNAPSHOTS,
));

// Preserve the base blob and delete all of its snapshots instead:
$blob->delete(new DeleteBlobOptions(
    snapshotsOption: DeleteSnapshotsOption::ONLY_SNAPSHOTS,
));
```

## Delete If Exists

```php
$blob->deleteIfExists();
```

Use `deleteIfExists()` when you want idempotent cleanup behavior without handling not-found exceptions.

## Delete Many Blobs In One Request

A batch client deletes many blobs with a single [Blob Batch](https://learn.microsoft.com/rest/api/storageservices/blob-batch) request. The service accepts up to 256 blobs per batch and rejects a larger batch as a whole. Get a batch client from a container client to delete blobs by name:

```php
$container = $service->getContainerClient('my-container');

$container->getBlobBatchClient()->deleteBlobs([
    'hello.txt',
    'reports/2026-09.csv',
]);
```

Get one from the service client to delete blobs across containers. Pass blob URIs or blob clients, because a name alone does not say which container the blob is in:

```php
$service->getBlobBatchClient()->deleteBlobs([
    $service->getContainerClient('my-container')->getBlobClient('hello.txt'),
    $service->getContainerClient('archive')->getBlobClient('2025/report.csv')->uri,
]);
```

A blob client or URI that targets a snapshot or version deletes that snapshot or version. To delete blobs that have snapshots, say what to do with the snapshots of every blob:

```php
use AzureOss\Storage\Blob\Models\DeleteSnapshotsOption;

$container->getBlobBatchClient()->deleteBlobs(['hello.txt', 'draft.txt'], DeleteSnapshotsOption::INCLUDE_SNAPSHOTS);
```

A percent sign followed by two hexadecimal digits in a blob name is read as a percent-encoded character, as it is by `getBlobClient()`: `50%25off.txt` deletes the blob named `50%off.txt`.

## Delete Blobs With Their Own Options

Create a batch to give each blob its own conditions, snapshot handling, or version or snapshot to delete. `deleteBlob()` takes the container name and the blob name:

```php
use AzureOss\Storage\Blob\Models\BatchDeleteBlobOptions;
use AzureOss\Storage\Blob\Models\BlobRequestConditions;
use AzureOss\Storage\Blob\Models\DeleteSnapshotsOption;

$batchClient = $service->getBlobBatchClient();

$batch = $batchClient->createBatch();
$batch->deleteBlob('my-container', 'hello.txt', new BatchDeleteBlobOptions(snapshotsOption: DeleteSnapshotsOption::INCLUDE_SNAPSHOTS));
$batch->deleteBlob('my-container', 'reports/2026-09.csv', new BatchDeleteBlobOptions(conditions: new BlobRequestConditions(leaseId: $leaseId)));
$batch->deleteBlob('archive', 'report.csv', new BatchDeleteBlobOptions(versionId: $versionId));
$batch->deleteBlobByUri($container->getBlobClient('draft.txt'));

$batchClient->submitBatch($batch);
```

A batch from a container batch client only accepts blobs of that container. `deleteBlobByUri()` takes a blob URI or blob client with `DeleteBlobOptions`. `getRequestCount()` returns the number of deletes in the batch.

A batch can be submitted once, through any batch client with the same URI and credential. `deleteBlobsAsync()` and `submitBatchAsync()` send the request asynchronously.

## Handle Failed Deletes

A batch is not atomic, and the service applies its deletes in no guaranteed order. When some blobs cannot be deleted, the others are still deleted and a `BlobBatchException` reports each failed blob with its zero-based position in the batch, its container name and blob name, and its error:

```php
use AzureOss\Storage\Blob\Exceptions\BlobBatchException;

try {
    $container->getBlobBatchClient()->deleteBlobs(['hello.txt', 'missing.txt']);
} catch (BlobBatchException $e) {
    foreach ($e->failures as $failure) {
        echo $failure->index.' '.$failure->blobName.': '.$failure->exception->errorCode?->value.PHP_EOL; // 1 missing.txt: BlobNotFound
    }
}
```

`BlobBatchException` extends `BlobStorageException`. When the service rejects the whole batch, for example because it holds more than 256 deletes, a sub-request is malformed or the batch request is not authorized, a plain `BlobStorageException` is thrown and no blob is deleted.

The client retries a batch whose response was lost. Blobs the first attempt deleted are then reported as failed with `BlobNotFound`.

## Batch Authorization

Every delete in the batch is authorized with the credential or SAS of the client the batch client was created from. A SAS needs Write (`w`) permission for the batch request itself and Delete (`d`) permission for the blobs:

```php
use AzureOss\Storage\Blob\BlobContainerClient;
use AzureOss\Storage\Blob\Sas\BlobContainerSasPermissions;
use AzureOss\Storage\Blob\Sas\BlobSasBuilder;

$sasUri = $container->generateSasUri(
    BlobSasBuilder::new()
        ->setPermissions(new BlobContainerSasPermissions(write: true, delete: true))
        ->setExpiresOn(new \DateTimeImmutable('+1 hour')),
);

(new BlobContainerClient($sasUri))->getBlobBatchClient()->deleteBlobs(['hello.txt']);
```

An account SAS needs the same permissions, with the `container` and `object` resource types.

## Restore A Soft-Deleted Blob

When blob soft delete is enabled for the storage account, restore the blob during its retention period:

```php
$blob->undelete();
```

This restores the soft-deleted blob and all associated soft-deleted snapshots or versions. Calling `undelete()` for an active blob succeeds without changing it.

When blob versioning is enabled, deleting the current blob leaves its previous versions without selecting a current version. List versions with `BlobInclude::VERSIONS`, select the version to recover, and copy that version over the base blob. Calling `undelete()` restores versions that were themselves soft-deleted, but does not promote one to current.
