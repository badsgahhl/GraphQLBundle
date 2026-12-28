<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Tests\PersistedDocument;

use Overblog\GraphQLBundle\PersistedDocument\Exception\InvalidManifestException;
use Overblog\GraphQLBundle\PersistedDocument\Loader\ChainLoader;
use Overblog\GraphQLBundle\PersistedDocument\Loader\JsonManifestLoader;
use Overblog\GraphQLBundle\PersistedDocument\Loader\PersistedDocumentLoaderInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

use function file_put_contents;
use function hash;
use function json_encode;
use function mkdir;
use function sys_get_temp_dir;
use function uniqid;

final class LoaderTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/overblog-manifests-'.uniqid();
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testJsonManifest(): void
    {
        $hash = hash('sha256', '{ hello }');
        $prefixedHash = hash('sha256', '{ bye }');
        $loader = new JsonManifestLoader($this->write('m', [$hash => '{ hello }', 'sha256:'.$prefixedHash => '{ bye }', 'v1/hello' => '{ v1: hello }', '7' => '{ seven }']));

        $this->assertSame('{ hello }', $loader->load('default', 'sha256:'.$hash));
        $this->assertSame('{ bye }', $loader->load('default', 'sha256:'.$prefixedHash));
        $this->assertSame('{ v1: hello }', $loader->load('other', 'v1/hello'));
        $this->assertSame('{ seven }', $loader->load('default', '7'));
        $this->assertNull($loader->load('default', 'unknown'));
        $this->assertCount(4, $loader->getDocuments('default'));
        $this->assertSame([$this->directory.'/m.json'], $loader->getFiles());
    }

    public function testJsonManifestOfOneSchema(): void
    {
        $loader = new JsonManifestLoader($this->write('m', ['hello' => '{ hello }']), 'web');

        $this->assertSame('{ hello }', $loader->load('web', 'hello'));
        $this->assertNull($loader->load('internal', 'hello'));
    }

    public function testEmptyJsonManifest(): void
    {
        file_put_contents($this->directory.'/m.json', '{}');
        $this->assertSame([], (new JsonManifestLoader($this->directory.'/m.json'))->getDocuments('default'));
    }

    #[DataProvider('invalidManifests')]
    public function testInvalidJsonManifest(?string $content, string $message): void
    {
        if (null !== $content) {
            file_put_contents($this->directory.'/m.json', $content);
        }

        $this->expectException(InvalidManifestException::class);
        $this->expectExceptionMessage($message);
        (new JsonManifestLoader($this->directory.'/m.json'))->load('default', 'hello');
    }

    public static function invalidManifests(): iterable
    {
        yield 'no file' => [null, 'cannot be read'];
        yield 'not JSON' => ['{', 'is not valid JSON'];
        yield 'list' => ['["{ hello }"]', 'must be a JSON object'];
        yield 'not a document' => ['{"hello": {"body": "{ hello }"}}', '"hello" is not a document.'];
        yield 'empty document' => ['{"hello": " "}', '"hello" is not a document.'];
        yield 'invalid ID' => ['{"a b": "{ hello }"}', '"a b" is not a valid ID.'];
        yield 'empty ID' => ['{"": "{ hello }"}', '"" is not a valid ID.'];
        $hash = hash('sha256', '{ hello }');
        yield 'wrong hash' => ['{"'.$hash.'": "{ hello } "}', '"'.$hash.'" is not the hash of its document.'];
    }

    public function testChain(): void
    {
        $web = new JsonManifestLoader($this->write('web', ['web' => '{ web }', 'both' => '{ both }']));
        $app = new JsonManifestLoader($this->write('app', ['app' => '{ app }', 'both' => '{ both }']));
        $loader = new ChainLoader([$web, $app]);

        $this->assertSame('{ web }', $loader->load('default', 'web'));
        $this->assertSame('{ app }', $loader->load('default', 'app'));
        $this->assertNull($loader->load('default', 'unknown'));
        $this->assertSame(['web' => '{ web }', 'both' => '{ both }', 'app' => '{ app }'], $loader->getDocuments('default'));
        $this->assertSame([$this->directory.'/web.json', $this->directory.'/app.json'], $loader->getFiles());
    }

    public function testChainWithAnIdOfDifferentDocuments(): void
    {
        $loader = new ChainLoader([
            new JsonManifestLoader($this->write('1', ['Hello' => '{ hello }'])),
            new JsonManifestLoader($this->write('2', ['Hello' => '{ hello name }'])),
        ]);

        $this->expectException(InvalidManifestException::class);
        $this->expectExceptionMessage('"Hello" is the ID of different documents.');
        $loader->getDocuments('default');
    }

    public function testChainWithALoaderThatCannotListItsDocuments(): void
    {
        $other = new class implements PersistedDocumentLoaderInterface {
            public function load(string $schemaName, string $id): ?string
            {
                return 'other' === $id ? '{ other }' : null;
            }
        };
        $loader = new ChainLoader([new JsonManifestLoader($this->write('web', ['web' => '{ web }'])), $other]);

        $this->assertSame('{ other }', $loader->load('default', 'other'));
        $this->assertNull($loader->getDocuments('default'));
    }

    private function write(string $name, array $documents): string
    {
        $file = $this->directory.'/'.$name.'.json';
        file_put_contents($file, json_encode((object) $documents));

        return $file;
    }
}
