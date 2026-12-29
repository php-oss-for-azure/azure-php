<?php

declare(strict_types=1);

namespace AzureOss\Storage\File\Share\Sas;

use AzureOss\Storage\Common\ApiVersion;
use AzureOss\Storage\Common\Auth\StorageSharedKeyCredential;
use AzureOss\Storage\Common\Helpers\DateHelper;
use AzureOss\Storage\Common\Sas\SasIpRange;
use AzureOss\Storage\Common\Sas\SasProtocol;
use AzureOss\Storage\File\Share\Exceptions\UnableToGenerateSasException;
use AzureOss\Storage\File\Share\Models\UserDelegationKey;
use AzureOss\Storage\File\Share\ShareServiceClient;
use GuzzleHttp\Psr7\Query;

/**
 * Builds an Azure Files service shared access signature (SAS).
 */
final class ShareSasBuilder
{
    private string $version;

    private string $shareName;

    private \DateTimeInterface $expiresOn;

    private ?string $filePath = null;

    private ?\DateTimeInterface $startsOn = null;

    private ?string $permissions = null;

    private ?string $identifier = null;

    private ?string $cacheControl = null;

    private ?string $contentDisposition = null;

    private ?string $contentEncoding = null;

    private ?string $contentLanguage = null;

    private ?string $contentType = null;

    private ?SasIpRange $ipRange = null;

    private ?SasProtocol $protocol = null;

    private ?string $delegatedUserObjectId = null;

    /** First service version with a user delegation SAS for Azure Files. */
    private const MINIMUM_USER_DELEGATION_VERSION = '2025-07-05';

    /** Creates an empty file share service SAS builder. */
    public static function new(): self
    {
        return new self;
    }

    /** Sets the share name included in the canonical signed resource. */
    public function setShareName(string $value): self
    {
        $this->shareName = $value;

        return $this;
    }

    /**
     * Sets the file path included in the canonical signed resource.
     *
     * The Azure Files service SAS model distinguishes only share (`sr=s`) and file (`sr=f`)
     * resources. Directory clients therefore stamp their path here using the same file-path
     * semantics that the Azure .NET SDK uses.
     */
    public function setFilePath(?string $value): self
    {
        $this->filePath = $value !== null ? self::normalizePath($value) : null;

        return $this;
    }

    /** Sets the instant at which the SAS expires. */
    public function setExpiresOn(\DateTimeInterface $value): self
    {
        $this->expiresOn = $value;

        return $this;
    }

    /** Sets the operations permitted by the SAS. */
    public function setPermissions(string|ShareSasPermissions|ShareFileSasPermissions $value): self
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

    /** Restricts requests to the specified source IP address or range. */
    public function setIPRange(SasIpRange $value): self
    {
        $this->ipRange = $value;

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
     * Signs and returns the service SAS query string without a leading question mark.
     *
     * @throws UnableToGenerateSasException When required state is missing, a value holds a line break, or a delegated
     *                                      user object ID is set, which only a user delegation SAS supports.
     */
    public function build(StorageSharedKeyCredential $sharedKeyCredential): string
    {
        $this->validateState();

        if ($this->delegatedUserObjectId !== null) {
            throw new UnableToGenerateSasException('A delegated user object ID requires a user delegation SAS.');
        }

        $values = $this->signedValues();

        $signature = urlencode($sharedKeyCredential->computeHMACSHA256(self::joinStringToSign([
            $this->permissions,
            $values['st'],
            $values['se'],
            $this->getCanonicalizedResource($sharedKeyCredential->accountName),
            $this->identifier,
            $values['sip'],
            $values['spr'],
            $values['sv'],
            $this->cacheControl,
            $this->contentDisposition,
            $this->contentEncoding,
            $this->contentLanguage,
            $this->contentType,
        ])));

        return $this->buildQuery($values, $signature, ['si' => $this->identifier]);
    }

    /**
     * Signs and returns a user delegation SAS query string without a leading question mark.
     *
     * A user delegation SAS is secured with Microsoft Entra ID credentials instead of the account key.
     *
     * @param  UserDelegationKey  $userDelegationKey  Key returned by {@see ShareServiceClient::getUserDelegationKey()}.
     * @param  string  $accountName  Name of the storage account that issued the key.
     *
     * @throws UnableToGenerateSasException When required state is missing, a stored access policy identifier is set, a value
     *                                      holds a line break, the key value is not Base64, or the signed service version
     *                                      is older than 2025-07-05.
     */
    public function buildWithUserDelegationKey(UserDelegationKey $userDelegationKey, string $accountName): string
    {
        if ($this->identifier !== null) {
            throw new UnableToGenerateSasException('A user delegation SAS cannot use a stored access policy identifier.');
        }

        $this->validateState();

        $values = $this->signedValues();

        if (strcmp($values['sv'], self::MINIMUM_USER_DELEGATION_VERSION) < 0) {
            throw new UnableToGenerateSasException(sprintf(
                'A user delegation SAS requires service version %s or later, got %s.',
                self::MINIMUM_USER_DELEGATION_VERSION,
                $values['sv'],
            ));
        }

        $signedKeyStart = DateHelper::formatAs8601Zulu($userDelegationKey->signedStartsOn);
        $signedKeyExpiry = DateHelper::formatAs8601Zulu($userDelegationKey->signedExpiresOn);

        $stringToSign = self::joinStringToSign([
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
            $userDelegationKey->signedDelegatedUserTenantId,
            $this->delegatedUserObjectId,
            $values['sip'],
            $values['spr'],
            $values['sv'],
            $this->cacheControl,
            $this->contentDisposition,
            $this->contentEncoding,
            $this->contentLanguage,
            $this->contentType,
        ]);

        $key = base64_decode($userDelegationKey->value, true);
        if ($key === false) {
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
            'skdutid' => $userDelegationKey->signedDelegatedUserTenantId,
            'sduoid' => $this->delegatedUserObjectId,
        ]);
    }

    /**
     * @return array{st: ?string, se: string, sv: string, sr: string, sip: ?string, spr: ?string}
     */
    private function signedValues(): array
    {
        return [
            'st' => $this->startsOn !== null ? DateHelper::formatAs8601Zulu($this->startsOn) : null,
            'se' => DateHelper::formatAs8601Zulu($this->expiresOn),
            'sv' => $this->version ?? ApiVersion::latestGA()->value,
            'sr' => $this->filePath === null ? 's' : 'f',
            'sip' => $this->ipRange !== null ? (string) $this->ipRange : null,
            'spr' => $this->protocol?->value,
        ];
    }

    /**
     * @param  array{st: ?string, se: string, sv: string, sr: string, sip: ?string, spr: ?string}  $values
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
        ], static fn (?string $value): bool => $value !== null), false);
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
     * Ensures the builder contains the minimum state required to sign a SAS.
     *
     * @throws UnableToGenerateSasException
     */
    private function validateState(): void
    {
        if (! isset($this->shareName) || $this->shareName === '') {
            throw new UnableToGenerateSasException('A share name is required to generate a SAS.');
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
        $resource = "/file/$accountName/$this->shareName";

        if ($this->filePath !== null) {
            $resource .= "/$this->filePath";
        }

        return $resource;
    }

    private static function normalizePath(string $value): ?string
    {
        $path = trim(str_replace('\\', '/', $value), '/');

        return $path !== '' ? $path : null;
    }
}
