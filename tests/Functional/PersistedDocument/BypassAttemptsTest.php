<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Tests\Functional\PersistedDocument;

use Overblog\GraphQLBundle\Request\Executor;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\File\UploadedFile;

use function hash;
use function http_build_query;
use function json_encode;
use function sprintf;
use function str_repeat;

use const UPLOAD_ERR_OK;

/**
 * Ways to have a document executed that is not registered. All of them get the same answer, to the byte.
 */
final class BypassAttemptsTest extends PersistedDocumentTestCase
{
    private const AD_HOC = 'mutation { increment }';
    private const JSON = 'application/json';
    private const FORM = 'application/x-www-form-urlencoded';
    private const MULTIPART = 'multipart/form-data';

    #[DataProvider('requests')]
    public function testRejected(string $method, array $urlParams, ?string $contentType, string|array $body, array $files = []): void
    {
        $client = self::client('enforce');
        $client->request(
            $method,
            '/?'.http_build_query($urlParams),
            is_array($body) ? $body : [],
            $files,
            null === $contentType ? [] : ['CONTENT_TYPE' => $contentType],
            is_array($body) ? null : $body
        );

        $this->assertRejected($client->getResponse());
        // nor is the schema built
        /** @var Executor $requestExecutor */
        $requestExecutor = static::getContainer()->get('overblog_graphql.request_executor');
        $this->assertSame([], (fn () => $this->schemas)->call($requestExecutor));
    }

