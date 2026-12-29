<?php

declare(strict_types=1);

namespace AzureOss\Storage\Blob\Models;

/**
 * Configures the delete of a single blob in a blob batch.
 */
final class BatchDeleteBlobOptions
{
    /**
     * @param  BlobRequestConditions|null  $conditions  Conditions the blob must meet to be deleted.
     * @param  DeleteSnapshotsOption|null  $snapshotsOption  How to treat the blob's snapshots; required to delete a blob that has snapshots.
     * @param  string|null  $versionId  Deletes this version of the blob instead of the current one.
     * @param  string|null  $snapshot  Deletes this snapshot of the blob instead of the base blob. Cannot be combined with `$versionId`.
     */
    public function __construct(
        public ?BlobRequestConditions $conditions = null,
        public ?DeleteSnapshotsOption $snapshotsOption = null,
        public ?string $versionId = null,
        public ?string $snapshot = null,
    ) {}
}
