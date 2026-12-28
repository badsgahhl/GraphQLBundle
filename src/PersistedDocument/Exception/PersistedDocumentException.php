<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\PersistedDocument\Exception;

use RuntimeException;

/**
 * An operation that is not executed, and what the client is told about it.
 */
final class PersistedDocumentException extends RuntimeException
{
    private string $errorCode;
    private int $statusCode;

    public function __construct(string $message, string $errorCode, int $statusCode)
    {
        parent::__construct($message);
        $this->errorCode = $errorCode;
        $this->statusCode = $statusCode;
    }

    /**
     * Message, code and status expected by the clients of Apollo: they send the document again, in full.
     */
    public static function notFound(): self
    {
        return new self('PersistedQueryNotFound', 'PERSISTED_QUERY_NOT_FOUND', 200);
    }

    /**
     * The clients of Apollo stop sending hashes.
     */
    public static function notSupported(): self
    {
        return new self('PersistedQueryNotSupported', 'PERSISTED_QUERY_NOT_SUPPORTED', 200);
    }

    public static function invalid(string $message): self
    {
        return new self($message, 'BAD_REQUEST', 400);
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    /**
     * @return array{errors: array<array{message: string, extensions: array{code: string}}>}
     */
    public function toArray(): array
    {
        return ['errors' => [['message' => $this->getMessage(), 'extensions' => ['code' => $this->errorCode]]]];
    }
}
