<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Tests\Functional\PersistedDocument;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

use function hash;
use function str_repeat;
use function strtoupper;

final class ModesTest extends PersistedDocumentTestCase
{
    private const NOT_FOUND = ['errors' => [['message' => 'PersistedQueryNotFound', 'extensions' => ['code' => 'PERSISTED_QUERY_NOT_FOUND']]]];
    private const NOT_SUPPORTED = ['errors' => [['message' => 'PersistedQueryNotSupported', 'extensions' => ['code' => 'PERSISTED_QUERY_NOT_SUPPORTED']]]];

    #[DataProvider('activeModes')]
    public function testRegisteredDocumentIsExecuted(string $mode): void
    {
        $client = self::client($mode);

        $this->assertBody(['data' => ['hello' => 'world']], self::postJson($client, self::apollo(self::hash('Hello'))));
        $this->assertBody(['data' => ['hello' => 'world']], self::postJson($client, self::apollo(strtoupper(self::hash('Hello')))));
        $this->assertBody(['data' => ['hello' => 'world']], self::postJson($client, self::apollo('sha256:'.self::hash('Hello'))));
        $this->assertBody(['data' => ['hello' => 'world']], self::get($client, self::apollo(self::hash('Hello'))));
        // in the second manifest
        $this->assertBody(['data' => ['hashed' => 'world']], self::postJson($client, self::apollo(self::hash('HelloMobileHashed', 'mobile'))));
        // with the document
        $this->assertBody(['data' => ['hello' => 'world']], self::postJson($client, self::apollo(self::hash('Hello')) + ['query' => self::document('Hello')]));
    }

    public static function activeModes(): array
    {
        return ['allow' => ['allow'], 'log' => ['log'], 'enforce' => ['enforce']];
    }

    #[DataProvider('activeModes')]
    public function testVariablesAndOperationName(string $mode): void
    {
        $client = self::client($mode);
        $params = self::apollo(self::hash('Greeting')) + ['variables' => ['input' => ['name' => 'you']]];

        $this->assertBody(['data' => ['greeting' => 'Hello you']], self::postJson($client, $params));
        $this->assertBody(['data' => ['greeting' => 'Hello you']], self::get($client, $params));
        $this->assertBody(['data' => ['second' => 'world']], self::postJson($client, self::apollo(self::hash('First')) + ['operationName' => 'Second']));
    }

    #[DataProvider('activeModes')]
    public function testRegisteredMutationIsNotExecutedOverGet(string $mode): void
    {
        $client = self::client($mode);
        $expected = ['errors' => [['message' => 'Can only perform a mutation operation from a POST request.']]];

        $this->assertBody($expected, self::get($client, self::apollo(self::hash('Increment'))), 405);
        $this->assertBody($expected, self::get($client, self::apollo(self::hash('First')) + ['operationName' => 'Third']), 405);
        $client->request('GET', '/batch', [], [], ['CONTENT_TYPE' => 'application/json'], (string) json_encode([self::apollo(self::hash('Increment'))]));
        $this->assertBody($expected, $client->getResponse(), 405);
        $this->assertSame(0, self::$increments);

        $this->assertBody(['data' => ['increment' => 1]], self::postJson($client, self::apollo(self::hash('Increment'))));
    }

    #[DataProvider('tolerantModes')]
    public function testClientsOfApolloFallBackToTheDocument(string $mode): void
    {
        $client = self::client($mode);
        $query = '{ adHoc: hello }';
        $hash = hash('sha256', $query);

        for ($i = 0; $i < 2; ++$i) {
            // sending the hash with the document does not register it
            $this->assertBody(self::NOT_FOUND, self::postJson($client, self::apollo($hash)));
            $this->assertBody(['data' => ['adHoc' => 'world']], self::postJson($client, self::apollo($hash) + ['query' => $query]));
        }

        $this->assertBody(['data' => ['adHoc' => 'world']], self::postJson($client, ['query' => $query]));
        $this->assertBody(self::NOT_SUPPORTED, self::postJson($client, self::apollo($hash, 2)));
        $this->assertSame(400, self::postJson($client, self::apollo($hash) + ['query' => '{ hello }'])->getStatusCode());
        $this->assertSame(400, self::postJson($client, self::apollo('abc'))->getStatusCode());
    }

    public static function tolerantModes(): array
    {
        return ['allow' => ['allow'], 'log' => ['log']];
    }

    public function testMissingDocumentIsReportedAsUsual(): void
    {
        $client = self::client('allow');
        $client->catchExceptions(false);
        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('Must provide query parameter');
        self::postJson($client, ['variables' => []]);
    }

