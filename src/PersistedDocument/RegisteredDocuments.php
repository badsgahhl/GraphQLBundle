<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\PersistedDocument;

use Symfony\Contracts\Service\ResetInterface;

/**
 * The registered documents of the current request. This is how the executor, which is only given a
 * string, knows that a document does not come from the client.
 */
final class RegisteredDocuments implements ResetInterface
{
    /** @var array<string, array<string, true>> */
    private array $documents = [];

    public function add(string $schemaName, string $document): void
    {
        $this->documents[$schemaName][$document] = true;
    }

    public function has(string $schemaName, string $document): bool
    {
        return isset($this->documents[$schemaName][$document]);
    }

    public function reset(): void
    {
        $this->documents = [];
    }
}
