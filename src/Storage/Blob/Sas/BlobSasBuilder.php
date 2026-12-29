<?php

declare(strict_types=1);

namespace AzureOss\Storage\Blob\Sas;

use AzureOss\Storage\Blob\BlobServiceClient;
use AzureOss\Storage\Blob\Exceptions\UnableToGenerateSasException;
use AzureOss\Storage\Blob\Models\UserDelegationKey;
use AzureOss\Storage\Common\ApiVersion;
use AzureOss\Storage\Common\Auth\StorageSharedKeyCredential;
use AzureOss\Storage\Common\Helpers\DateHelper;
use AzureOss\Storage\Common\Sas\SasIpRange;
use AzureOss\Storage\Common\Sas\SasProtocol;
use GuzzleHttp\Psr7\Query;

/**
 * Builds an Azure Blob Storage service shared access signature (SAS).
 */
final class BlobSasBuilder
{
    private string $version;

    private string $containerName;

    private \DateTimeInterface $expiresOn;

    private ?string $blobName = null;

    private ?\DateTimeInterface $startsOn = null;

    private ?string $permissions = null;

    private ?string $identifier = null;

    private ?string $cacheControl = null;

    private ?string $contentDisposition = null;

    private ?string $contentEncoding = null;

    private ?string $contentLanguage = null;

    private ?string $contentType = null;

    private ?string $encryptionScope = null;

    private ?SasIpRange $ipRange = null;

    private ?string $snapshot = null;

    private ?string $blobVersionId = null;

    private ?SasProtocol $protocol = null;

    private ?string $delegatedUserObjectId = null;

    private ?string $preauthorizedAgentObjectId = null;

    private ?string $correlationId = null;

    /**
     * Query parameters that belong to a SAS, as opposed to those that address a resource, such as `snapshot`.
     *
     * @internal
     */
    public const QUERY_PARAMETERS = [
        'sv', 'ss', 'srt', 'sp', 'st', 'se', 'spr', 'sip', 'si', 'sr', 'sig', 'ses', 'sdd',
        'skoid', 'sktid', 'skt', 'ske', 'sks', 'skv', 'saoid', 'suoid', 'scid', 'skdutid', 'sduoid',
        'srh', 'srq', 'rscc', 'rscd', 'rsce', 'rscl', 'rsct',
    ];

    /** First service version whose user delegation string-to-sign has the fields this builder signs. */
    private const MINIMUM_USER_DELEGATION_VERSION = '2026-04-06';

    /** Creates an empty blob service SAS builder. */
    public static function new(): self
    {
        return new self;
    }

    /** Sets the container name included in the canonical signed resource. */
    public function setContainerName(string $value): BlobSasBuilder
    {
        $this->containerName = $value;

        return $this;
    }

    /** Sets the blob name, or omits it to create a container SAS. */
    public function setBlobName(?string $value): BlobSasBuilder
    {
        $this->blobName = $value !== '' ? $value : null;

        return $this;
    }

    /** Sets the instant at which the SAS expires. */
    public function setExpiresOn(\DateTimeInterface $value): self
    {
        $this->expiresOn = $value;

        return $this;
    }

    /** Sets the operations permitted by the SAS. */
    public function setPermissions(string|BlobSasPermissions|BlobContainerSasPermissions $value): self
    {
        $this->permissions = (string) $value;

        return $this;
    }

    /** Associates the SAS with a stored access policy identifier. */
    public function setIdentifier(string $value): self
    {
        $this->identifier = $value;

        return $this;
    }

    /** Sets the earliest instant at which the SAS is valid. */
    public function setStartsOn(\DateTimeInterface $value): self
    {
        $this->startsOn = $value;

        return $this;
    }

    /** Overrides the Cache-Control response header for requests using the SAS. */
    public function setCacheControl(string $value): self
    {
        $this->cacheControl = $value;

        return $this;
    }

    /** Overrides the Content-Disposition response header for requests using the SAS. */
    public function setContentDisposition(string $value): self
    {
        $this->contentDisposition = $value;

        return $this;
    }

    /** Overrides the Content-Encoding response header for requests using the SAS. */
    public function setContentEncoding(string $value): self
    {
        $this->contentEncoding = $value;

        return $this;
    }

    /** Overrides the Content-Language response header for requests using the SAS. */
    public function setContentLanguage(string $value): self
    {
        $this->contentLanguage = $value;

        return $this;
    }

    /** Overrides the Content-Type response header for requests using the SAS. */
    public function setContentType(string $value): self
    {
        $this->contentType = $value;

        return $this;
    }

    /** Sets the encryption scope required for requests authorized by the SAS. */
    public function setEncryptionScope(string $value): self
    {
        $this->encryptionScope = $value;

        return $this;
    }

    /** Restricts requests to the specified source IP address or range. */
    public function setIPRange(SasIpRange $value): self
    {
        $this->ipRange = $value;

        return $this;
    }