    public static function requests(): iterable
    {
        $adHoc = self::AD_HOC;
        $id = self::hash('Increment');
        $adHocHash = hash('sha256', $adHoc);
        $json = static fn (mixed $params): string => (string) json_encode($params);
        $extensions = static fn (string $hash): string => (string) json_encode(self::apollo($hash)['extensions']);

        // documents without reference
        yield 'GET, query' => ['GET', ['query' => '{ adHoc: hello }'], null, []];
        yield 'GET, mutation' => ['GET', ['query' => $adHoc], null, []];
        yield 'GET, JSON body' => ['GET', [], self::JSON, $json(['query' => $adHoc])];
        yield 'POST, URL' => ['POST', ['query' => $adHoc], null, []];
        yield 'POST, JSON' => ['POST', [], self::JSON, $json(['query' => $adHoc])];
        yield 'POST, JSON with charset' => ['POST', [], self::JSON.'; charset=utf-8', $json(['query' => $adHoc])];
        yield 'POST, form' => ['POST', [], self::FORM, ['query' => $adHoc]];
        yield 'POST, multipart' => ['POST', [], self::MULTIPART, ['query' => $adHoc]];
        yield 'POST, application/graphql' => ['POST', [], 'application/graphql', $adHoc];
        yield 'POST, unknown content type' => ['POST', [], 'text/plain', $json(['query' => $adHoc])];
        yield 'registered document without its ID' => ['POST', [], self::JSON, $json(['query' => self::document('Increment')])];
        yield 'list of operations' => ['POST', [], self::JSON, $json([['query' => $adHoc]])];
        yield 'GET, application/graphql' => ['GET', [], 'application/graphql', '{ adHoc: hello }'];
        yield 'syntax error' => ['POST', [], self::JSON, $json(['query' => '{'])];
        yield 'introspection' => ['POST', [], self::JSON, $json(['query' => '{ __schema { types { name } } }'])];
        yield 'nothing' => ['POST', [], self::JSON, $json(['variables' => ['a' => 1]])];
        yield 'nothing at all' => ['GET', [], null, []];

        // references of nothing
        yield 'unknown hash' => ['POST', [], self::JSON, $json(self::apollo($adHocHash))];
        yield 'unknown ID' => ['POST', [], self::JSON, $json(['documentId' => 'unknown'])];
        yield 'unknown hash, GET' => ['GET', ['extensions' => $extensions($adHocHash)], null, []];
        yield 'ID of another schema' => ['POST', [], self::JSON, $json(['documentId' => self::hash('InternalOnly', 'internal')])];
        yield 'hash of another schema' => ['POST', [], self::JSON, $json(self::apollo(self::hash('InternalOnly', 'internal')))];
        yield 'empty ID' => ['POST', [], self::JSON, $json(['documentId' => ''])];
        yield 'long ID' => ['POST', [], self::JSON, $json(['documentId' => str_repeat('a', 100000)])];
        yield 'ID as an array' => ['POST', [], self::JSON, $json(['documentId' => [$id]])];
        yield 'ID as an array, URL' => ['POST', ['documentId' => [$id]], null, []];
        yield 'ID as a number' => ['POST', [], self::JSON, '{"documentId": 0}'];
        yield 'ID as a boolean' => ['POST', [], self::JSON, '{"documentId": true}'];
        yield 'ID with a line feed' => ['POST', [], self::JSON, $json(['documentId' => $id."\n"])];
        yield 'ID with a null byte' => ['POST', [], self::JSON, $json(['documentId' => "hello.v1\0"])];
        yield 'path' => ['POST', [], self::JSON, $json(['documentId' => '../../manifest/web.json'])];
        yield 'opaque ID in the format of Apollo' => ['POST', [], self::JSON, $json(self::apollo('increment.v1'))];
        foreach ([2, 0, '1', 1.5, true, null] as $version) {
            yield sprintf('version %s', $json($version)) => ['POST', [], self::JSON, $json(self::apollo($id, $version))];
        }
        yield 'version missing' => ['POST', [], self::JSON, $json(['extensions' => ['persistedQuery' => ['sha256Hash' => $id]]])];
        yield 'hash missing' => ['POST', [], self::JSON, $json(['extensions' => ['persistedQuery' => ['version' => 1]]])];
        yield 'hash as an array' => ['POST', [], self::JSON, $json(['extensions' => ['persistedQuery' => ['version' => 1, 'sha256Hash' => [$id]]]])];
        yield 'persistedQuery as a string' => ['POST', [], self::JSON, $json(['extensions' => ['persistedQuery' => $id]])];
        yield 'extensions as invalid JSON' => ['GET', ['extensions' => '{'], null, []];

        // documents next to a reference
        foreach (['with its hash' => $adHocHash, 'with the hash of a registered document' => $id] as $name => $hash) {
            yield 'document '.$name => ['POST', [], self::JSON, $json(self::apollo($hash) + ['query' => $adHoc.' '])];
            yield 'document '.$name.', ID' => ['POST', [], self::JSON, $json(['documentId' => $hash, 'query' => $adHoc])];
            yield 'document in the URL, hash in the body '.$name => ['POST', ['query' => $adHoc], self::JSON, $json(self::apollo($hash))];
            yield 'document in the URL, ID in the body '.$name => ['POST', ['query' => $adHoc], self::JSON, $json(['documentId' => $hash])];
            yield 'hash in the URL, document in the body '.$name => ['POST', ['extensions' => $extensions($hash)], self::JSON, $json(['query' => $adHoc])];
            yield 'ID in the URL, document in the body '.$name => ['POST', ['documentId' => $hash], self::JSON, $json(['query' => $adHoc])];
            yield 'ID in the URL, application/graphql '.$name => ['POST', ['documentId' => $hash], 'application/graphql', $adHoc];
        }
        yield 'opaque ID and its document' => ['POST', [], self::JSON, $json(['documentId' => 'increment.v1', 'query' => self::document('IncrementMobile', 'mobile')])];
        yield 'document as an array' => ['POST', [], self::JSON, $json(['query' => [$adHoc]])];
        yield 'document as an array, URL' => ['GET', ['query' => [$adHoc]], null, []];
        yield 'document as an array with an ID' => ['POST', [], self::JSON, $json(['documentId' => $id, 'query' => [$adHoc]])];
        yield 'different references' => ['POST', [], self::JSON, $json(['documentId' => $id] + self::apollo(self::hash('Hello')))];
        yield 'different references, URL and body' => ['POST', ['documentId' => $id], self::JSON, $json(self::apollo(self::hash('Hello')))];
        yield 'known and unknown references' => ['POST', [], self::JSON, $json(['documentId' => $id] + self::apollo($adHocHash))];

        // duplicate keys: the last one is the one that counts, whether there is a document is still checked
        yield 'duplicate query' => ['POST', [], self::JSON, sprintf('{"documentId": "%s", "query": "", "query": "%s"}', $id, $adHoc)];
        yield 'duplicate ID' => ['POST', [], self::JSON, sprintf('{"documentId": "%s", "documentId": "unknown"}', $id)];

        // uploads
        $file = static fn (): array => ['0' => new UploadedFile(__FILE__, 'a.txt', 'text/plain', UPLOAD_ERR_OK, true)];
        $operations = static fn (array $operations, array $map): array => ['operations' => $json($operations), 'map' => $json($map)];
        yield 'operations' => ['POST', [], self::MULTIPART, $operations(['query' => $adHoc, 'variables' => ['file' => null]], ['0' => ['variables.file']]), $file()];
        yield 'operations and an ID next to them' => ['POST', [], self::MULTIPART, $operations(['query' => $adHoc, 'variables' => ['file' => null]], ['0' => ['variables.file']]) + ['documentId' => $id], $file()];
        yield 'operations and an ID in the URL' => ['POST', ['documentId' => $id], self::MULTIPART, $operations(['query' => $adHoc, 'variables' => ['file' => null]], ['0' => ['variables.file']]), $file()];
        yield 'map before operations' => ['POST', [], self::MULTIPART, ['map' => $json(['0' => ['variables.file']]), 'operations' => $json(['query' => $adHoc]), 'query' => $adHoc], $file()];
        yield 'file as the document' => ['POST', [], self::MULTIPART, $operations(['query' => null], ['0' => ['query']]), $file()];
        yield 'file as the document with an ID' => ['POST', [], self::MULTIPART, $operations(['documentId' => $id, 'query' => null], ['0' => ['query']]), $file()];
        yield 'file as the ID' => ['POST', [], self::MULTIPART, $operations(['documentId' => null], ['0' => ['documentId']]), $file()];
        yield 'file as the hash' => ['POST', [], self::MULTIPART, $operations(self::apollo(''), ['0' => ['extensions.persistedQuery.sha256Hash']]), $file()];
    }

