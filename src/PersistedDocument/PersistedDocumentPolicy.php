<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\PersistedDocument;

use Closure;
use InvalidArgumentException;
use LogicException;
use Overblog\GraphQLBundle\PersistedDocument\Bypass\PersistedDocumentBypassInterface;
use Overblog\GraphQLBundle\PersistedDocument\Exception\PersistedDocumentException;
use Overblog\GraphQLBundle\PersistedDocument\Loader\PersistedDocumentLoaderInterface;
use Overblog\GraphQLBundle\PersistedDocument\Reader\DocumentReferenceReaderInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;

use function get_debug_type;
use function is_callable;
use function sprintf;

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
    /** @var (Closure(): object)|null */
    private ?Closure $bypass;
    private ?LoggerInterface $logger;
    /** @var array{name: list<string>, version: list<string>} */
    private array $clientHeaders;

    /**
     * @param mixed                                            $mode          only checked here, it may come from an environment variable
     * @param Closure(): PersistedDocumentLoaderInterface      $loader
     * @param iterable<DocumentReferenceReaderInterface>       $readers
     * @param (Closure(): object)|null                         $bypass        gives a PersistedDocumentBypassInterface, or a callable with the same signature
     * @param array{name: list<string>, version: list<string>} $clientHeaders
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
        ?Closure $bypass = null,
        ?LoggerInterface $logger = null,
        array $clientHeaders = ['name' => [], 'version' => []]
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
        $this->bypass = $bypass;
        $this->logger = $logger;
        $this->clientHeaders = $clientHeaders;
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
            PersistedDocumentMode::Enforce === $mode && !$this->isTrusted($request)
                ? new PersistedDocumentException($this->rejectionMessage, $this->rejectionCode, $this->rejectionStatusCode)
                : null,
            $this->logger,
            $this->clientHeaders
        );
    }

    private function isTrusted(Request $request): bool
    {
        if (null === $this->bypass) {
            return false;
        }

        $bypass = ($this->bypass)();
        if ($bypass instanceof PersistedDocumentBypassInterface) {
            return $bypass->isTrusted($request, $this->schemaName);
        }

        if (!is_callable($bypass)) {
            throw new LogicException(sprintf(
                'The bypass of the persisted documents of the schema "%s" must be callable or implement "%s", got "%s".',
                $this->schemaName,
                PersistedDocumentBypassInterface::class,
                get_debug_type($bypass)
            ));
        }

        return true === $bypass($request, $this->schemaName);
    }
}
