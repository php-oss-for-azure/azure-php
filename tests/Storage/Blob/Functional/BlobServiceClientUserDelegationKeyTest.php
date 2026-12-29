<?php

declare(strict_types=1);

namespace AzureOss\Tests\Storage\Blob\Functional;

use AzureOss\Storage\Blob\BlobServiceClient;
use AzureOss\Storage\Blob\Models\BlobGetUserDelegationKeyOptions;
use AzureOss\Tests\Storage\TestServer;
use GuzzleHttp\Psr7\Query;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Server\Server;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BlobServiceClientUserDelegationKeyTest extends TestCase
{
    private BlobServiceClient $service;

    protected function setUp(): void
    {
        TestServer::start();

        $this->service = new BlobServiceClient(new Uri(Server::$url.'devstoreaccount1'));
    }

    protected function tearDown(): void
    {
        TestServer::stop();
    }

    #[Test]
    public function it_posts_the_key_validity_and_reads_the_key(): void
    {
        $this->enqueueKeyResponse();

        $key = $this->service->getUserDelegationKey(new BlobGetUserDelegationKeyOptions(
            expiresOn: new \DateTimeImmutable('2026-11-27T11:00:00Z'),
            startsOn: new \DateTimeImmutable('2026-11-27T10:00:00Z'),
        ));

        $requests = Server::received();
        self::assertCount(1, $requests);
        $request = $requests[0];
        self::assertSame('POST', $request->getMethod());
        self::assertSame('/devstoreaccount1/', $request->getUri()->getPath());
        self::assertSame(['restype' => 'service', 'comp' => 'userdelegationkey'], Query::parse($request->getUri()->getQuery()));

        $body = new \SimpleXMLElement((string) $request->getBody());
        self::assertSame('KeyInfo', $body->getName());
        self::assertSame('2026-11-27T10:00:00Z', (string) $body->Start);
        self::assertSame('2026-11-27T11:00:00Z', (string) $body->Expiry);
        self::assertFalse(isset($body->DelegatedUserTid));

        self::assertSame('11111111-1111-1111-1111-111111111111', $key->signedObjectId);
        self::assertSame('a2V5', $key->value);
    }

    #[Test]
    public function it_leaves_the_start_to_the_service_when_none_is_given(): void
    {
        $this->enqueueKeyResponse();

        $this->service->getUserDelegationKey(new BlobGetUserDelegationKeyOptions(new \DateTimeImmutable('2026-11-27T11:00:00Z')));

        $body = new \SimpleXMLElement((string) Server::received()[0]->getBody());
        self::assertFalse(isset($body->Start));
        self::assertSame('2026-11-27T11:00:00Z', (string) $body->Expiry);
    }

    #[Test]
    public function it_requests_a_key_for_a_delegated_user_tenant(): void
    {
        $this->enqueueKeyResponse();

        $this->service->getUserDelegationKey(new BlobGetUserDelegationKeyOptions(
            expiresOn: new \DateTimeImmutable('2026-11-27T11:00:00Z'),
            delegatedUserTenantId: '33333333-3333-3333-3333-333333333333',
        ));

        $body = new \SimpleXMLElement((string) Server::received()[0]->getBody());
        self::assertSame('33333333-3333-3333-3333-333333333333', (string) $body->DelegatedUserTid);
    }

    private function enqueueKeyResponse(): void
    {
        Server::enqueue([
            new Response(200, ['Content-Type' => 'application/xml'], <<<'XML'
                <?xml version="1.0" encoding="utf-8"?>
                <UserDelegationKey>
                    <SignedOid>11111111-1111-1111-1111-111111111111</SignedOid>
                    <SignedTid>22222222-2222-2222-2222-222222222222</SignedTid>
                    <SignedStart>2026-11-27T10:00:00Z</SignedStart>
                    <SignedExpiry>2026-11-27T11:00:00Z</SignedExpiry>
                    <SignedService>b</SignedService>
                    <SignedVersion>2026-06-06</SignedVersion>
                    <Value>a2V5</Value>
                </UserDelegationKey>
                XML),
        ]);
    }
}
