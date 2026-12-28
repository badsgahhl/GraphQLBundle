<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\PersistedDocument;

use Overblog\GraphQLBundle\PersistedDocument\Exception\PersistedDocumentException;
use Overblog\GraphQLBundle\PersistedDocument\Loader\PersistedDocumentLoaderInterface;
use Overblog\GraphQLBundle\PersistedDocument\Reader\DocumentReferenceReaderInterface;
use Overblog\GraphQLBundle\Request\ParserInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

use function is_string;

/**
 * Decides which document is executed for the operations of one HTTP request.
 */
final class PersistedDocumentGuard
{
    private string $schemaName;
    private PersistedDocumentMode $mode;
    private PersistedDocumentLoaderInterface $loader;
    /** @var iterable<DocumentReferenceReaderInterface> */
    private iterable $readers;
    private RegisteredDocuments $registeredDocuments;
    private PersistedDocumentException $rejection;
    private ?LoggerInterface $logger;

    /**
     * @param iterable<DocumentReferenceReaderInterface> $readers
     * @param PersistedDocumentException                 $rejection the only answer when the mode is "enforce", whatever is wrong
     */
    public function __construct(
        string $schemaName,
        PersistedDocumentMode $mode,
        PersistedDocumentLoaderInterface $loader,
        iterable $readers,
        RegisteredDocuments $registeredDocuments,
        PersistedDocumentException $rejection,
        ?LoggerInterface $logger = null
    ) {
        $this->schemaName = $schemaName;
        $this->mode = $mode;
        $this->loader = $loader;
        $this->readers = $readers;
        $this->registeredDocuments = $registeredDocuments;
        $this->rejection = $rejection;
        $this->logger = $logger;
    }

    /**
     * Replaces the reference to a document by the document. When documents of clients are not accepted,
     * the "query" parameter returned always comes from the loader.
     *
     * @param array<string, mixed> $params parameters of one operation
     *
     * @return array<string, mixed>
     *
     * @throws PersistedDocumentException when the operation must not be executed
     */
    public function resolve(array $params): array
    {
        // some clients send an empty document with the ID
        if ('' === ($params[ParserInterface::PARAM_QUERY] ?? null)) {
            $params[ParserInterface::PARAM_QUERY] = null;
        }
        $query = $params[ParserInterface::PARAM_QUERY] ?? null;

        try {
            $reference = $this->readReference($params);
            $document = null;

            if (null !== $reference) {
                if (null !== $query && !(is_string($query) && $reference->isHashOf($query))) {
                    throw PersistedDocumentException::invalid('The ID is not the hash of the document.');
                }

                $document = $this->load($reference);
                if (null === $document && null === $query) {
                    throw PersistedDocumentException::notFound();
                }
            }
        } catch (PersistedDocumentException $e) {
            throw $this->isEnforced() ? $this->rejection : $e;
        }

        if (null === $document) {
            return $this->acceptAdHocDocument($params, $query);
        }

        $this->registeredDocuments->add($this->schemaName, $document);
        $params[ParserInterface::PARAM_QUERY] = $document;

        return $params;
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function acceptAdHocDocument(array $params, mixed $query): array
    {
        if ($this->isEnforced()) {
            throw $this->rejection;
        }

        if (!is_string($query)) {
            throw new BadRequestHttpException(null === $query ? 'Must provide query parameter' : 'The query parameter must be a string');
        }

        return $params;
    }

    private function isEnforced(): bool
    {
        return PersistedDocumentMode::Enforce === $this->mode;
    }

    /**
     * @param array<string, mixed> $params
     */
    private function readReference(array $params): ?DocumentReference
    {
        $reference = null;
        foreach ($this->readers as $reader) {
            $read = $reader->read($params);

            if (null !== $read && null !== $reference && $read->getId() !== $reference->getId()) {
                throw PersistedDocumentException::invalid('The request refers to different documents.');
            }
            $reference ??= $read;
        }

        return $reference;
    }

    private function load(DocumentReference $reference): ?string
    {
        $document = $this->loader->load($this->schemaName, $reference->getId());

        // manifests are checked when they are read, not what other loaders return
        if (null !== $document && $reference->isHash() && !$reference->isHashOf($document)) {
            if (null !== $this->logger) {
                $this->logger->error('A persisted GraphQL document does not match its hash, it is ignored.', [
                    'schema' => $this->schemaName,
                    'id' => $reference->getId(),
                ]);
            }

            return null;
        }

        return $document;
    }
}
