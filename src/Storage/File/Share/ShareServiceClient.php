<?php

declare(strict_types=1);

namespace AzureOss\Storage\File\Share;

use AzureOss\Identity\TokenCredential;
use AzureOss\Storage\Common\Auth\StorageSharedKeyCredential;
use AzureOss\Storage\Common\Helpers\ConnectionStringHelper;
use AzureOss\Storage\Common\Helpers\HttpRequestHelper;
use AzureOss\Storage\Common\Middleware\ClientFactory;
use AzureOss\Storage\File\Share\Exceptions\DeserializationException;
use AzureOss\Storage\File\Share\Exceptions\InvalidConnectionStringException;
use AzureOss\Storage\File\Share\Exceptions\ShareStorageException;
use AzureOss\Storage\File\Share\Exceptions\ShareStorageExceptionDeserializer;
use AzureOss\Storage\File\Share\Models\ShareClientOptions;
use AzureOss\Storage\File\Share\Models\ShareGetUserDelegationKeyOptions;
use AzureOss\Storage\File\Share\Models\ShareServiceClientOptions;
use AzureOss\Storage\File\Share\Models\UserDelegationKey;
use AzureOss\Storage\File\Share\Requests\KeyInfoBody;
use GuzzleHttp\Client;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\RequestOptions;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;

/**
 * Provides service-level access to file shares in an Azure Storage account.
 */
final class ShareServiceClient
{
    private ?Client $client = null;

    /**
     * @param  UriInterface  $uri  File service endpoint, including any SAS query string.
     * @param  StorageSharedKeyCredential|TokenCredential|null  $credential  Credential used to authorize requests, or null for SAS access.
     * @param  ShareServiceClientOptions  $options  Client transport and service-version options.
     */
    public function __construct(
        public UriInterface $uri,
        public readonly StorageSharedKeyCredential|TokenCredential|null $credential = null,
        private readonly ShareServiceClientOptions $options = new ShareServiceClientOptions,
    ) {
        $this->uri = $uri->withPath(rtrim($uri->getPath(), '/').'/');
    }

    /**
     * Creates a client from an Azure Storage connection string.
     *
     * @throws InvalidConnectionStringException When the connection string does not contain a usable File endpoint and credential.
     */
    public static function fromConnectionString(string $connectionString, ShareServiceClientOptions $options = new ShareServiceClientOptions): self
    {
        $uri = ConnectionStringHelper::getFileEndpoint($connectionString);
        if ($uri === null) {
            throw new InvalidConnectionStringException;
        }

        $sas = ConnectionStringHelper::getSas($connectionString);
        if ($sas !== null) {
            return new self($uri->withQuery($sas), options: $options);
        }

        $accountName = ConnectionStringHelper::getAccountName($connectionString);
        $accountKey = ConnectionStringHelper::getAccountKey($connectionString);
        if ($accountName !== null && $accountKey !== null) {
            return new self($uri, new StorageSharedKeyCredential($accountName, $accountKey), $options);
        }

        throw new InvalidConnectionStringException;
    }

    /** Creates a client for the named file share without making a service request. */
    public function getShareClient(string $shareName): ShareClient
    {
        return new ShareClient(
            $this->uri->withPath($this->uri->getPath().trim($shareName, '/')),
            $this->credential,
            new ShareClientOptions($this->options->httpClientOptions, $this->options->apiVersion),
        );
    }

    /**
     * Gets a key for signing user delegation SAS tokens.
     *
     * The client must authenticate with a Microsoft Entra ID {@see TokenCredential}. A SAS signed with
     * the key grants at most the permissions that identity holds. The key can sign any number of SAS
     * tokens until it expires, so reuse it instead of requesting one per SAS.
     *
     * @throws ShareStorageException When the service refuses the request.
     * @throws DeserializationException When the response cannot be read.
     */
    public function getUserDelegationKey(ShareGetUserDelegationKeyOptions $options): UserDelegationKey
    {
        return $this->getUserDelegationKeyAsync($options)->wait();
    }

    /**
     * Asynchronously gets a key for signing user delegation SAS tokens.
     *
     * @return PromiseInterface<UserDelegationKey, mixed>
     */
    public function getUserDelegationKeyAsync(ShareGetUserDelegationKeyOptions $options): PromiseInterface
    {
        $body = new KeyInfoBody($options->startsOn, $options->expiresOn, $options->delegatedUserTenantId);

        return $this->client()->postAsync($this->uri, [
            RequestOptions::QUERY => [
                'restype' => 'service',
                'comp' => 'userdelegationkey',
            ],
            // Azure Files requires the intent of a request that is authorized with a token.
            RequestOptions::HEADERS => ['x-ms-file-request-intent' => 'backup'],
            RequestOptions::BODY => HttpRequestHelper::xml($body->toXml()),
        ])->then(
            static fn (ResponseInterface $response): UserDelegationKey => UserDelegationKey::fromXml(
                new \SimpleXMLElement($response->getBody()->getContents()),
            ),
        );
    }

    private function client(): Client
    {
        return $this->client ??= (new ClientFactory)->create(
            $this->uri,
            $this->credential,
            new ShareStorageExceptionDeserializer,
            $this->options->httpClientOptions,
            $this->options->apiVersion,
        );
    }
}