    /** Sets the opaque snapshot identifier for a snapshot-specific SAS. */
    public function setSnapshot(?string $value): self
    {
        $this->snapshot = $value !== '' ? $value : null;

        if ($this->snapshot !== null) {
            $this->blobVersionId = null;
        }

        return $this;
    }

    /** Sets the opaque blob version identifier for a version-specific SAS. */
    public function setBlobVersionId(?string $value): self
    {
        $this->blobVersionId = $value !== '' ? $value : null;

        if ($this->blobVersionId !== null) {
            $this->snapshot = null;
        }

        return $this;
    }

    /** Restricts requests to HTTPS, or permits both HTTPS and HTTP. */
    public function setProtocol(SasProtocol $value): self
    {
        $this->protocol = $value;

        return $this;
    }

    /** Sets the Storage service version signed by the SAS. */
    public function setVersion(string $value): self
    {
        $this->version = $value;

        return $this;
    }

    /**
     * Binds a user delegation SAS to a Microsoft Entra user: only requests that also carry a bearer token
     * for the user with this object ID are authorized.
     */
    public function setDelegatedUserObjectId(string $value): self
    {
        $this->delegatedUserObjectId = $value;

        return $this;
    }

    /**
     * Sets the object ID of a Microsoft Entra security principal that the owner of the user delegation key
     * authorizes to perform the action granted by the SAS, without a further permission check on that principal.
     */
    public function setPreauthorizedAgentObjectId(string $value): self
    {
        $this->preauthorizedAgentObjectId = $value;

        return $this;
    }

    /** Sets a GUID that the storage audit logs record for requests made with a user delegation SAS. */
    public function setCorrelationId(string $value): self
    {
        $this->correlationId = $value;

        return $this;
    }

    /**
     * Signs and returns the service SAS query string without a leading question mark.
     *
     * @throws UnableToGenerateSasException When required state is missing, a value holds a line break, or the builder
     *                                      holds a property that only a user delegation SAS supports.
     */
    public function build(StorageSharedKeyCredential $sharedKeyCredential): string
    {
        $this->validateState();

        foreach ([
            'delegated user object ID' => $this->delegatedUserObjectId,
            'preauthorized agent object ID' => $this->preauthorizedAgentObjectId,
            'correlation ID' => $this->correlationId,
        ] as $name => $value) {
            if ($value !== null) {
                throw new UnableToGenerateSasException("A {$name} requires a user delegation SAS.");
            }
        }

        $values = $this->signedValues();

        $stringToSign = [
            $this->permissions,
            $values['st'],
            $values['se'],
            $this->getCanonicalizedResource($sharedKeyCredential->accountName),
            $this->identifier,
            $values['sip'],
            $values['spr'],
            $values['sv'],
            $values['sr'],
            $values['snapshotOrVersion'],
            $this->encryptionScope,
            $this->cacheControl,
            $this->contentDisposition,
            $this->contentEncoding,
            $this->contentLanguage,
            $this->contentType,
        ];
        $signature = urlencode($sharedKeyCredential->computeHMACSHA256(self::joinStringToSign($stringToSign)));

        return $this->buildQuery($values, $signature, ['si' => $this->identifier]);
    }

    /**
     * Signs and returns a user delegation SAS query string without a leading question mark.
     *
     * A user delegation SAS is secured with Microsoft Entra ID credentials instead of the account key.
     *
     * @param  UserDelegationKey  $userDelegationKey  Key returned by {@see BlobServiceClient::getUserDelegationKey()}.
     * @param  string  $accountName  Name of the storage account that issued the key.
     *
     * @throws UnableToGenerateSasException When required state is missing, a stored access policy identifier is set, a value
     *                                      holds a line break, the key value is not Base64, or the signed service version
     *                                      is older than 2026-04-06.
     */
    public function buildWithUserDelegationKey(UserDelegationKey $userDelegationKey, string $accountName): string
    {
        if ($this->identifier !== null) {
            throw new UnableToGenerateSasException('A user delegation SAS cannot use a stored access policy identifier.');
        }

        $this->validateState();

        $values = $this->signedValues();

        // The fields of the string-to-sign differ per service version, and an older version would get a signature the service rejects.
        if (strcmp($values['sv'], self::MINIMUM_USER_DELEGATION_VERSION) < 0) {
            throw new UnableToGenerateSasException(sprintf(
                'A user delegation SAS requires service version %s or later, got %s.',
                self::MINIMUM_USER_DELEGATION_VERSION,
                $values['sv'],
            ));
        }

        $signedKeyStart = DateHelper::formatAs8601Zulu($userDelegationKey->signedStartsOn);
        $signedKeyExpiry = DateHelper::formatAs8601Zulu($userDelegationKey->signedExpiresOn);

        // Field order of the user delegation string-to-sign for service version 2026-04-06 and later.
        $stringToSign = [
            $this->permissions,
            $values['st'],
            $values['se'],
            $this->getCanonicalizedResource($accountName),
            $userDelegationKey->signedObjectId,
            $userDelegationKey->signedTenantId,
            $signedKeyStart,
            $signedKeyExpiry,
            $userDelegationKey->signedService,
            $userDelegationKey->signedVersion,
            $this->preauthorizedAgentObjectId,
            null, // agent object ID, for accounts with a hierarchical namespace only
            $this->correlationId,
            $userDelegationKey->signedDelegatedUserTenantId,
            $this->delegatedUserObjectId,
            $values['sip'],
            $values['spr'],
            $values['sv'],
            $values['sr'],
            $values['snapshotOrVersion'],
            $this->encryptionScope,
            null, // signed request headers
            null, // signed request query parameters
            $this->cacheControl,
            $this->contentDisposition,
            $this->contentEncoding,
            $this->contentLanguage,
            $this->contentType,
        ];
        $stringToSign = self::joinStringToSign($stringToSign);

        $key = base64_decode($userDelegationKey->value, true);
        if ($key === false || $key === '') {
            throw new UnableToGenerateSasException('The user delegation key value is not valid Base64.');
        }

        $signature = urlencode(base64_encode(hash_hmac('sha256', $stringToSign, $key, true)));

        return $this->buildQuery($values, $signature, [
            'skoid' => $userDelegationKey->signedObjectId,
            'sktid' => $userDelegationKey->signedTenantId,
            'skt' => $signedKeyStart,
            'ske' => $signedKeyExpiry,
            'sks' => $userDelegationKey->signedService,
            'skv' => $userDelegationKey->signedVersion,
            'saoid' => $this->preauthorizedAgentObjectId,
            'scid' => $this->correlationId,
            'skdutid' => $userDelegationKey->signedDelegatedUserTenantId,
            'sduoid' => $this->delegatedUserObjectId,
        ]);
    }

