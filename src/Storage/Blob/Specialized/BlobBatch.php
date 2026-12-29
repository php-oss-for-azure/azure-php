<?php

declare(strict_types=1);

namespace AzureOss\Storage\Blob\Specialized;

use AzureOss\Storage\Blob\BlobClient;
use AzureOss\Storage\Blob\Models\BatchDeleteBlobOptions;
use AzureOss\Storage\Blob\Models\BlobRequestConditions;
use AzureOss\Storage\Blob\Models\DeleteBlobOptions;
use AzureOss\Storage\Blob\Models\DeleteSnapshotsOption;
use AzureOss\Storage\Blob\Models\RequestConditionSet;
use GuzzleHttp\Psr7\Query;
use GuzzleHttp\Psr7\Request;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\UriInterface;

/**
 * Collects blob operations to submit in a single batch request.
 *
 * Create a batch with `BlobBatchClient::createBatch()`, add operations, and submit it once with
 * `BlobBatchClient::submitBatch()` or `submitBatchAsync()` through a batch client with the same URI
 * and credential. Adding operations makes no service request. The service accepts up to 256
 * operations in one batch.
 */
final class BlobBatch implements \Countable
{
    private const BLOB_SELECTORS = ['snapshot', 'versionid'];

    /** @var list<array{RequestInterface, string, string}> Sub-request, container name and blob name of each operation. */
    private array $operations = [];

    private bool $submitted = false;

    /**
     * @param  BlobBatchClient  $client  Batch client whose URI, scope and credential the operations use.
     */
    public function __construct(
        private readonly BlobBatchClient $client,
    ) {}

    /**
     * Adds a blob delete to the batch.
     *
     * @param  string  $containerName  Name of the blob's container. A container batch client only accepts its own container.
     * @param  string  $blobName  Name of the blob in the container.
     * @param  BatchDeleteBlobOptions  $options  Conditions, snapshot handling and version or snapshot selection for this blob only.
     *
     * @throws \InvalidArgumentException When a name is empty, the container is not the batch client's container, or both a
     *                                   version and a snapshot are selected.
     * @throws \LogicException When the batch has already been submitted.
     */
    public function deleteBlob(string $containerName, string $blobName, BatchDeleteBlobOptions $options = new BatchDeleteBlobOptions): void
    {
        $this->assertNotSubmitted();

        if ($containerName === '') {
            throw new \InvalidArgumentException('Container name cannot be empty.');
        }

        $blobName = ltrim($blobName, '/');

        if ($blobName === '') {
            throw new \InvalidArgumentException('Blob name cannot be empty.');
        }

        if ($options->versionId !== null && $options->snapshot !== null) {
            throw new \InvalidArgumentException('A blob delete can select a version or a snapshot, not both.');
        }

        $scopeUri = $this->client->uri;
        $path = rtrim($scopeUri->getPath(), '/').'/';

        if ($this->client->containerName === null) {
            $path .= $containerName.'/';
        } elseif ($containerName !== $this->client->containerName) {
            throw new \InvalidArgumentException(sprintf(
                'Container "%s" is not the container "%s" of the batch client.',
                $containerName,
                $this->client->containerName,
            ));
        }

        $selectors = array_filter(
            ['snapshot' => $options->snapshot, 'versionid' => $options->versionId],
            static fn (?string $value): bool => $value !== null && $value !== '',
        );

        $this->add(
            $containerName,
            $blobName,
            self::withQuery($scopeUri->withPath($path.$blobName), $scopeUri->getQuery(), $selectors),
            $options->conditions,
            $options->snapshotsOption,
        );
    }

