<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\PersistedDocument\Loader;

use Closure;
use Overblog\GraphQLBundle\PersistedDocument\Exception\InvalidManifestException;
use Psr\Log\LoggerInterface;
use Symfony\Component\Config\ConfigCache;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\Filesystem\Filesystem;
use Throwable;

use function array_map;
use function basename;
use function dirname;
use function glob;
use function hash;
use function is_file;
use function rawurlencode;
use function serialize;
use function sprintf;
use function substr;
use function var_export;

use const GLOB_ONLYDIR;

/**
 * Dumps the documents of a manifest as PHP files, which stay in the shared memory of OPcache: a request
 * neither reads nor copies the manifest. There are up to 256 files, only the one of the ID is loaded.
 *
 * Loaders that are not a manifest are used directly.
 */
final class DumpedManifestLoader implements PersistedDocumentManifestInterface
{
    /** @var Closure(): PersistedDocumentLoaderInterface */
    private Closure $loader;
    private string $directory;
    private string $build;
    private bool $debug;
    private ?LoggerInterface $logger;

    /** @var array<string, string> directory of the dumped files by schema name */
    private array $dumps = [];

    /**
     * @param Closure(): PersistedDocumentLoaderInterface $loader
     * @param string                                      $build  dumps of another build are not used, the configuration may have changed
     * @param bool                                        $debug  dump again when a manifest changes
     */
    public function __construct(Closure $loader, string $directory, string $build, bool $debug = false, ?LoggerInterface $logger = null)
    {
        $this->loader = $loader;
        $this->directory = $directory;
        $this->build = $build;
        $this->debug = $debug;
        $this->logger = $logger;
    }

    public function load(string $schemaName, string $id): ?string
    {
        $dump = $this->getDump($schemaName);
        if (null === $dump) {
            return ($this->loader)()->load($schemaName, $id);
        }

        $file = $dump.'/'.self::getFileName($id);

        return is_file($file) ? (require $file)[$id] ?? null : null;
    }

    public function getDocuments(string $schemaName): ?array
    {
        $loader = ($this->loader)();

        return $loader instanceof PersistedDocumentManifestInterface ? $loader->getDocuments($schemaName) : null;
    }

    public function getFiles(): array
    {
        $loader = ($this->loader)();

        return $loader instanceof PersistedDocumentManifestInterface ? $loader->getFiles() : [];
    }

    /**
     * @param string|null $directory where to write the files, the directory they are read from by default
     *
     * @return bool false when there is nothing to dump: the loader is not a manifest
     *
     * @throws InvalidManifestException
     */
    public function dump(string $schemaName, ?string $directory = null): bool
    {
        $documents = $this->getDocuments($schemaName);
        if (null === $documents) {
            return false;
        }

        $files = [];
        foreach ($documents as $id => $document) {
            $files[self::getFileName((string) $id)][$id] = $document;
        }

        // The files are complete before the index refers to them, and never change.
        $filesystem = new Filesystem();
        $cache = $this->getCache($schemaName, $directory);
        $version = substr(hash('sha256', serialize($documents)), 0, 32);
        foreach ($files as $name => $content) {
            $filesystem->dumpFile(sprintf('%s/%s/%s', dirname($cache->getPath()), $version, $name), self::export($content));
        }
        $filesystem->mkdir(dirname($cache->getPath()).'/'.$version);

        $cache->write(self::export($version), array_map(static fn (string $file): FileResource => new FileResource($file), $this->getFiles()));

        if ($this->debug) {
            // manifests are written again and again during development
            foreach (glob(dirname($cache->getPath()).'/*', GLOB_ONLYDIR) ?: [] as $dump) {
                if (basename($dump) !== $version) {
                    $filesystem->remove($dump);
                }
            }
        }

        return true;
    }

    private function getDump(string $schemaName): ?string
    {
        if (isset($this->dumps[$schemaName]) && !$this->debug) {
            return $this->dumps[$schemaName];
        }

        $cache = $this->getCache($schemaName);
        if (!$cache->isFresh()) {
            try {
                if (!$this->dump($schemaName)) {
                    return null;
                }
            } catch (InvalidManifestException $e) {
                throw $e;
            } catch (Throwable $e) {
                if (null !== $this->logger) {
                    $this->logger->warning('The persisted GraphQL documents could not be dumped, the manifests are read on every request.', ['exception' => $e]);
                }

                return null;
            }
        }

        return $this->dumps[$schemaName] = dirname($cache->getPath()).'/'.(require $cache->getPath());
    }

    private function getCache(string $schemaName, ?string $directory = null): ConfigCache
    {
        return new ConfigCache(sprintf('%s/%s/%s.php', $directory ?? $this->directory, rawurlencode($schemaName), $this->build), $this->debug);
    }

    private static function getFileName(string $id): string
    {
        return substr(hash('sha256', $id), 0, 2).'.php';
    }

    private static function export(mixed $value): string
    {
        return '<?php return '.var_export($value, true).";\n";
    }
}
