<?php

declare(strict_types=1);

namespace AzureOss\Storage\File\Share\Requests;

use AzureOss\Storage\Common\Helpers\DateHelper;

/**
 * @internal
 */
final class KeyInfoBody
{
    public function __construct(
        public readonly ?\DateTimeInterface $startsOn,
        public readonly \DateTimeInterface $expiresOn,
        public readonly ?string $delegatedUserTenantId = null,
    ) {}

    public function toXml(): \SimpleXMLElement
    {
        $xml = new \SimpleXMLElement('<KeyInfo></KeyInfo>');

        if ($this->startsOn !== null) {
            $xml->addChild('Start', DateHelper::formatAs8601Zulu($this->startsOn));
        }

        $xml->addChild('Expiry', DateHelper::formatAs8601Zulu($this->expiresOn));

        if ($this->delegatedUserTenantId !== null) {
            $xml->addChild('DelegatedUserTid', $this->delegatedUserTenantId);
        }

        return $xml;
    }
}