    public function testDisabledModeIgnoresReferences(): void
    {
        $client = self::client('disabled');
        $this->assertBody(['data' => ['adHoc' => 'world']], self::postJson($client, self::apollo('whatever') + ['query' => '{ adHoc: hello }']));

        $client->catchExceptions(false);
        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('Must provide query parameter');
        self::postJson($client, self::apollo(self::hash('Hello')));
    }

    public function testSchemaWithoutPersistedDocumentsIsLeftAlone(): void
    {
        $client = self::client('enforce');
        $this->assertBody(['data' => ['adHoc' => 'world']], self::postJson($client, ['query' => '{ adHoc: hello }'], '/graphql/open'));
    }

    #[DataProvider('unknownModes')]
    public function testUnknownModeOfTheEnvironmentIsAnError(string $mode): void
    {
        $client = self::client($mode);
        $client->catchExceptions(false);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(sprintf('Unknown mode "%s" for the persisted documents of the schema "default", expected one of: disabled, allow, log, enforce.', $mode));
        self::postJson($client, ['query' => '{ hello }']);
    }

    public static function unknownModes(): array
    {
        return [['Enforce'], ['enforce '], ['1'], ['true'], ['']];
    }

    /**
     * The endpoint is not opened when the manifest cannot be read. This schema answers with the status 200.
     */
    public function testUnreadableManifest(): void
    {
        $client = self::client('enforce', 'persistedDocumentsInvalid');
        $rejection = json_decode(self::REJECTION, true);
        foreach ([['documentId' => self::hash('Hello')], ['query' => '{ hello }'], self::apollo(self::hash('Hello')) + ['query' => self::document('Hello')]] as $params) {
            $this->assertBody($rejection, self::postJson($client, $params, '/graphql/missing'));
        }
        // the hash of a document is wrong
        $this->assertRejected(self::postJson($client, ['documentId' => 'hello.v1'], '/graphql/internal'), 403, '{"errors":[{"message":"No.","extensions":{"code":"FORBIDDEN"}}]}');

        $client = self::client('allow', 'persistedDocumentsInvalid');
        $this->assertBody(self::NOT_FOUND, self::postJson($client, ['documentId' => self::hash('Hello')], '/graphql/missing'));
        $this->assertBody(['data' => ['hello' => 'world']], self::postJson($client, ['query' => '{ hello }'], '/graphql/missing'));
    }

    public function testCustomRejectionAndFormatThatIsNotAccepted(): void
    {
        $client = self::client('enforce', 'persistedDocumentsCustom');
        $rejection = '{"errors":[{"message":"No.","extensions":{"code":"FORBIDDEN"}}]}';

        $this->assertRejected(self::postJson($client, ['query' => '{ internalOnly }'], '/graphql/internal'), 403, $rejection);
        $this->assertRejected(self::postJson($client, self::apollo(self::hash('Hello', 'internal')), '/graphql/internal'), 403, $rejection);
    }

    public function testCustomLoader(): void
    {
        $client = self::client('enforce', 'persistedDocumentsCustom');

        $this->assertBody(['data' => ['custom' => 'world']], self::postJson($client, ['documentId' => 'schema'], '/graphql/custom'));
        // the document is not the one that was hashed
        $this->assertBody(self::NOT_FOUND, self::postJson($client, ['documentId' => str_repeat('a', 64)], '/graphql/custom'));
        // clients of Apollo stop sending hashes
        $this->assertBody(self::NOT_SUPPORTED, self::postJson($client, self::apollo(self::hash('Hello')), '/graphql/custom'));
        $this->assertBody(['data' => ['adHoc' => 'world']], self::postJson($client, ['query' => '{ adHoc: hello }'] + self::apollo(self::hash('Hello')), '/graphql/custom'));
    }

    public function testRejectedQueriesOfABatchDoNotPreventTheOthers(): void
    {
        $rejection = json_decode(self::REJECTION, true);
        $response = self::postJson(self::client('enforce'), [
            ['id' => 'a'] + self::apollo(self::hash('Hello')),
            ['id' => 'b', 'query' => '{ adHoc: hello }'],
            ['id' => 'c'] + self::apollo(hash('sha256', 'unknown')),
            ['id' => 'd'] + self::apollo(self::hash('Increment')),
        ], '/batch');

        $this->assertBody([
            ['id' => 'a', 'payload' => ['data' => ['hello' => 'world']]],
            ['id' => 'b', 'payload' => $rejection],
            ['id' => 'c', 'payload' => $rejection],
            ['id' => 'd', 'payload' => ['data' => ['increment' => 1]]],
        ], $response);
    }
}
