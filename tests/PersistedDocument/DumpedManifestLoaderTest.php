<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Tests\PersistedDocument;

use Overblog\GraphQLBundle\CacheWarmer\PersistedDocumentsCacheWarmer;
use Overblog\GraphQLBundle\PersistedDocument\Exception\InvalidManifestException;
use Overblog\GraphQLBundle\PersistedDocument\Loader\DumpedManifestLoader;
use Overblog\GraphQLBundle\PersistedDocument\Loader\JsonManifestLoader;
use Overblog\GraphQLBundle\PersistedDocument\Loader\PersistedDocumentLoaderInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;

use function file_put_contents;
use function glob;
use function hash;
use function json_encode;
use function mkdir;
use function sys_get_temp_dir;
use function time;
use function touch;
use function uniqid;

use const GLOB_ONLYDIR;

final class DumpedManifestLoaderTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/overblog-dumps-'.uniqid();
        mkdir($this->directory);
        $this->write(['hello' => '{ hello }', '0' => '{ zero }']);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testTheManifestIsNotReadOnceDumped(): void
    {
        $documents = ['quote' => "{ a(b: \"it's \$x \\\\ \\n\") }"];
        for ($i = 0; $i < 1000; ++$i) {
            $document = '{ field'.$i.' }';
            $documents['sha256:'.hash('sha256', $document)] = $document;
        }
        $this->write($documents);

        $this->assertTrue($this->loader()->dump('default'));

        $loader = new DumpedManifestLoader(static fn () => throw new RuntimeException('Not needed.'), $this->directory.'/dump', 'build1');
        foreach ($documents as $id => $document) {
            $this->assertSame($document, $loader->load('default', $id));
        }
        $this->assertNull($loader->load('default', 'unknown'));
        $this->assertNull($loader->load('default', '../../m.json'));
    }

    public function testDumpedByTheFirstRequest(): void
    {
        $this->assertSame('{ zero }', $this->loader()->load('default', '0'));
        $this->write(['hello' => '{ changed }']);

        // until the cache is cleared or the container built again
        $this->assertSame('{ hello }', $this->loader()->load('default', 'hello'));
        $this->assertSame('{ changed }', $this->loader('build2')->load('default', 'hello'));
    }

    public function testDumpedAgainWhenAManifestChangesInDebugMode(): void
    {
        $loader = $this->loader('build1', true);
        $this->assertSame('{ hello }', $loader->load('default', 'hello'));

        $this->write(['hello' => '{ changed }']);
        touch($this->directory.'/m.json', time() + 10);
        $this->assertSame('{ changed }', $loader->load('default', 'hello'));
        $this->assertNull($loader->load('default', '0'));
        $this->assertCount(1, (array) glob($this->directory.'/dump/default/*', GLOB_ONLYDIR));
    }

    public function testSchemasHaveTheirOwnDump(): void
    {
        $inner = new JsonManifestLoader($this->directory.'/m.json', 'a/b');
        $loader = new DumpedManifestLoader(static fn () => $inner, $this->directory.'/dump', 'build1');

        $this->assertSame('{ hello }', $loader->load('a/b', 'hello'));
        $this->assertNull($loader->load('a', 'hello'));
    }

    public function testLoaderThatIsNotAManifest(): void
    {
        $loader = new DumpedManifestLoader(static fn () => new class implements PersistedDocumentLoaderInterface {
            public function load(string $schemaName, string $id): ?string
            {
                return $schemaName.$id;
            }
        }, $this->directory.'/dump', 'build1');

        $this->assertSame('defaulthello', $loader->load('default', 'hello'));
        $this->assertFalse($loader->dump('default'));
        $this->assertNull($loader->getDocuments('default'));
        $this->assertSame([], $loader->getFiles());
        $this->assertDirectoryDoesNotExist($this->directory.'/dump');
    }

    public function testDirectoryThatCannotBeWritten(): void
    {
        file_put_contents($this->directory.'/file', '');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning');
        $loader = new DumpedManifestLoader(fn () => new JsonManifestLoader($this->directory.'/m.json'), $this->directory.'/file/dump', 'build1', false, $logger);

        $this->assertSame('{ hello }', $loader->load('default', 'hello'));
    }

    public function testWarmUp(): void
    {
        $warmer = new PersistedDocumentsCacheWarmer(['default' => $this->loader()]);
        $this->assertTrue($warmer->isOptional());
        $this->assertSame([], $warmer->warmUp($this->directory.'/warm'));
        $this->assertFileExists($this->directory.'/warm/'.PersistedDocumentsCacheWarmer::DIRECTORY.'/default/build1.php');

        $this->write([hash('sha256', '{ hello }') => '{ changed }']);
        $this->expectException(InvalidManifestException::class);
        $this->expectExceptionMessage('is not the hash of its document');
        (new PersistedDocumentsCacheWarmer(['default' => $this->loader()]))->warmUp($this->directory.'/warm');
    }

    private function loader(string $build = 'build1', bool $debug = false): DumpedManifestLoader
    {
        return new DumpedManifestLoader(fn () => new JsonManifestLoader($this->directory.'/m.json'), $this->directory.'/dump', $build, $debug);
    }

    private function write(array $documents): void
    {
        file_put_contents($this->directory.'/m.json', json_encode((object) $documents));
    }
}
