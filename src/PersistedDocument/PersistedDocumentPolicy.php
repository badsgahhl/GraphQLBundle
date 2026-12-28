<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\PersistedDocument;

use Closure;
use InvalidArgumentException;
use LogicException;
use Overblog\GraphQLBundle\PersistedDocument\Exception\PersistedDocumentException;
use Overblog\GraphQLBundle\PersistedDocument\Loader\PersistedDocumentLoaderInterface;
use Overblog\GraphQLBundle\PersistedDocument\Reader\DocumentReferenceReaderInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Throwable;

use function get_debug_type;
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
    private ?Closure $modeResolver;
    private ?bool $neutralErrors;
    private ?int $maxAdHocTokens;
    private ?LoggerInterface $logger;
    /** @var array{name: list<string>, version: list<string>} */
    private array $clientHeaders;

    /**
     * @param mixed                                            $mode          only checked here, it may come from an environment variable
     * @param Closure(): PersistedDocumentLoaderInterface      $loader
     * @param iterable<DocumentReferenceReaderInterface>       $readers
     * @param (Closure(): object)|null                         $modeResolver  gives a PersistedDocumentModeResolverInterface, used instead of the mode
     * @param bool|null                                        $neutralErrors null: only when the mode is "enforce"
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
        ?Closure $modeResolver = null,
        ?bool $neutralErrors = null,
        ?int $maxAdHocTokens = null,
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
        $this->modeResolver = $modeResolver;
        $this->neutralErrors = $neutralErrors;
        $this->maxAdHocTokens = $maxAdHocTokens;
        $this->logger = $logger;
        $this->clientHeaders = $clientHeaders;
    }

    /**
     * Null when the operations of the request are executed as if there was no policy.
     *
     * @throws InvalidArgumentException when the configured mode is unknown
     */
    public function guard(Request $request): ?PersistedDocumentGuard
    {
        $mode = $this->getMode($request);
        $neutralErrors = $this->neutralErrors ?? PersistedDocumentMode::Enforce === $mode;

        if (PersistedDocumentMode::Disabled === $mode && !$neutralErrors && null === $this->maxAdHocTokens) {
            return null;
        }

        return new PersistedDocumentGuard(
            $request,
            $this->schemaName,
            $mode,
            $this->loader,
            $this->readers,
            $this->registeredDocuments,
            $this->dispatcher,
            new PersistedDocumentException($this->rejectionMessage, $this->rejectionCode, $this->rejectionStatusCode),
            $neutralErrors,
            $this->maxAdHocTokens,
            $this->logger,
            $this->clientHeaders
        );
    }

    private function getMode(Request $request): PersistedDocumentMode
    {
        if (null === $this->modeResolver) {
            return PersistedDocumentMode::parse($this->mode, $this->schemaName);
        }

        try {
            $resolver = ($this->modeResolver)();
            if (!$resolver instanceof PersistedDocumentModeResolverInterface) {
                throw new LogicException(sprintf('"%s" does not implement "%s".', get_debug_type($resolver), PersistedDocumentModeResolverInterface::class));
            }

            return $resolver->resolveMode($request, $this->schemaName);
        } catch (Throwable $e) {
            // Closed, but not down: registered documents are still executed.
            if (null !== $this->logger) {
                $this->logger->critical('The mode of the persisted GraphQL documents of the schema "{schema}" cannot be resolved, "enforce" is used.', [
                    'schema' => $this->schemaName,
                    'exception' => $e,
                ]);
            }

            return PersistedDocumentMode::Enforce;
        }
    }
}
