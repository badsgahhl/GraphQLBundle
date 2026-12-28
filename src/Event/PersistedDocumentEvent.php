<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Event;

use Overblog\GraphQLBundle\PersistedDocument\PersistedDocumentMode;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * What the client sent is only available from the request. The operation name, the ID and the name and
 * version of the client are chosen by the client too: do not write them to a log as they are.
 */
final class PersistedDocumentEvent extends Event
{
    private Request $request;
    private string $schemaName;
    private PersistedDocumentMode $mode;
    private ?string $id;
    private ?string $operationName;
    private bool $rejected;
    private ?string $reason;

    public function __construct(
        Request $request,
        string $schemaName,
        PersistedDocumentMode $mode,
        ?string $id,
        ?string $operationName,
        bool $rejected = false,
        ?string $reason = null
    ) {
        $this->request = $request;
        $this->schemaName = $schemaName;
        $this->mode = $mode;
        $this->id = $id;
        $this->operationName = $operationName;
        $this->rejected = $rejected;
        $this->reason = $reason;
    }

    public function getRequest(): Request
    {
        return $this->request;
    }

    public function getSchemaName(): string
    {
        return $this->schemaName;
    }

    public function getMode(): PersistedDocumentMode
    {
        return $this->mode;
    }

    /**
     * The ID the client sent, the hash of the document when it was sent without ID, null when there is
     * nothing that can be one.
     */
    public function getId(): ?string
    {
        return $this->id;
    }

    /**
     * The "operationName" parameter, null when the client did not send it.
     */
    public function getOperationName(): ?string
    {
        return $this->operationName;
    }

    /**
     * Whether the operation is refused.
     */
    public function isRejected(): bool
    {
        return $this->rejected;
    }

    /**
     * Why a reference did not lead to a document, null for the other events.
     */
    public function getReason(): ?string
    {
        return $this->reason;
    }

    public function getClientName(): ?string
    {
        return $this->getClientHeader('name');
    }

    public function getClientVersion(): ?string
    {
        return $this->getClientHeader('version');
    }

    private function getClientHeader(string $name): ?string
    {
        // the headers of the clients of Apollo, and the ones other clients settled on
        return $this->request->headers->get('apollographql-client-'.$name) ?? $this->request->headers->get('graphql-client-'.$name);
    }
}
