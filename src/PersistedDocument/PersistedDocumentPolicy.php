<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\PersistedDocument;

use Closure;
use InvalidArgumentException;
use Overblog\GraphQLBundle\PersistedDocument\Exception\PersistedDocumentException;
use Overblog\GraphQLBundle\PersistedDocument\Loader\PersistedDocumentLoaderInterface;
use Overblog\GraphQLBundle\PersistedDocument\Reader\DocumentReferenceReaderInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * What is accepted by one schema.
 */
final class PersistedDocumentPolicy
{
    private string $schemaName;
    private mixed $mode;
    /** @var Closure(): PersistedDocumentLoaderInterface */
    private Closure $loader;
    /** @var iterable<DocumentReferenceReaderInterface> */
    private iterable $readers;
    private RegisteredDocuments $registeredDocuments;
    private EventDispatcherInterface $dispatcher;
    private string $rejectionMessage;
    private string $rejectionCode;
    private int $rejectionStatusCode;
    private ?LoggerInterface $logger;

    /**
     * @param mixed                                       $mode    only checked here, it may come from an environment variable
     * @param Closure(): PersistedDocumentLoaderInterface $loader
     * @param iterable<DocumentReferenceReaderInterface>  $readers
     */
    public function __construct(
        string $schemaName,
        mixed $mode,
        Closure $loader,
        iterable $readers,
        RegisteredDocuments $registeredDocuments,
        EventDispatcherInterface $dispatcher,
        string $rejectionMessage,
        string $rejectionCode,
        int $rejectionStatusCode,
        ?LoggerInterface $logger = null
    ) {
        $this->schemaName = $schemaName;
        $this->mode = $mode;
        $this->loader = $loader;
        $this->readers = $readers;
        $this->registeredDocuments = $registeredDocuments;
        $this->dispatcher = $dispatcher;
        $this->rejectionMessage = $rejectionMessage;
        $this->rejectionCode = $rejectionCode;
        $this->rejectionStatusCode = $rejectionStatusCode;
        $this->logger = $logger;
    }

    /**
     * Null when the operations of the request are executed as if there was no policy.
     *
     * @throws InvalidArgumentException when the mode is unknown
     */
    public function guard(Request $request): ?PersistedDocumentGuard
    {
        $mode = PersistedDocumentMode::parse($this->mode, $this->schemaName);
        if (PersistedDocumentMode::Disabled === $mode) {
            return null;
        }

        return new PersistedDocumentGuard(
            $request,
            $this->schemaName,
            $mode,
            ($this->loader)(),
            $this->readers,
            $this->registeredDocuments,
            $this->dispatcher,
            new PersistedDocumentException($this->rejectionMessage, $this->rejectionCode, $this->rejectionStatusCode),
            $this->logger
        );
    }
}
