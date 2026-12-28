<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\PersistedDocument;

use GraphQL\Executor\ExecutionResult;
use Overblog\GraphQLBundle\Event\Events;
use Overblog\GraphQLBundle\Event\PersistedDocumentEvent;
use Overblog\GraphQLBundle\PersistedDocument\Exception\InvalidManifestException;
use Overblog\GraphQLBundle\PersistedDocument\Exception\PersistedDocumentException;
use Overblog\GraphQLBundle\PersistedDocument\Loader\PersistedDocumentLoaderInterface;
use Overblog\GraphQLBundle\PersistedDocument\Reader\DocumentReferenceReaderInterface;
use Overblog\GraphQLBundle\Request\ParserInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

use function is_string;
use function substr;

/**
 * Decides which document is executed for the operations of one HTTP request.
 */
final class PersistedDocumentGuard
{
    private Request $request;
    private string $schemaName;
    private PersistedDocumentMode $mode;
    private PersistedDocumentLoaderInterface $loader;
    /** @var iterable<DocumentReferenceReaderInterface> */
    private iterable $readers;
    private RegisteredDocuments $registeredDocuments;
    private EventDispatcherInterface $dispatcher;
    private ?PersistedDocumentException $rejection;
    private ?LoggerInterface $logger;
    /** @var array{name: list<string>, version: list<string>} */
    private array $clientHeaders;

    /**
     * @param iterable<DocumentReferenceReaderInterface>       $readers
     * @param PersistedDocumentException|null                  $rejection     when set, only registered documents are accepted and this is the only answer to anything else
     * @param array{name: list<string>, version: list<string>} $clientHeaders headers with the name and the version of the client, the first one sent counts
     */
    public function __construct(
        Request $request,
        string $schemaName,
        PersistedDocumentMode $mode,
        PersistedDocumentLoaderInterface $loader,
        iterable $readers,
        RegisteredDocuments $registeredDocuments,
        EventDispatcherInterface $dispatcher,
        ?PersistedDocumentException $rejection,
        ?LoggerInterface $logger = null,
        array $clientHeaders = ['name' => [], 'version' => []]
    ) {
        $this->request = $request;
        $this->schemaName = $schemaName;
        $this->mode = $mode;
        $this->loader = $loader;
        $this->readers = $readers;
        $this->registeredDocuments = $registeredDocuments;
        $this->dispatcher = $dispatcher;
        $this->rejection = $rejection;
        $this->logger = $logger;
        $this->clientHeaders = $clientHeaders;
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

        $reference = null;
        $document = null;

        try {
            $reference = $this->readReference($params);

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
            $this->dispatch(Events::PERSISTED_DOCUMENT_NOT_FOUND, $params, $reference, true, $e->getMessage());

            throw $this->rejection ?? $e;
        }

        if (null === $document) {
            return $this->acceptAdHocDocument($params, $query);
        }

        /** @var DocumentReference $reference */
        $this->dispatch(Events::PERSISTED_DOCUMENT_RESOLVED, $params, $reference);
        $this->registeredDocuments->add($this->schemaName, $document);
        $params[ParserInterface::PARAM_QUERY] = $document;

        return $params;
    }

    /**
     * To be called before the result of an operation is sent.
     */
    public function filterErrors(ExecutionResult $result): void
    {
        if (null !== $this->rejection) {
            RequestErrorFilter::apply($result);
        }
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function acceptAdHocDocument(array $params, mixed $query): array
    {
        $reference = is_string($query) ? DocumentReference::fromDocument($query) : null;

        if (null !== $this->rejection) {
            $this->dispatch(Events::PERSISTED_DOCUMENT_AD_HOC, $params, $reference, true);

            throw $this->rejection;
        }

        if (!is_string($query)) {
            throw new BadRequestHttpException(null === $query ? 'Must provide query parameter' : 'The query parameter must be a string');
        }

        // in "enforce" mode, this is a trusted caller
        if (PersistedDocumentMode::Allow !== $this->mode) {
            $this->dispatch(Events::PERSISTED_DOCUMENT_AD_HOC, $params, $reference);
        }

        return $params;
    }

    /**
     * @param array<string, mixed> $params
     */
    private function dispatch(string $eventName, array $params, ?DocumentReference $reference, bool $rejected = false, ?string $reason = null): void
    {
        $operationName = $params[ParserInterface::PARAM_OPERATION_NAME] ?? null;

        $this->dispatcher->dispatch(new PersistedDocumentEvent(
            $this->request,
            $this->schemaName,
            $this->mode,
            null === $reference ? null : $reference->getId(),
            is_string($operationName) ? $operationName : null,
            $rejected,
            $reason,
            $this->getClientHeader('name'),
            $this->getClientHeader('version')
        ), $eventName);
    }

    private function getClientHeader(string $field): ?string
    {
        foreach ($this->clientHeaders[$field] as $header) {
            $value = $this->request->headers->get($header);
            if (null !== $value && '' !== $value) {
                return substr($value, 0, 255);
            }
        }

        return null;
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
        try {
            $document = $this->loader->load($this->schemaName, $reference->getId());
        } catch (InvalidManifestException $e) {
            // nothing is registered: the endpoint is not opened, and the client is not told
            if (null !== $this->logger) {
                $this->logger->critical('The persisted GraphQL documents of the schema "{schema}" cannot be loaded, none is available.', [
                    'schema' => $this->schemaName,
                    'exception' => $e,
                ]);
            }

            return null;
        }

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
