<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\CacheWarmer;

use Overblog\GraphQLBundle\PersistedDocument\Loader\DumpedManifestLoader;
use Symfony\Component\HttpKernel\CacheWarmer\CacheWarmerInterface;

/**
 * Dumps the manifests of persisted documents. A manifest that is not valid makes the warm up fail.
 */
final class PersistedDocumentsCacheWarmer implements CacheWarmerInterface
{
    /** Relative to the cache directory */
    public const DIRECTORY = 'overblog/graphql-bundle/persisted_documents';

    /** @var iterable<string, DumpedManifestLoader> */
    private iterable $loaders;

    /**
     * @param iterable<string, DumpedManifestLoader> $loaders by schema name
     */
    public function __construct(iterable $loaders)
    {
        $this->loaders = $loaders;
    }

    /**
     * Without a dump, it is made by the first request.
     */
    public function isOptional(): bool
    {
        return true;
    }

    /**
     * @return string[]
     */
    public function warmUp(string $cacheDir, ?string $buildDir = null): array
    {
        foreach ($this->loaders as $schemaName => $loader) {
            $loader->dump((string) $schemaName, $cacheDir.'/'.self::DIRECTORY);
        }

        return [];
    }
}
