<?php

declare(strict_types=1);

namespace AzureOss\Storage\File\Share\Models;

/**
 * Configures a request for a user delegation key.
 */
final class ShareGetUserDelegationKeyOptions
{
    /**
     * @param  \DateTimeInterface  $expiresOn  End of the key's validity, at most seven days after the current time.
     * @param  \DateTimeInterface|null  $startsOn  Start of the key's validity; the service uses the current time when null.
     * @param  string|null  $delegatedUserTenantId  Tenant ID of the delegated user, when the key signs a SAS that is bound
     *                                              to a user in another Microsoft Entra tenant than the storage account's.
     */
    public function __construct(
        public \DateTimeInterface $expiresOn,
        public ?\DateTimeInterface $startsOn = null,
        public ?string $delegatedUserTenantId = null,
    ) {}
}