    /**
     * @param  list<?string>  $fields
     *
     * @throws UnableToGenerateSasException When a field holds a line break, which would shift the fields that follow it.
     */
    private static function joinStringToSign(array $fields): string
    {
        $fields = array_map(static fn (?string $field): string => urldecode($field ?? ''), $fields);

        foreach ($fields as $field) {
            if (str_contains($field, "\n")) {
                throw new UnableToGenerateSasException('A value signed by the SAS cannot contain a line break.');
            }
        }

        return implode("\n", $fields);
    }

    /**
     * @return array{st: ?string, se: string, sv: string, sr: string, sip: ?string, spr: ?string, snapshotOrVersion: ?string}
     */
    private function signedValues(): array
    {
        return [
            'st' => $this->startsOn !== null ? DateHelper::formatAs8601Zulu($this->startsOn) : null,
            'se' => DateHelper::formatAs8601Zulu($this->expiresOn),
            'sv' => $this->version ?? ApiVersion::latestGA()->value,
            'sr' => match (true) {
                $this->blobName === null => 'c',
                $this->blobVersionId !== null => 'bv',
                $this->snapshot !== null => 'bs',
                default => 'b',
            },
            'sip' => $this->ipRange !== null ? (string) $this->ipRange : null,
            'spr' => $this->protocol?->value,
            'snapshotOrVersion' => $this->snapshot ?? $this->blobVersionId,
        ];
    }

    /**
     * @param  array{st: ?string, se: string, sv: string, sr: string, sip: ?string, spr: ?string, snapshotOrVersion: ?string}  $values
     * @param  array<string, ?string>  $credentialParameters
     */
    private function buildQuery(array $values, string $signature, array $credentialParameters): string
    {
        return Query::build(array_filter([
            'st' => $values['st'],
            'se' => $values['se'],
            'sv' => $values['sv'],
            'sr' => $values['sr'],
            'sip' => $values['sip'],
            'sig' => $signature,
            'spr' => $values['spr'],
            'sp' => $this->permissions,
            ...$credentialParameters,
            'rscc' => $this->cacheControl,
            'rscd' => $this->contentDisposition,
            'rsce' => $this->contentEncoding,
            'rscl' => $this->contentLanguage,
            'rsct' => $this->contentType,
            'ses' => $this->encryptionScope,
        ], fn (?string $value) => $value !== null), false);
    }

    /**
     * Ensures the builder contains the minimum state required to sign a SAS.
     *
     * @throws UnableToGenerateSasException
     */
    private function validateState(): void
    {
        if (! isset($this->containerName) || $this->containerName === '') {
            throw new UnableToGenerateSasException('A container name is required to generate a SAS.');
        }

        if ($this->identifier !== null) {
            return;
        }

        if (! isset($this->expiresOn)) {
            throw new UnableToGenerateSasException(
                'An expiration time is required to generate a SAS without a stored access policy identifier.',
            );
        }

        if ($this->permissions === null) {
            throw new UnableToGenerateSasException(
                'Permissions are required to generate a SAS without a stored access policy identifier.',
            );
        }
    }

    private function getCanonicalizedResource(string $accountName): string
    {
        $resource = "/blob/$accountName/$this->containerName";

        if ($this->blobName !== null) {
            $resource .= "/$this->blobName";
        }

        return $resource;
    }
}
