<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\PersistedDocument\Reader;

use Overblog\GraphQLBundle\PersistedDocument\DocumentReference;
use Overblog\GraphQLBundle\PersistedDocument\Exception\PersistedDocumentException;
use Overblog\GraphQLBundle\Request\ParserInterface;

use function is_array;
use function is_string;
use function json_decode;
use function preg_match;

/**
 * {"extensions": {"persistedQuery": {"version": 1, "sha256Hash": "<hex>"}}}.
 *
 * Only the format of the automatic persisted queries of Apollo: a hash sent with a query never registers the query.
 */
final class ApolloPersistedQueryReader implements DocumentReferenceReaderInterface
{
    private bool $accepted;

    /**
     * @param bool $accepted when false, clients are told to send documents instead
     */
    public function __construct(bool $accepted = true)
    {
        $this->accepted = $accepted;
    }

    public function read(array $params): ?DocumentReference
    {
        $extensions = $params[ParserInterface::PARAM_EXTENSIONS] ?? null;
        if (is_string($extensions)) {
            // a parameter of the URL or of a form
            $extensions = json_decode($extensions, true);
        }

        $persistedQuery = is_array($extensions) ? $extensions['persistedQuery'] ?? null : null;
        if (null === $persistedQuery) {
            return null;
        }

        if (!$this->accepted) {
            if (null !== ($params[ParserInterface::PARAM_QUERY] ?? null)) {
                return null;
            }

            throw PersistedDocumentException::notSupported();
        }

        if (!is_array($persistedQuery) || 1 !== ($persistedQuery['version'] ?? null)) {
            throw PersistedDocumentException::notSupported();
        }

        $hash = $persistedQuery['sha256Hash'] ?? null;
        if (!is_string($hash) || 1 !== preg_match('/^[0-9a-f]{64}$/Di', $hash)) {
            throw PersistedDocumentException::invalid('The hash of the persisted query is not valid.');
        }

        return DocumentReference::fromId($hash);
    }
}
