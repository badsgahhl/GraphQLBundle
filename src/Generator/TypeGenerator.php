<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Generator;

use Composer\Autoload\ClassLoader;
use FilesystemIterator;
use Overblog\GraphQLBundle\Config\Processor;
use Overblog\GraphQLBundle\Event\SchemaCompiledEvent;
use RuntimeException;
use SplFileInfo;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Throwable;

use function basename;
use function count;
use function dirname;
use function file_exists;
use function file_get_contents;
use function file_put_contents;
use function is_dir;
use function is_file;
use function is_string;
use function mkdir;
use function rename;
use function sprintf;
use function str_replace;
use function strtolower;
use function uniqid;
use function unlink;
use function var_export;

final class TypeGenerator
{
    public const MODE_DRY_RUN = 1;
    public const MODE_MAPPING_ONLY = 2;
    public const MODE_WRITE = 4;
    public const MODE_OVERRIDE = 8;
    public const GRAPHQL_SERVICES = 'services';

    private static bool $classMapLoaded = false;
    /**
     * The processed configuration of all types, or its packed form (see TypesConfigPacker).
     *
     * @var array|string
     */
    private $typeConfigs;
    private TypeGeneratorOptions $options;
    private TypeBuilder $typeBuilder;
    private EventDispatcherInterface $dispatcher;

    public function __construct(
        array|string $typeConfigs,
        TypeBuilder $typeBuilder,
        EventDispatcherInterface $dispatcher,
        TypeGeneratorOptions $options
    ) {
        $this->typeConfigs = $typeConfigs;
        $this->typeBuilder = $typeBuilder;
        $this->dispatcher = $dispatcher;
        $this->options = $options;
    }

    public function compile(int $mode): array
    {
        $cacheDir = $this->getCacheDirOrDefault();
        $writeMode = $mode & self::MODE_WRITE;

        // Write mode always ends with a directory holding exactly the current types. It is not wiped
        // upfront: types that did not change keep their file (see writeFile()), the rest is replaced
        // and what is left over from a previous run is removed afterwards.
        if ($writeMode) {
            $mode |= self::MODE_OVERRIDE;

            // nothing is generated in this combination, so there is nothing to compare with
            if (($mode & self::MODE_MAPPING_ONLY) && file_exists($cacheDir)) {
                (new Filesystem())->remove($cacheDir);
            }
        }

        // Generate classes
        $classes = [];

        try {
            foreach ($this->getTypeConfigs() as $name => $config) {
                $config['config']['name'] ??= $name;
                $config['config']['class_name'] = $config['class_name'];
                $classMap = $this->generateClass($config, $cacheDir, $mode);
                $classes[$classMap[0]] = $classMap[1];
            }
        } catch (Throwable $e) {
            // The directory now holds a mix of old and new types: without the class map of the previous
            // run none of them can be loaded, as when the directory was wiped before generating.
            if ($writeMode && is_file($this->getClassesMap())) {
                @unlink($this->getClassesMap());
            }

            throw $e;
        }

        $withClassMap = $this->options->useClassMap && count($classes) > 0;

        if ($writeMode) {
            $this->removeStaleFiles($cacheDir, $classes, $withClassMap);
        }

        // Create class map file
        if ($writeMode && $withClassMap) {
            // no class was written in this combination, a map would point to files that do not exist
            if (!($mode & self::MODE_MAPPING_ONLY)) {
                $content = "<?php\nreturn ".var_export($classes, true).';';

                // replaced hard-coded absolute paths by __DIR__
                // (see https://github.com/overblog/GraphQLBundle/issues/167)
                $content = str_replace(" => '$cacheDir", " => __DIR__ . '", $content);

                $this->writeFile($this->getClassesMap(), $content);
            }

            $this->loadClasses(true);
        }

        $this->dispatcher->dispatch(new SchemaCompiledEvent());

        return $classes;
    }

    /**
     * @return iterable<string, array>
     */
    private function getTypeConfigs(): iterable
    {
        if (!is_string($this->typeConfigs)) {
            yield from Processor::process($this->typeConfigs);

            return;
        }

        // A packed configuration is decoded a few types at a time, for the time of the compilation
        // only: nothing has to look at all types at once at this stage.
        foreach (TypesConfigPacker::unpackChunks($this->typeConfigs) as $typeConfigs) {
            yield from Processor::process($typeConfigs);
        }
    }

    /**
     * @return array{string, string} the class name and the path of its file
     */
    public function generateClass(array $config, ?string $outputDirectory, int $mode = self::MODE_WRITE): array
    {
        $className = $config['config']['class_name'];
        $path = "$outputDirectory/$className.php";

        if (!($mode & self::MODE_MAPPING_ONLY)) {
            $phpFile = $this->typeBuilder->build($config['config'], $config['type']);

            if ($mode & self::MODE_WRITE) {
                if (($mode & self::MODE_OVERRIDE) || !file_exists($path)) {
                    $this->writeFile($path, (string) $phpFile);
                }
            }
        }

        $namespace = $this->options->namespace;

        return ["$namespace\\$className", $path];
    }

