<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Tests\Generator;

use Generator;
use Overblog\GraphQLBundle\Event\SchemaCompiledEvent;
use Overblog\GraphQLBundle\ExpressionLanguage\ExpressionLanguage;
use Overblog\GraphQLBundle\Generator\Converter\ExpressionConverter;
use Overblog\GraphQLBundle\Generator\TypeBuilder;
use Overblog\GraphQLBundle\Generator\TypeGenerator;
use Overblog\GraphQLBundle\Generator\TypeGeneratorOptions;
use Overblog\GraphQLBundle\Generator\TypesConfigPacker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Throwable;

final class TypeGeneratorTest extends TestCase
{
    #[DataProvider('getPermissionsProvider')]
    public function testCacheDirPermissions(int $expectedMask, ?string $cacheDir, ?int $cacheDirMask): void
    {
        $typeBuilder = new TypeBuilder(
            new ExpressionConverter(new ExpressionLanguage()),
            'namespace'
        );
        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);

        $options = new TypeGeneratorOptions('App', $cacheDir, true, null, $cacheDirMask);

        $mask = (new TypeGenerator([], $typeBuilder, $eventDispatcher, $options))->getCacheDirMask();

        $this->assertSame($expectedMask, $mask);
    }

    public function testCompiledEvent(): void
    {
        $typeBuilder = new TypeBuilder(
            new ExpressionConverter(new ExpressionLanguage()),
            'namespace'
        );
        $eventDispatcher = $this->getMockBuilder(EventDispatcherInterface::class)->getMock();

        $eventDispatcher->expects($this->once())
            ->method('dispatch')
            ->with($this->equalTo(new SchemaCompiledEvent()));

        $options = new TypeGeneratorOptions('App', null);

        (new TypeGenerator([], $typeBuilder, $eventDispatcher, $options))->compile(TypeGenerator::MODE_DRY_RUN);
    }

    public function testWriteModeOnlyTouchesWhatChanged(): void
    {
        $cacheDir = sys_get_temp_dir().'/ogb-type-generator-'.bin2hex(random_bytes(6));
        $generator = $this->createGenerator($cacheDir, ['Foo', 'Bar']);

        try {
            $classes = $generator->compile(TypeGenerator::MODE_WRITE);

            $this->assertSame(['App\\FooType' => $cacheDir.'/FooType.php', 'App\\BarType' => $cacheDir.'/BarType.php'], $classes);
            $this->assertFileExists($cacheDir.'/__classes.map');
            $fooContent = file_get_contents($cacheDir.'/FooType.php');
            $barContent = file_get_contents($cacheDir.'/BarType.php');

            // Foo is left as generated, Bar was tampered with, the rest is left over from another schema
            $past = time() - 3600;
            touch($cacheDir.'/FooType.php', $past);
            touch($cacheDir.'/__classes.map', $past);
            file_put_contents($cacheDir.'/BarType.php', '<?php // outdated');
            file_put_contents($cacheDir.'/GoneType.php', '<?php // removed from the schema');
            mkdir($cacheDir.'/unexpected');
            file_put_contents($cacheDir.'/unexpected/file.php', '<?php');
            clearstatcache();

            $this->assertSame($classes, $generator->compile(TypeGenerator::MODE_WRITE | TypeGenerator::MODE_OVERRIDE));
            clearstatcache();

            $this->assertSame($past, filemtime($cacheDir.'/FooType.php'), 'An unchanged type must not be written again.');
            $this->assertSame($past, filemtime($cacheDir.'/__classes.map'), 'An unchanged class map must not be written again.');
            $this->assertSame($fooContent, file_get_contents($cacheDir.'/FooType.php'));
            $this->assertSame($barContent, file_get_contents($cacheDir.'/BarType.php'));
            $this->assertFileDoesNotExist($cacheDir.'/GoneType.php');
            $this->assertDirectoryDoesNotExist($cacheDir.'/unexpected');

            $files = array_map('basename', glob($cacheDir.'/*') ?: []);
            sort($files);
            $this->assertSame(['BarType.php', 'FooType.php', '__classes.map'], $files);

            // a schema without types leaves nothing behind
            $this->createGenerator($cacheDir, [])->compile(TypeGenerator::MODE_WRITE);
            $this->assertDirectoryDoesNotExist($cacheDir);
        } finally {
            (new Filesystem())->remove($cacheDir);
        }
    }

    public function testWriteModeRemovesTypesNoLongerInTheSchema(): void
    {
        $cacheDir = sys_get_temp_dir().'/ogb-type-generator-'.bin2hex(random_bytes(6));

        try {
            $this->createGenerator($cacheDir, ['Foo', 'Bar'])->compile(TypeGenerator::MODE_WRITE | TypeGenerator::MODE_OVERRIDE);
            $classes = $this->createGenerator($cacheDir, ['Bar'])->compile(TypeGenerator::MODE_WRITE | TypeGenerator::MODE_OVERRIDE);

            $this->assertSame(['App\\BarType' => $cacheDir.'/BarType.php'], $classes);
            $this->assertFileDoesNotExist($cacheDir.'/FooType.php');
            $this->assertSame(['App\\BarType' => $cacheDir.'/BarType.php'], require $cacheDir.'/__classes.map');
        } finally {
            (new Filesystem())->remove($cacheDir);
        }
    }

    public function testAFailedCompilationDoesNotLeaveAUsableClassMap(): void
    {
        $cacheDir = sys_get_temp_dir().'/ogb-type-generator-'.bin2hex(random_bytes(6));

        try {
            $this->createGenerator($cacheDir, ['Foo', 'Bar'])->compile(TypeGenerator::MODE_WRITE);
            $this->assertFileExists($cacheDir.'/__classes.map');

            // Foo is generated again, then the next type can not be built
            $generator = $this->createGenerator($cacheDir, ['Foo', 'Broken'], false, ['Broken' => ['fields' => ['id' => ['type' => '[ID']]]]);

            try {
                $generator->compile(TypeGenerator::MODE_WRITE);
                $this->fail('The compilation was expected to fail.');
            } catch (Throwable $e) {
                $this->assertFileDoesNotExist($cacheDir.'/__classes.map', 'Old and new types must not be loadable together.');
            }

            // and the next successful run repairs everything
            $this->createGenerator($cacheDir, ['Foo'])->compile(TypeGenerator::MODE_WRITE);
            $files = array_map('basename', glob($cacheDir.'/*') ?: []);
            sort($files);
            $this->assertSame(['FooType.php', '__classes.map'], $files);
        } finally {
            (new Filesystem())->remove($cacheDir);
        }
    }

    public function testWriteFailuresAreReported(): void
    {
        $base = sys_get_temp_dir().'/ogb-type-generator-'.bin2hex(random_bytes(6));

        try {
            // the output directory can not be created
            file_put_contents($base, '');
            try {
                $this->createGenerator($base.'/types', ['Foo'])->compile(TypeGenerator::MODE_WRITE);
                $this->fail('An output directory that can not be created must be reported.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('Unable to create the directory', $e->getMessage());
            }
            unlink($base);

            // a type file can not be written
            mkdir($base.'/FooType.php', 0777, true);
            try {
                $this->createGenerator($base, ['Foo'])->compile(TypeGenerator::MODE_WRITE);
                $this->fail('A type file that can not be written must be reported.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('Unable to write the generated type file', $e->getMessage());
            }
        } finally {
            (new Filesystem())->remove($base);
        }
    }

    public function testAnExistingFileIsReplacedWithoutLeftovers(): void
    {
        $cacheDir = sys_get_temp_dir().'/ogb-type-generator-'.bin2hex(random_bytes(6));

        try {
            $generator = $this->createGenerator($cacheDir, ['Foo']);
            $generator->compile(TypeGenerator::MODE_WRITE);
            $content = file_get_contents($cacheDir.'/FooType.php');

            // not writable itself, in a directory that is: it used to be removed and created again
            file_put_contents($cacheDir.'/FooType.php', '<?php // outdated');
            chmod($cacheDir.'/FooType.php', 0444);
            // a file whose name only differs by its case is stale on a case sensitive file system
            $caseSensitive = !file_exists($cacheDir.'/footype.php');
            if ($caseSensitive) {
                file_put_contents($cacheDir.'/footype.php', '<?php // stale');
            }

            $generator->compile(TypeGenerator::MODE_WRITE);

            $this->assertSame($content, file_get_contents($cacheDir.'/FooType.php'));
            $files = array_map('basename', glob($cacheDir.'/*') ?: []);
            sort($files);
            $this->assertSame(['FooType.php', '__classes.map'], $files);
        } finally {
            (new Filesystem())->remove($cacheDir);
        }
    }

    public function testMappingOnlyNeverLeavesAClassMapBehind(): void
    {
        $cacheDir = sys_get_temp_dir().'/ogb-type-generator-'.bin2hex(random_bytes(6));

        try {
            $generator = $this->createGenerator($cacheDir, ['Foo']);
            $generator->compile(TypeGenerator::MODE_WRITE);

            $classes = $generator->compile(TypeGenerator::MODE_WRITE | TypeGenerator::MODE_MAPPING_ONLY);

            $this->assertSame(['App\\FooType' => $cacheDir.'/FooType.php'], $classes);
            $this->assertFileDoesNotExist($cacheDir.'/__classes.map');
            $this->assertFileDoesNotExist($cacheDir.'/FooType.php');
        } finally {
            (new Filesystem())->remove($cacheDir);
        }
    }

    public function testPackedConfigurationGivesTheSameFiles(): void
    {
        $types = [];
        for ($i = 0; $i < 2 * TypesConfigPacker::TYPES_PER_CHUNK + 5; ++$i) {
            $types[] = 'Type'.$i;
        }
        $baseDir = sys_get_temp_dir().'/ogb-type-generator-'.bin2hex(random_bytes(6));

        try {
            $fromArray = $this->createGenerator($baseDir.'/array', $types)->compile(TypeGenerator::MODE_WRITE);
            $fromPacked = $this->createGenerator($baseDir.'/packed', $types, true)->compile(TypeGenerator::MODE_WRITE);

            $this->assertCount(count($types), $fromPacked);
            $this->assertSame(array_keys($fromArray), array_keys($fromPacked));
            // same mapping without generating anything
            $this->assertSame($fromPacked, $this->createGenerator($baseDir.'/packed', $types, true)->compile(TypeGenerator::MODE_MAPPING_ONLY));

            foreach ($fromArray as $class => $file) {
                $this->assertFileEquals($file, $fromPacked[$class]);
            }
            $this->assertFileEquals($baseDir.'/array/__classes.map', $baseDir.'/packed/__classes.map');
        } finally {
            (new Filesystem())->remove($baseDir);
        }
    }

    /**
     * @param string[]                            $types
     * @param array<string, array<string, mixed>> $overrides type name => config entries to replace
     */
    private function createGenerator(string $cacheDir, array $types, bool $packed = false, array $overrides = []): TypeGenerator
    {
        $configs = [];
        foreach ($types as $name) {
            $configs[$name] = [
                'type' => 'object',
                'class_name' => $name.'Type',
                'inherits' => [],
                'decorator' => false,
                'config' => ($overrides[$name] ?? []) + ['name' => $name, 'fields' => ['id' => ['type' => 'ID!']], 'interfaces' => [], 'builders' => []],
            ];
        }

        return new TypeGenerator(
            $packed ? TypesConfigPacker::pack($configs) : $configs,
            new TypeBuilder(new ExpressionConverter(new ExpressionLanguage()), 'App'),
            $this->createMock(EventDispatcherInterface::class),
            new TypeGeneratorOptions('App', $cacheDir, true)
        );
    }

    public function testLoadClassMapDoesNotNeedAGeneratorInstance(): void
    {
        $dir = sys_get_temp_dir().'/ogb-class-map-'.bin2hex(random_bytes(6));
        $class = 'OgbClassMap'.bin2hex(random_bytes(6));
        mkdir($dir);
        file_put_contents($dir.'/Loaded.php', "<?php\nnamespace Overblog\\GraphQLBundle\\Tests\\Generated;\nfinal class $class {}\n");
        file_put_contents($dir.'/__classes.map', "<?php\nreturn ['Overblog\\\\GraphQLBundle\\\\Tests\\\\Generated\\\\$class' => __DIR__.'/Loaded.php'];");

        try {
            $this->assertFalse(class_exists('Overblog\\GraphQLBundle\\Tests\\Generated\\'.$class));

            TypeGenerator::loadClassMap($dir.'/__classes.map', true);

            $this->assertTrue(class_exists('Overblog\\GraphQLBundle\\Tests\\Generated\\'.$class));

            // a missing map is not an error: nothing was generated yet
            TypeGenerator::loadClassMap($dir.'/missing.map', true);
        } finally {
            (new Filesystem())->remove($dir);
        }
    }

    public static function getPermissionsProvider(): Generator
    {
        // default permission when using default cache dir
        yield [0777, null, null];
        // default with custom cache dir path
        yield [0775, '/src', null];
        // custom permissions
        yield [0755, null, 0755];
    }
}