    /**
     * Adds a blob delete to the batch for a blob given by its URI.
     *
     * @param  BlobClient|UriInterface  $blob  URI of a blob in the batch client's scope, or a blob client for it. A `snapshot` or
     *                                         `versionid` in the URI selects that snapshot or version; any other query string, such
     *                                         as a SAS, is replaced by the batch client's.
     * @param  DeleteBlobOptions  $options  Conditions and snapshot handling for this blob only.
     *
     * @throws \InvalidArgumentException When the URI is outside the batch client's scope or does not name a blob.
     * @throws \LogicException When the batch has already been submitted.
     */
    public function deleteBlobByUri(BlobClient|UriInterface $blob, DeleteBlobOptions $options = new DeleteBlobOptions): void
    {
        $this->assertNotSubmitted();

        $uri = $blob instanceof BlobClient ? $blob->uri : $blob;
        $scopeUri = $this->client->uri;
        $scopePath = rtrim($scopeUri->getPath(), '/').'/';

        if ($uri->getAuthority() !== $scopeUri->getAuthority()) {
            throw new \InvalidArgumentException(sprintf('Blob URI "%s" points at a different endpoint than the batch client.', self::describeUri($uri)));
        }

        if (! str_starts_with($uri->getPath(), $scopePath)) {
            throw new \InvalidArgumentException(sprintf(
                'Blob URI "%s" is not in %s.',
                self::describeUri($uri),
                $this->client->containerName !== null ? "container \"{$this->client->containerName}\"" : 'the storage account',
            ));
        }

        $relativePath = rawurldecode(substr($uri->getPath(), strlen($scopePath)));

        if ($this->client->containerName !== null) {
            [$containerName, $blobName] = [$this->client->containerName, $relativePath];
        } else {
            [$containerName, $blobName] = [...explode('/', $relativePath, 2), ''];
        }

        if ($containerName === '' || $blobName === '') {
            throw new \InvalidArgumentException(sprintf('URI "%s" does not name a blob.', self::describeUri($uri)));
        }

        $query = Query::parse($uri->getQuery());
        $selectors = [];

        foreach (self::BLOB_SELECTORS as $name) {
            if (is_string($query[$name] ?? null) && $query[$name] !== '') {
                $selectors[$name] = $query[$name];
            }
        }

        $this->add(
            $containerName,
            $blobName,
            self::withQuery($uri, $scopeUri->getQuery(), $selectors),
            $options->conditions,
            $options->snapshotsOption,
        );
    }

    /** Returns the number of operations in the batch. */
    public function count(): int
    {
        return count($this->operations);
    }

    /**
     * Marks the batch as submitted and returns its operations for the batch client to send.
     *
     * @internal
     *
     * @return non-empty-list<array{RequestInterface, string, string}> Sub-request, container name and blob name of each operation.
     *
     * @throws \InvalidArgumentException When the batch is empty, was already submitted, or belongs to a client with another URI or credential.
     */
    public function submitTo(BlobBatchClient $client): array
    {
        if ($this->submitted) {
            throw new \InvalidArgumentException('The batch has already been submitted.');
        }

        if ((string) $this->client->uri !== (string) $client->uri
            || $this->client->credential !== $client->credential
            || $this->client->containerName !== $client->containerName
        ) {
            throw new \InvalidArgumentException('The batch was created for a batch client with another URI or credential.');
        }

        $this->submitted = true;

        if ($this->operations === []) {
            throw new \InvalidArgumentException('Cannot submit an empty batch.');
        }

        return $this->operations;
    }

    private function assertNotSubmitted(): void
    {
        if ($this->submitted) {
            throw new \LogicException('The batch has already been submitted.');
        }
    }

    private function add(string $containerName, string $blobName, UriInterface $uri, ?BlobRequestConditions $conditions, ?DeleteSnapshotsOption $snapshotsOption): void
    {
        $subRequest = new Request('DELETE', $uri, [
            ...($conditions?->toHeaders('BlobBatch::deleteBlob', RequestConditionSet::ALL) ?? []),
            ...($snapshotsOption === null ? [] : ['x-ms-delete-snapshots' => $snapshotsOption->value]),
        ]);

        $this->operations[] = [$subRequest, $containerName, $blobName];
    }

    /**
     * Sets the query of a sub-request URI to the batch client's query, such as its SAS, followed by the blob selectors.
     *
     * Selectors are sent unencoded, as the service expects them.
     *
     * @param  array<string, string>  $selectors
     */
    private static function withQuery(UriInterface $uri, string $scopeQuery, array $selectors): UriInterface
    {
        $parts = $scopeQuery === '' ? [] : [$scopeQuery];

        foreach ($selectors as $name => $value) {
            $parts[] = "{$name}={$value}";
        }

        return $uri->withQuery(implode('&', $parts));
    }

    private static function describeUri(UriInterface $uri): string
    {
        return (string) $uri->withQuery('')->withFragment('');
    }
}
