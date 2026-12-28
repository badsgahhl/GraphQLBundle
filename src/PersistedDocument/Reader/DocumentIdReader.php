<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\PersistedDocument\Reader;

use Overblog\GraphQLBundle\PersistedDocument\DocumentReference;
use Overblog\GraphQLBundle\PersistedDocument\Exception\PersistedDocumentException;
use Overblog\GraphQLBundle\Request\ParserInterface;

use function is_string;

/**
 * {"documentId": "<id>"}. Not settled in the GraphQL over HTTP specification: this format may change.
 */
final class DocumentIdReader implements DocumentReferenceReaderInterface
{
    public function read(array $params): ?DocumentReference
    {
        $id = $params[ParserInterface::PARAM_DOCUMENT_ID] ?? null;
        if (null === $id) {
            return null;
        }

        return (is_string($id) ? DocumentReference::fromId($id) : null)
            ?? throw PersistedDocumentException::invalid('The ID of the document is not valid.');
    }
}
