<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\PersistedDocument\Loader;

use Overblog\GraphQLBundle\PersistedDocument\Exception\InvalidManifestException;

use function sprintf;

/**
 * Asks several loaders, for instance the manifest of the website and one for each version of a mobile application.
 */
final class ChainLoader implements PersistedDocumentManifestInterface
{
    /** @var iterable<PersistedDocumentLoaderInterface> */
    private iterable $loaders;

    /**
     * @param iterable<PersistedDocumentLoaderInterface> $loaders
     */
    public function __construct(iterable $loaders)
    {
        $this->loaders = $loaders;
    }

    public function load(string $schemaName, string $id): ?string
    {
        foreach ($this->loaders as $loader) {
            if (null !== $document = $loader->load($schemaName, $id)) {
                return $document;
            }
        }

        return null;
    }

    /**
     * Null as soon as one of the loaders cannot list its documents.
     */
    public function getDocuments(string $schemaName): ?array
    {
        foreach ($this->loaders as $loader) {
            if (!$loader instanceof PersistedDocumentManifestInterface) {
                return null;
            }
        }

        $documents = [];
        $errors = [];
        foreach ($this->loaders as $loader) {
            /** @var PersistedDocumentManifestInterface $loader */
            $loaded = $loader->getDocuments($schemaName);
            if (null === $loaded) {
                return null;
            }

            foreach ($loaded as $id => $document) {
                // an old version of a client would get the document of another one
                if (isset($documents[$id]) && $documents[$id] !== $document) {
                    $errors[] = sprintf('"%s" is the ID of different documents.', $id);
                }
                $documents[$id] ??= $document;
            }
        }

        if ([] !== $errors) {
            throw new InvalidManifestException(sprintf('The persisted documents of the schema "%s" are not valid:', $schemaName), $errors);
        }

        return $documents;
    }

    public function getFiles(): array
    {
        $files = [];
        foreach ($this->loaders as $loader) {
            if ($loader instanceof PersistedDocumentManifestInterface) {
                foreach ($loader->getFiles() as $file) {
                    $files[] = $file;
                }
            }
        }

        return $files;
    }
}