    public function testSchemasDoNotShareTheirDocuments(): void
    {
        $client = self::client('enforce');

        foreach ([self::hash('Increment'), 'increment.v1', self::hash('Items')] as $id) {
            $this->assertRejected(self::postJson($client, ['documentId' => $id], '/graphql/internal'));
        }
        // the same document in both, and the same ID for different documents
        $id = self::hash('Hello');
        $this->assertBody(['data' => ['hello' => 'world']], self::postJson($client, ['documentId' => $id]));
        $this->assertBody(['data' => ['hello' => 42]], self::postJson($client, ['documentId' => $id], '/graphql/internal'));
        $this->assertBody(['data' => ['mobile' => 'world']], self::postJson($client, ['documentId' => 'hello.v1']));
        $this->assertBody(['data' => ['other' => 42]], self::postJson($client, ['documentId' => 'hello.v1'], '/graphql/internal'));
        // the schema is named explicitly
        $this->assertRejected(self::postJson($client, ['query' => self::AD_HOC], '/graphql/default'));
    }

    public function testAnEmptyDocumentInTheUrlDoesNotReplaceTheRegisteredOne(): void
    {
        $response = self::postJson(self::client('enforce'), ['documentId' => 'hello.v1', 'query' => self::AD_HOC], '/?query=');
        $this->assertBody(['data' => ['mobile' => 'world']], $response);
        $this->assertSame(0, self::$increments);
    }

    /**
     * The endpoint for batches does not read the URL.
     */
    public function testBatch(): void
    {
        $queries = [
            ['query' => self::AD_HOC],
            ['query' => [self::AD_HOC]],
            ['query' => 1],
            [],
            ['documentId' => 'unknown'],
            ['documentId' => ['increment.v1']],
            ['documentId' => 'increment.v1', 'query' => self::AD_HOC],
            ['documentId' => self::hash('InternalOnly', 'internal')],
            self::apollo(hash('sha256', self::AD_HOC)) + ['query' => self::AD_HOC],
            self::apollo(self::hash('Increment')) + ['query' => self::AD_HOC],
            self::apollo(self::hash('Increment'), 2),
        ];
        $rejection = '{"id":null,"payload":'.self::REJECTION.'}';
        $client = self::client('enforce');

        $response = self::postJson($client, $queries, '/batch?query='.self::AD_HOC.'&documentId=increment.v1');
        $this->assertSame('['.$rejection.str_repeat(','.$rejection, count($queries) - 1).']', $response->getContent());
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(0, self::$increments);

        foreach (['[1]', '["'.self::AD_HOC.'"]', '[null]'] as $body) {
            $this->assertSame(400, self::postJson($client, $body, '/batch')->getStatusCode());
        }
        // one operation is not a batch
        $this->assertSame(400, self::postJson($client, ['query' => self::AD_HOC], '/batch')->getStatusCode());
        $this->assertSame(0, self::$increments);
    }
}
