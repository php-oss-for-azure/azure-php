<?php

declare(strict_types=1);

namespace AzureOss\Tests\Storage\File\Share\Functional;

use AzureOss\Identity\AccessToken;
use AzureOss\Identity\TokenCredential;
use AzureOss\Identity\TokenRequestContext;
use AzureOss\Storage\File\Share\Exceptions\ShareStorageException;
use AzureOss\Storage\File\Share\Models\ShareGetUserDelegationKeyOptions;
use AzureOss\Storage\File\Share\ShareServiceClient;
use AzureOss\Tests\Storage\TestServer;
use GuzzleHttp\Psr7\Query;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Server\Server;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ShareServiceClientUserDelegationKeyTest extends TestCase
{
    private ShareServiceClient $service;

    protected function setUp(): void
    {
        TestServer::start();

        $credential = new class implements TokenCredential
        {
            public function getToken(TokenRequestContext $context): AccessToken
            {
                return new AccessToken('test-token', new \DateTimeImmutable('+1 hour'), 'Bearer');
            }
        };

        $this->service = new ShareServiceClient(new Uri(Server::$url.'devstoreaccount1'), $credential);
    }

    protected function tearDown(): void
    {
        TestServer::stop();
    }

    #[Test]
    public function it_posts_the_key_validity_and_reads_the_key(): void
    {
        $this->enqueueKeyResponse();

        $key = $this->service->getUserDelegationKey(new ShareGetUserDelegationKeyOptions(
            expiresOn: new \DateTimeImmutable('2026-11-27T11:00:00Z'),
            startsOn: new \DateTimeImmutable('2026-11-27T10:00:00Z'),
            delegatedUserTenantId: '33333333-3333-3333-3333-333333333333',
        ));

        $requests = Server::received();
        self::assertCount(1, $requests);
        $request = $requests[0];
        self::assertSame('POST', $request->getMethod());
        self::assertSame('/devstoreaccount1/', $request->getUri()->getPath());
        self::assertSame(['restype' => 'service', 'comp' => 'userdelegationkey'], Query::parse($request->getUri()->getQuery()));
        self::assertSame('Bearer test-token', $request->getHeaderLine('Authorization'));
        self::assertSame('backup', $request->getHeaderLine('x-ms-file-request-intent'));

        $body = new \SimpleXMLElement((string) $request->getBody());
        self::assertSame('KeyInfo', $body->getName());
        self::assertSame('2026-11-27T10:00:00Z', (string) $body->Start);
        self::assertSame('2026-11-27T11:00:00Z', (string) $body->Expiry);
        self::assertSame('33333333-3333-3333-3333-333333333333', (string) $body->DelegatedUserTid);

        self::assertSame('11111111-1111-1111-1111-111111111111', $key->signedObjectId);
        self::assertSame('f', $key->signedService);
        self::assertSame('a2V5', $key->value);
    }

    #[Test]
    public function it_leaves_the_start_and_tenant_out_when_none_is_given(): void
    {
        $this->enqueueKeyResponse();

        $this->service->getUserDelegationKey(new ShareGetUserDelegationKeyOptions(new \DateTimeImmutable('2026-11-27T11:00:00Z')));

        $body = new \SimpleXMLElement((string) Server::received()[0]->getBody());
        self::assertFalse(isset($body->Start));
        self::assertFalse(isset($body->DelegatedUserTid));
        self::assertSame('2026-11-27T11:00:00Z', (string) $body->Expiry);
    }

    #[Test]
    public function a_refused_request_throws_a_share_storage_exception(): void
    {
        Server::enqueue([
            new Response(403, ['x-ms-error-code' => 'AuthorizationPermissionMismatch', 'x-ms-request-id' => 'request-1', 'Content-Type' => 'application/xml'], '<?xml version="1.0" encoding="utf-8"?><Error><Code>AuthorizationPermissionMismatch</Code><Message>This request is not authorized to perform this operation using this permission.</Message></Error>'),
        ]);

        try {
            $this->service->getUserDelegationKey(new ShareGetUserDelegationKeyOptions(new \DateTimeImmutable('2026-11-27T11:00:00Z')));

            self::fail('Expected the refused request to fail.');
        } catch (ShareStorageException $e) {
            self::assertSame('AuthorizationPermissionMismatch', $e->errorCodeValue);
            self::assertSame(403, $e->statusCode);
        }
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
                    <SignedService>f</SignedService>
                    <SignedVersion>2026-06-06</SignedVersion>
                    <Value>a2V5</Value>
                </UserDelegationKey>
                XML),
        ]);
    }
}
