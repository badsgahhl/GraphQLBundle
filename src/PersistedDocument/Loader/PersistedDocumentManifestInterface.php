<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\PersistedDocument\Loader;

use Overblog\GraphQLBundle\PersistedDocument\Exception\InvalidManifestException;

/**
 * A loader whose documents are all known when the application is built. They are dumped as PHP files
 * when the cache is warmed up, and checked by the graphql:persisted-documents:validate command.
 */
interface PersistedDocumentManifestInterface extends PersistedDocumentLoaderInterface
{
    /**
     * All the documents of a schema by ID, null when they cannot be listed.
     *
     * @return array<string, string>|null
     *
     * @throws InvalidManifestException
     */
    public function getDocuments(string $schemaName): ?array;

    /**
     * The files the documents come from: in debug mode, they are dumped again when one of them changes.
     *
     * @return list<string>
     */
    public function getFiles(): array;
}
