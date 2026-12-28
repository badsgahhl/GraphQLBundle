<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Tests\Functional\PersistedDocument;

use GraphQL\Error\UserError;
use Overblog\GraphQLBundle\Tests\Functional\TestCase;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\Response;

use function file_get_contents;
use function hash;
use function is_string;
use function json_decode;
use function json_encode;
use function sprintf;
use function str_contains;

abstract class PersistedDocumentTestCase extends TestCase
{
    protected const TEST_CASE = 'persistedDocuments';
    protected const REJECTION = '{"errors":[{"message":"The request is not valid.","extensions":{"code":"BAD_REQUEST"}}]}';

    /** Number of times a mutation was executed. */
    public static int $increments = 0;

    protected function setUp(): void
    {
        parent::setUp();
        self::$increments = 0;
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        unset($_SERVER['GRAPHQL_PERSISTED_MODE'], $_ENV['GRAPHQL_PERSISTED_MODE']);
    }

    /**
     * Called by the schema.
     */
    public static function increment(): int
    {
        return ++self::$increments;
    }

    /**
     * Called by the schema.
     */
    public static function throwUserError(string $message): void
    {
        throw new UserError($message);
    }

    protected static function client(string $mode, string $testCase = self::TEST_CASE): KernelBrowser
    {
        static::ensureKernelShutdown();
        $_SERVER['GRAPHQL_PERSISTED_MODE'] = $_ENV['GRAPHQL_PERSISTED_MODE'] = $mode;
        $client = static::createClient(['test_case' => $testCase]);
        // the document cache of the tests lives in the container
        $client->disableReboot();

        return $client;
    }

    /**
     * @return array<string, string>
     */
    protected static function manifest(string $name): array
    {
        return json_decode((string) file_get_contents(sprintf('%s/../App/config/persistedDocuments/manifest/%s.json', __DIR__, $name)), true);
    }

    protected static function document(string $operationName, string $manifest = 'web'): string
    {
        foreach (self::manifest($manifest) as $document) {
            if (str_contains($document, ' '.$operationName.' ') || str_contains($document, ' '.$operationName.'(')) {
                return $document;
            }
        }

        throw new RuntimeException(sprintf('No operation "%s".', $operationName));
    }

    protected static function hash(string $operationName, string $manifest = 'web'): string
    {
        return hash('sha256', self::document($operationName, $manifest));
    }

    /**
     * @param mixed $version
     */
    protected static function apollo(string $hash, $version = 1): array
    {
        return ['extensions' => ['persistedQuery' => ['version' => $version, 'sha256Hash' => $hash]]];
    }

    /**
     * @param array|string $body
     */
    protected static function postJson(KernelBrowser $client, $body, string $uri = '/'): Response
    {
        $client->request('POST', $uri, [], [], ['CONTENT_TYPE' => 'application/json'], is_string($body) ? $body : (string) json_encode($body));

        return $client->getResponse();
    }

    protected static function get(KernelBrowser $client, array $params, string $uri = '/'): Response
    {
        foreach ($params as $name => $value) {
            $params[$name] = is_string($value) ? $value : (string) json_encode($value);
        }
        $client->request('GET', $uri, $params);

        return $client->getResponse();
    }

    protected static function decodeError(Response $response): string
    {
        $body = json_decode((string) $response->getContent(), true);
        static::assertArrayHasKey('errors', $body);

        return $body['errors'][0]['message'];
    }

    protected static function assertBody(array $expected, Response $response, int $status = 200): void
    {
        static::assertSame($expected, json_decode((string) $response->getContent(), true), (string) $response->getContent());
        static::assertSame($status, $response->getStatusCode());
    }

    protected static function assertRejected(Response $response, int $status = 400, string $content = self::REJECTION): void
    {
        static::assertSame($content, $response->getContent());
        static::assertSame($status, $response->getStatusCode());
        static::assertSame('application/json', $response->headers->get('Content-Type'));
        static::assertSame(0, self::$increments);
    }
}
