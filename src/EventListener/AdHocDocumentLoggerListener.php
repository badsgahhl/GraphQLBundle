<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\EventListener;

use Overblog\GraphQLBundle\Event\PersistedDocumentEvent;
use Overblog\GraphQLBundle\PersistedDocument\PersistedDocumentMode;
use Psr\Log\LoggerInterface;

use function preg_match;

/**
 * Writes the documents that would be rejected to the log when the mode is "log": their hash, never
 * their text nor the variables, which may contain personal data.
 */
final class AdHocDocumentLoggerListener
{
    private ?LoggerInterface $logger;

    public function __construct(?LoggerInterface $logger = null)
    {
        $this->logger = $logger;
    }

    public function onAdHocDocument(PersistedDocumentEvent $event): void
    {
        if (null === $this->logger || PersistedDocumentMode::Log !== $event->getMode()) {
            return;
        }

        $this->logger->notice('A GraphQL document that is not persisted was executed.', [
            'schema' => $event->getSchemaName(),
            'id' => $event->getId(),
            'operation' => self::clean($event->getOperationName(), '/^[_A-Za-z][_0-9A-Za-z]{0,99}$/D'),
            'client' => self::clean($event->getClientName(), '/^[\w .@\/-]{1,100}$/D'),
            'client_version' => self::clean($event->getClientVersion(), '/^[\w .+-]{1,50}$/D'),
        ]);
    }

    /**
     * The client can write anything there.
     */
    private static function clean(?string $value, string $pattern): ?string
    {
        return null === $value || 1 === preg_match($pattern, $value) ? $value : '(invalid)';
    }
}
