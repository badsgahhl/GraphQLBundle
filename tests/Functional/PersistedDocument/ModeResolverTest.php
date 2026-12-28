<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Tests\Functional\PersistedDocument;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

use function json_encode;

final class ModeResolverTest extends PersistedDocumentTestCase
{
    private const CUSTOM = 'persistedDocumentsCustom';
    private const AD_HOC = ['query' => 'mutation { increment }'];
    private const PROXY = '10.0.0.1';

    protected function tearDown(): void
    {
        parent::tearDown();
        Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_HOST);
        Request::setTrustedHosts([]);
    }

    public function testTheModeIsTheOneOfTheRequest(): void
    {
        $client = self::client('enforce', self::CUSTOM);

        foreach (['allow', 'log', 'disabled'] as $i => $mode) {
            $client->setServerParameter('HTTP_X_MODE', $mode);
            $this->assertBody(['data' => ['increment' => $i + 1]], self::postJson($client, self::AD_HOC, '/graphql/header'));
        }
        self::$increments = 0;
        $client->setServerParameter('HTTP_X_MODE', 'enforce');
        $this->assertRejected(self::postJson($client, self::AD_HOC, '/graphql/header'));
        $this->assertBody(['data' => ['hello' => 'world']], self::postJson($client, ['documentId' => self::hash('Hello')], '/graphql/header'));
    }

    public function testCalledOnceForABatch(): void
    {
        $client = self::client('enforce', self::CUSTOM);
        $client->setServerParameter('HTTP_X_MODE', 'allow');
        self::postJson($client, [['documentId' => self::hash('Hello')], ['query' => '{ hello }'], ['documentId' => 'unknown']], '/graphql/header/batch');

        /** @var HeaderModeResolver $resolver */
        $resolver = static::getContainer()->get('app.header_mode_resolver');
        $this->assertSame(1, $resolver->calls);
    }

    /**
     * Closed, but registered documents are still executed.
     */
    #[DataProvider('failures')]
    public function testFailureOfTheResolver(?string $mode, string $schema): void
    {
        $client = self::client('allow', self::CUSTOM);
        if (null !== $mode) {
            $client->setServerParameter('HTTP_X_MODE', $mode);
        }

        $this->assertRejected(self::postJson($client, ['query' => '{ hello }'], '/graphql/'.$schema));
        $this->assertBody(['data' => ['hello' => 'world']], self::postJson($client, ['documentId' => self::hash('Hello')], '/graphql/'.$schema));
    }

    public static function failures(): iterable
    {
        yield 'exception' => ['exception', 'header'];
        yield 'null' => ['null', 'header'];
        yield 'string' => ['string', 'header'];
        yield 'unknown value' => ['open', 'header'];
        yield 'nothing' => [null, 'header'];
        yield 'not a resolver' => [null, 'not_a_resolver'];
    }

    /**
     * With the resolver of the documentation.
     */
    #[DataProvider('hosts')]
    public function testHost(?string $host, bool $open, ?string $forwardedHost = null, bool $trustedProxy = false, array $trustedHosts = []): void
    {
        static::ensureKernelShutdown();
        $kernel = static::bootKernel(['test_case' => self::CUSTOM, 'environment' => 'hosts']);
        Request::setTrustedProxies($trustedProxy ? [self::PROXY] : [], Request::HEADER_X_FORWARDED_HOST);
        Request::setTrustedHosts($trustedHosts);

        $request = Request::create('/graphql/host', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => self::PROXY], (string) json_encode(self::AD_HOC));
        if (null === $host) {
            $request->headers->remove('Host');
            $request->server->set('SERVER_NAME', '');
            $request->server->set('SERVER_ADDR', '');
        } else {
            $request->headers->set('Host', $host);
        }
        if (null !== $forwardedHost) {
            $request->headers->set('X-Forwarded-Host', $forwardedHost);
        }

        $response = $kernel->handle($request);
        if ($open) {
            $this->assertBody(['data' => ['increment' => 1]], $response);
        } else {
            $this->assertSame(0, self::$increments);
            $this->assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
        }
    }

    public static function hosts(): iterable
    {
        yield 'open' => ['apps.example.com', true];
        // the same host, for DNS and for Request::getHost()
        yield 'open, upper case' => ['APPS.example.COM', true];
        yield 'open, port' => ['apps.example.com:8443', true];

        yield 'closed' => ['www.example.com', false];
        yield 'trailing dot' => ['apps.example.com.', false];
        yield 'empty' => ['', false];
        yield 'none' => [null, false];
        yield 'suffix' => ['evil-apps.example.com', false];
        yield 'subdomain' => ['a.apps.example.com', false];
        yield 'prefix' => ['apps.example.com.evil.test', false];
        yield 'user' => ['apps.example.com@www.example.com', false];
        yield 'list' => ['apps.example.com, www.example.com', false];
        yield 'space' => ['apps.example.com www.example.com', false];

        yield 'forwarded host without trusted proxy' => ['www.example.com', false, 'apps.example.com'];
        yield 'forwarded host of a trusted proxy' => ['www.example.com', true, 'apps.example.com', true];
        yield 'closed forwarded host of a trusted proxy' => ['apps.example.com', false, 'www.example.com', true];

        // Nothing in the application can tell: this is why the server must only route known hosts here, and
        // why the proxy must overwrite X-Forwarded-Host.
        yield 'forged host' => ['apps.example.com', true, null, false, ['^www\.example\.com$', '^apps\.example\.com$']];
        yield 'forged host that is not trusted' => ['apps.example.com', false, null, false, ['^www\.example\.com$']];
        yield 'host appended by a proxy that does not overwrite' => ['www.example.com', true, 'apps.example.com, www.example.com', true];
    }
}
