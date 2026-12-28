<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\PersistedDocument;

use function hash;
use function hash_equals;
use function preg_match;
use function str_starts_with;
use function strtolower;

/**
 * What a client sends instead of a document: "sha256:<hex>" or an opaque ID.
 */
final class DocumentReference
{
    public const SHA256_PREFIX = 'sha256:';

    private string $id;

    private function __construct(string $id)
    {
        $this->id = $id;
    }

    /**
     * Returns null when it cannot be the ID of a document.
     */
    public static function fromId(string $id): ?self
    {
        // graphql-codegen writes the hash without prefix
        if (1 === preg_match('/^(?:sha256:)?([0-9a-f]{64})$/Di', $id, $matches)) {
            return new self(self::SHA256_PREFIX.strtolower($matches[1]));
        }

        // Loaders may use the ID to build a key or a path: printable ASCII without spaces, bounded.
        if (str_starts_with($id, self::SHA256_PREFIX) || 1 !== preg_match('/^[\x21-\x7E]{1,255}$/D', $id)) {
            return null;
        }

        return new self($id);
    }

    public static function fromDocument(string $document): self
    {
        return new self(self::SHA256_PREFIX.hash('sha256', $document));
    }

    /**
     * Hashes are always "sha256:" followed by lower case hexadecimal digits, opaque IDs are left as they are.
     */
    public function getId(): string
    {
        return $this->id;
    }

    public function isHash(): bool
    {
        return str_starts_with($this->id, self::SHA256_PREFIX);
    }

    /**
     * Whether this is the hash of the document. An opaque ID says nothing about a document.
     */
    public function isHashOf(string $document): bool
    {
        return $this->isHash() && hash_equals($this->id, self::fromDocument($document)->id);
    }
}
