<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\PersistedDocument\Loader;

interface PersistedDocumentLoaderInterface
{
    /**
     * The document registered with this ID for this schema, null if there is none.
     *
     * The ID comes from the client: "sha256:" and 64 lower case hexadecimal digits, or an opaque ID
     * of 1 to 255 printable ASCII characters. It may contain "/" and "..".
     */
    public function load(string $schemaName, string $id): ?string;
}
