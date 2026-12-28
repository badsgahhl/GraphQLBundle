<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Tests\Functional\PersistedDocument;

use PHPUnit\Framework\Attributes\DataProviderExternal;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\File\UploadedFile;

use function json_encode;
use function strtoupper;

use const UPLOAD_ERR_OK;

final class DocumentIdTest extends PersistedDocumentTestCase
{
    #[DataProviderExternal(ModesTest::class, 'activeModes')]
    public function testDocumentId(string $mode): void
    {
        $client = self::client($mode);
        $expected = ['data' => ['hello' => 'world']];
        $hash = self::hash('Hello');

        foreach ([$hash, 'sha256:'.$hash, 'sha256:'.strtoupper($hash)] as $id) {
            $this->assertBody($expected, self::postJson($client, ['documentId' => $id]));
            $this->assertBody($expected, self::get($client, ['documentId' => $id]));
        }
        $this->assertBody(['data' => ['mobile' => 'world']], self::postJson($client, ['documentId' => 'hello.v1']));
        $this->assertBody(['data' => ['mobile' => 'world']], self::postJson($client, ['documentId' => 'hello.v1', 'query' => '']));
        $this->assertBody(['data' => ['zero' => 'world']], self::postJson($client, ['documentId' => '0']));
        // both formats
        $this->assertBody($expected, self::postJson($client, ['documentId' => $hash] + self::apollo($hash)));
        // with the document
        $this->assertBody($expected, self::postJson($client, ['documentId' => $hash, 'query' => self::document('Hello')]));
        $this->assertBody(
            ['errors' => [['message' => 'Can only perform a mutation operation from a POST request.']]],
            self::get($client, ['documentId' => 'increment.v1']),
            405
        );
        $this->assertSame(0, self::$increments);
    }

    #[DataProviderExternal(ModesTest::class, 'activeModes')]
    public function testForms(string $mode): void
    {
        $client = self::client($mode);
        $hash = self::hash('Greeting');
        $variables = (string) json_encode(['input' => ['name' => 'you']]);

        foreach (['application/x-www-form-urlencoded', 'multipart/form-data'] as $contentType) {
            $client->request('POST', '/', ['documentId' => $hash, 'variables' => $variables], [], ['CONTENT_TYPE' => $contentType]);
            $this->assertBody(['data' => ['greeting' => 'Hello you']], $client->getResponse());

            $client->request('POST', '/', ['extensions' => json_encode(self::apollo($hash)['extensions']), 'variables' => $variables], [], ['CONTENT_TYPE' => $contentType]);
            $this->assertBody(['data' => ['greeting' => 'Hello you']], $client->getResponse());
        }
    }

    #[DataProviderExternal(ModesTest::class, 'activeModes')]
    public function testUploads(string $mode): void
    {
        $client = self::client($mode);

        foreach ([['documentId' => self::hash('Upload')], self::apollo(self::hash('Upload'))] as $reference) {
            $this->upload($client, $reference + ['variables' => ['file' => null]], ['0' => ['variables.file']]);
            $this->assertBody(['data' => ['upload' => 'a.txt']], $client->getResponse());

            $this->upload($client, [['id' => 'a'] + $reference + ['variables' => ['file' => null]]], ['0' => ['0.variables.file']], '/batch');
            $this->assertBody([['id' => 'a', 'payload' => ['data' => ['upload' => 'a.txt']]]], $client->getResponse());
        }
    }

    #[DataProviderExternal(ModesTest::class, 'activeModes')]
    public function testBatch(string $mode): void
    {
        $response = self::postJson(self::client($mode), [
            ['id' => 'a', 'documentId' => 'hello.v1'],
            ['id' => 'b', 'documentId' => self::hash('First'), 'operationName' => 'Second'],
            ['id' => 'c', 'documentId' => '0'],
            ['id' => 'd', 'documentId' => self::hash('Greeting'), 'variables' => ['input' => ['name' => 'you']]],
        ], '/batch');

        $this->assertBody([
            ['id' => 'a', 'payload' => ['data' => ['mobile' => 'world']]],
            ['id' => 'b', 'payload' => ['data' => ['second' => 'world']]],
            ['id' => 'c', 'payload' => ['data' => ['zero' => 'world']]],
            ['id' => 'd', 'payload' => ['data' => ['greeting' => 'Hello you']]],
        ], $response);
    }

    public function testInvalidReferencesWhenDocumentsAreAccepted(): void
    {
        $client = self::client('allow');
        $error = static fn (string $message): array => ['errors' => [['message' => $message, 'extensions' => ['code' => 'BAD_REQUEST']]]];

        // nothing says whether they are the same document
        $this->assertBody($error('The ID is not the hash of the document.'), self::postJson($client, ['documentId' => 'hello.v1', 'query' => self::document('HelloMobile', 'mobile')]), 400);
        $this->assertBody($error('The ID of the document is not valid.'), self::postJson($client, ['documentId' => ['hello.v1']]), 400);
        $this->assertBody($error('The request refers to different documents.'), self::postJson($client, ['documentId' => 'hello.v1'] + self::apollo(self::hash('Hello'))), 400);
    }

    private function upload(KernelBrowser $client, array $operations, array $map, string $uri = '/'): void
    {
        $client->request(
            'POST',
            $uri,
            ['operations' => json_encode($operations), 'map' => json_encode($map)],
            ['0' => new UploadedFile(__FILE__, 'a.txt', 'text/plain', UPLOAD_ERR_OK, true)],
            ['CONTENT_TYPE' => 'multipart/form-data']
        );
    }
}
