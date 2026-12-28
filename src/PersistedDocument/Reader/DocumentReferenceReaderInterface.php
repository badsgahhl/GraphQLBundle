<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\PersistedDocument\Reader;

use Overblog\GraphQLBundle\PersistedDocument\DocumentReference;
use Overblog\GraphQLBundle\PersistedDocument\Exception\PersistedDocumentException;

/**
 * One way for clients to write a reference to a document in the parameters of an operation.
 */
interface DocumentReferenceReaderInterface
{
    /**
     * @param array<string, mixed> $params parameters of one operation, whatever the client sent
     *
     * @return DocumentReference|null null when the parameters have no reference written this way
     *
     * @throws PersistedDocumentException when they have one that cannot be used
     */
    public function read(array $params): ?DocumentReference;
}