    public function loadClasses(bool $forceReload = false): void
    {
        if ($this->options->useClassMap) {
            self::loadClassMap($this->getClassesMap(), $forceReload);
        }
    }

    /**
     * Registers the autoloader of the generated types from a class map file.
     *
     * This is static on purpose: it runs on every kernel boot, so it must not require
     * instantiating the generator (type builder, expression language, expression functions...).
     */
    public static function loadClassMap(string $classMapFile, bool $forceReload = false): void
    {
        if (!self::$classMapLoaded || $forceReload) {
            $classes = file_exists($classMapFile) ? require $classMapFile : [];

            /** @var ClassLoader $mapClassLoader */
            static $mapClassLoader = null;

            if (null === $mapClassLoader) {
                $mapClassLoader = new ClassLoader();
                $mapClassLoader->setClassMapAuthoritative(true);
            } else {
                $mapClassLoader->unregister();
            }

            $mapClassLoader->addClassMap($classes);
            $mapClassLoader->register();

            self::$classMapLoaded = true;
        }
    }

    public function getCacheDir(): ?string
    {
        return $this->options->cacheDir;
    }

    public function getCacheDirMask(): int
    {
        return $this->options->cacheDirMask;
    }

    public function getCacheBaseDir(): ?string
    {
        return $this->options->cacheBaseDir;
    }

    public function setCacheBaseDir(string $dir): void
    {
        $this->options->cacheBaseDir = $dir;
    }

    public function getCacheDirOrDefault(): string
    {
        return $this->options->cacheDir ?? $this->options->cacheBaseDir.'/overblog/graphql-bundle/__definitions__';
    }

    private function getClassesMap(): string
    {
        return $this->getCacheDirOrDefault().'/__classes.map';
    }

    /**
     * Writes a generated file, unless it is already there with the same content.
     *
     * Creating thousands of files is the expensive part of a compilation on container and network
     * file systems, and a file that is not touched stays valid in OPcache.
     *
     * @throws RuntimeException when the file can not be written
     */
    private function writeFile(string $path, string $content): void
    {
        $exists = is_file($path);

        if ($exists && @file_get_contents($path) === $content) {
            return;
        }

        $dir = dirname($path);

        if (!is_dir($dir) && !@mkdir($dir, $this->getCacheDirMask(), true) && !is_dir($dir)) {
            throw new RuntimeException(sprintf('Unable to create the directory "%s" for the generated types.', $dir));
        }

        if (!$exists) {
            if (false === @file_put_contents($path, $content)) {
                throw new RuntimeException(sprintf('Unable to write the generated type file "%s".', $path));
            }

            return;
        }

        // An existing file is replaced in one step: another process may be loading it, and the file
        // itself may not be writable while its directory is (it was removed and recreated before).
        $tmpPath = $path.'.'.uniqid('', true).'.tmp';

        if (false === @file_put_contents($tmpPath, $content) || !@rename($tmpPath, $path)) {
            @unlink($tmpPath);

            throw new RuntimeException(sprintf('Unable to write the generated type file "%s".', $path));
        }
    }

    /**
     * Removes everything from the output directory that does not belong to the given classes.
     *
     * @param array<string, string> $classes class name => file
     */
    private function removeStaleFiles(string $cacheDir, array $classes, bool $withClassMap): void
    {
        if (!file_exists($cacheDir)) {
            return;
        }

        $fs = new Filesystem();

        if ([] === $classes || !is_dir($cacheDir)) {
            $fs->remove($cacheDir);

            return;
        }

        $expected = [];
        foreach ($classes as $file) {
            $expected[basename($file)] = true;
        }
        if ($withClassMap) {
            $expected[basename($this->getClassesMap())] = true;
        }

        $stale = [];
        $unexpected = [];
        $found = [];
        /** @var SplFileInfo $entry */
        foreach (new FilesystemIterator($cacheDir, FilesystemIterator::SKIP_DOTS) as $entry) {
            $name = $entry->getFilename();

            if (!$entry->isFile()) {
                $stale[] = $entry->getPathname();
            } elseif (isset($expected[$name])) {
                $found[$name] = true;
            } else {
                $unexpected[$name] = $entry->getPathname();
            }
        }

        if ([] !== $unexpected) {
            // On a case insensitive file system, a type whose name only changed its case was written
            // into the file of the old name: that file is the current one, it must not be removed.
            $expectedNames = [];
            foreach ($expected as $name => $true) {
                if (!isset($found[$name])) {
                    $expectedNames[strtolower((string) $name)] = (string) $name;
                }
            }

            foreach ($unexpected as $name => $pathname) {
                $expectedName = $expectedNames[strtolower((string) $name)] ?? null;

                if (null !== $expectedName && @rename($pathname, $cacheDir.'/'.$expectedName)) {
                    unset($expectedNames[strtolower((string) $name)]);
                } else {
                    $stale[] = $pathname;
                }
            }
        }

        $fs->remove($stale);
    }
}
