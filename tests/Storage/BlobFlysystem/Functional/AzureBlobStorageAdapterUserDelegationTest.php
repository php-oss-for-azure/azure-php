<?php

declare(strict_types=1);

namespace AzureOss\Tests\Storage\BlobFlysystem\Functional;

use AzureOss\Identity\AccessToken;
use AzureOss\Identity\TokenCredential;
use AzureOss\Identity\TokenRequestContext;
use AzureOss\Storage\Blob\BlobContainerClient;
use AzureOss\Storage\Blob\Exceptions\BlobStorageException;
use AzureOss\Storage\BlobFlysystem\AzureBlobStorageAdapter;
use AzureOss\Tests\Storage\TestServer;
use GuzzleHttp\Psr7\Query;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Server\Server;
use League\Flysystem\Config;
use League\Flysystem\UnableToGenerateTemporaryUrl;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AzureBlobStorageAdapterUserDelegationTest extends TestCase
{
    protected function setUp(): void
    {
        TestServer::start();
    }

    protected function tearDown(): void
    {
        TestServer::stop();
    }

    #[Test]
    public function temporary_url_with_entra_id_credential_is_signed_with_a_user_delegation_key(): void
    {
        Server::enqueue([$this->keyResponse('+1 day')]);

        $url = new Uri($this->adapter()->temporaryUrl('report.pdf', new \DateTimeImmutable('+15 minutes'), new Config));

        $requests = Server::received();
        self::assertCount(1, $requests);
        self::assertSame('POST', $requests[0]->getMethod());
        self::assertSame('/devstoreaccount1/', $requests[0]->getUri()->getPath());
        self::assertSame(['restype' => 'service', 'comp' => 'userdelegationkey'], Query::parse($requests[0]->getUri()->getQuery()));
        self::assertSame('Bearer test-token', $requests[0]->getHeaderLine('Authorization'));

        $query = Query::parse($url->getQuery());
        self::assertSame('/devstoreaccount1/test-container/tenant-a/report.pdf', $url->getPath());
        self::assertSame('11111111-1111-1111-1111-111111111111', $query['skoid'] ?? null);
        self::assertSame('22222222-2222-2222-2222-222222222222', $query['sktid'] ?? null);
        self::assertSame('r', $query['sp'] ?? null);
        self::assertSame('b', $query['sr'] ?? null);
        self::assertArrayHasKey('sig', $query);
    }

    #[Test]
    public function the_key_is_requested_a_day_beyond_the_url_and_reused(): void
    {
        Server::enqueue([$this->keyResponse('+1 day'), new Response(501)]);

        $adapter = $this->adapter();
        $adapter->temporaryUrl('a.pdf', new \DateTimeImmutable('+15 minutes'), new Config);
        $adapter->temporaryUrl('b.pdf', new \DateTimeImmutable('+2 hours'), new Config(['permissions' => 'cw']));

        $requests = Server::received();
        self::assertCount(1, $requests);

        $body = new \SimpleXMLElement((string) $requests[0]->getBody());
        self::assertFalse(isset($body->Start));
        self::assertEqualsWithDelta(time() + 86400 + 900, (new \DateTimeImmutable((string) $body->Expiry))->getTimestamp(), 60);
    }

    #[Test]
    public function urls_with_the_same_lifetime_reuse_the_key(): void
    {
        Server::enqueue([$this->keyResponse('+3 days'), new Response(501)]);

        $adapter = $this->adapter();
        $expiresAt = new \DateTimeImmutable('+2 days');
        $adapter->temporaryUrl('a.pdf', $expiresAt, new Config);
        $adapter->temporaryUrl('b.pdf', $expiresAt, new Config);
        usleep(1_100_000);
        $adapter->temporaryUrl('c.pdf', new \DateTimeImmutable('+2 days'), new Config);

        self::assertCount(1, Server::received());
    }

    #[Test]
    public function a_url_that_expires_with_the_key_reuses_it(): void
    {
        $expiresAt = (new \DateTimeImmutable('+2 days'))->setTime(12, 0, 0, 999_999);
        Server::enqueue([$this->keyResponse($expiresAt->format('Y-m-d\TH:i:sP')), new Response(501)]);

        $adapter = $this->adapter();
        $adapter->temporaryUrl('a.pdf', $expiresAt, new Config);
        $adapter->temporaryUrl('b.pdf', $expiresAt, new Config);

        self::assertCount(1, Server::received());
    }

    #[Test]
    public function the_key_is_never_requested_for_longer_than_seven_days(): void
    {
        Server::enqueue([$this->keyResponse('+7 days')]);

        $this->adapter()->temporaryUrl('a.pdf', new \DateTimeImmutable('+6 days 23 hours'), new Config);

        $body = new \SimpleXMLElement((string) Server::received()[0]->getBody());
        $expiry = (new \DateTimeImmutable((string) $body->Expiry))->getTimestamp();
        self::assertLessThan(time() + 7 * 86400, $expiry);
        self::assertGreaterThanOrEqual(time() + 7 * 86400 - 3600, $expiry);
    }

    #[Test]
    public function a_new_key_is_requested_when_a_url_outlives_the_key(): void
    {
        Server::enqueue([$this->keyResponse('+1 day'), $this->keyResponse('+4 days')]);

        $adapter = $this->adapter();
        $adapter->temporaryUrl('a.pdf', new \DateTimeImmutable('+15 minutes'), new Config);
        $url = new Uri($adapter->temporaryUrl('b.pdf', new \DateTimeImmutable('+3 days'), new Config));

        $requests = Server::received();
        self::assertCount(2, $requests);

        $body = new \SimpleXMLElement((string) $requests[1]->getBody());
        self::assertEqualsWithDelta(time() + 4 * 86400, (new \DateTimeImmutable((string) $body->Expiry))->getTimestamp(), 60);
        self::assertArrayHasKey('ske', Query::parse($url->getQuery()));
    }

    #[Test]
    public function temporary_url_cannot_outlive_seven_days(): void
    {
        Server::enqueue([new Response(501)]);

        try {
            $this->adapter()->temporaryUrl('a.pdf', new \DateTimeImmutable('+8 days'), new Config);

            self::fail('Expected a URL that is valid for 8 days to fail.');
        } catch (UnableToGenerateTemporaryUrl $e) {
            self::assertStringContainsString('at most 7 days', $e->getMessage());
        }

        self::assertCount(0, Server::received());
    }

    #[Test]
    public function temporary_url_keeps_clear_of_the_seven_day_limit(): void
    {
        Server::enqueue([new Response(501)]);

        try {
            $this->adapter()->temporaryUrl('a.pdf', new \DateTimeImmutable('+7 days'), new Config);

            self::fail('Expected a URL that is valid for exactly 7 days to fail.');
        } catch (UnableToGenerateTemporaryUrl $e) {
            self::assertStringContainsString('less 5 minutes', $e->getMessage());
        }

        self::assertCount(0, Server::received());
    }

    #[Test]
    public function a_url_just_inside_the_limit_gets_a_key_that_expires_with_it(): void
    {
        Server::enqueue([$this->keyResponse('+7 days -6 minutes')]);

        $this->adapter()->temporaryUrl('a.pdf', new \DateTimeImmutable('+7 days -6 minutes'), new Config);

        $body = new \SimpleXMLElement((string) Server::received()[0]->getBody());
        $expiry = (new \DateTimeImmutable((string) $body->Expiry))->getTimestamp();
        self::assertLessThanOrEqual(time() + 7 * 86400 - 300, $expiry);
        self::assertGreaterThanOrEqual(time() + 7 * 86400 - 420, $expiry);
    }

    #[Test]
    public function a_refused_key_request_is_reported_as_a_temporary_url_failure(): void
    {
        Server::enqueue([
            new Response(403, ['x-ms-error-code' => 'AuthorizationPermissionMismatch', 'Content-Type' => 'application/xml'], '<?xml version="1.0" encoding="utf-8"?><Error><Code>AuthorizationPermissionMismatch</Code><Message>This request is not authorized to perform this operation using this permission.</Message></Error>'),
        ]);

        try {
            $this->adapter()->temporaryUrl('a.pdf', new \DateTimeImmutable('+15 minutes'), new Config);

            self::fail('Expected the refused key request to fail.');
        } catch (UnableToGenerateTemporaryUrl $e) {
            self::assertInstanceOf(BlobStorageException::class, $e->getPrevious());
        }
    }

    #[Test]
    public function a_failing_credential_is_reported_as_a_temporary_url_failure(): void
    {
        $credential = new class implements TokenCredential
        {
            public function getToken(TokenRequestContext $context): AccessToken
            {
                throw new \RuntimeException('No token today.');
            }
        };
        $adapter = new AzureBlobStorageAdapter(
            new BlobContainerClient(new Uri(Server::$url.'devstoreaccount1/test-container'), $credential),
        );

        try {
            $adapter->temporaryUrl('a.pdf', new \DateTimeImmutable('+15 minutes'), new Config);

            self::fail('Expected the failing credential to fail the temporary URL.');
        } catch (UnableToGenerateTemporaryUrl $e) {
            self::assertSame('No token today.', $e->getPrevious()?->getMessage());
        }
    }

    #[Test]
    public function a_custom_domain_fails_without_requesting_a_key(): void
    {
        Server::enqueue([new Response(501)]);

        $adapter = new AzureBlobStorageAdapter(
            new BlobContainerClient(new Uri('https://files.example.com/test-container'), $this->credential()),
        );

        try {
            $adapter->temporaryUrl('a.pdf', new \DateTimeImmutable('+15 minutes'), new Config);

            self::fail('Expected a custom domain to fail.');
        } catch (UnableToGenerateTemporaryUrl $e) {
            self::assertStringContainsString('does not name the storage account', $e->getMessage());
        }

        self::assertCount(0, Server::received());
    }

    private function adapter(): AzureBlobStorageAdapter
    {
        return new AzureBlobStorageAdapter(
            new BlobContainerClient(new Uri(Server::$url.'devstoreaccount1/test-container'), $this->credential()),
            'tenant-a',
        );
    }

    private function credential(): TokenCredential
    {
        return new class implements TokenCredential
        {
            public function getToken(TokenRequestContext $context): AccessToken
            {
                return new AccessToken('test-token', new \DateTimeImmutable('+1 hour'), 'Bearer');
            }
        };
    }

    private function keyResponse(string $expiresOn): Response
    {
        $start = gmdate('Y-m-d\TH:i:s\Z');
        $expiry = (new \DateTimeImmutable($expiresOn))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');

        return new Response(200, ['Content-Type' => 'application/xml'], <<<XML
            <?xml version="1.0" encoding="utf-8"?>
            <UserDelegationKey>
                <SignedOid>11111111-1111-1111-1111-111111111111</SignedOid>
                <SignedTid>22222222-2222-2222-2222-222222222222</SignedTid>
                <SignedStart>{$start}</SignedStart>
                <SignedExpiry>{$expiry}</SignedExpiry>
                <SignedService>b</SignedService>
                <SignedVersion>2026-06-06</SignedVersion>
                <Value>a2V5</Value>
            </UserDelegationKey>
            XML);
    }
}
