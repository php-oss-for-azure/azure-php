<?php

declare(strict_types=1);

namespace AzureOss\Storage\File\Share\Models;

use AzureOss\Storage\File\Share\Exceptions\DeserializationException;
use AzureOss\Storage\File\Share\ShareServiceClient;

/**
 * A key issued to a Microsoft Entra identity for signing user delegation SAS tokens.
 *
 * Obtain one with {@see ShareServiceClient::getUserDelegationKey()}. The
 * constructor is public so an application can cache a key and rebuild it until it expires.
 */
final class UserDelegationKey
{
    public function __construct(
        /** The object ID of the Microsoft Entra identity the key was issued to. */
        public readonly string $signedObjectId,
        /** The tenant ID of the Microsoft Entra identity the key was issued to. */
        public readonly string $signedTenantId,
        /** The instant from which the key is valid. */
        public readonly \DateTimeInterface $signedStartsOn,
        /** The instant at which the key expires. */
        public readonly \DateTimeInterface $signedExpiresOn,
        /** The storage service the key can be used for. */
        public readonly string $signedService,
        /** The service version that issued the key. */
        public readonly string $signedVersion,
        /** The Base64-encoded key used to sign SAS tokens. */
        public readonly string $value,
        /** The tenant ID of the delegated user, when the key was issued for one. */
        public readonly ?string $signedDelegatedUserTenantId = null,
    ) {}

    /**
     * @internal
     */
    public static function fromXml(\SimpleXMLElement $xml): self
    {
        $delegatedUserTenantId = (string) $xml->SignedDelegatedUserTid;

        return new self(
            (string) $xml->SignedOid,
            (string) $xml->SignedTid,
            self::deserializeDate((string) $xml->SignedStart),
            self::deserializeDate((string) $xml->SignedExpiry),
            (string) $xml->SignedService,
            (string) $xml->SignedVersion,
            (string) $xml->Value,
            $delegatedUserTenantId !== '' ? $delegatedUserTenantId : null,
        );
    }

    private static function deserializeDate(string $value): \DateTimeImmutable
    {
        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception $e) {
            throw new DeserializationException('Azure returned a malformed date.', previous: $e);
        }
    }
}
