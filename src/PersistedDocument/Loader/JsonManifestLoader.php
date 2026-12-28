<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\PersistedDocument\Loader;

use JsonException;
use Overblog\GraphQLBundle\PersistedDocument\DocumentReference;
use Overblog\GraphQLBundle\PersistedDocument\Exception\InvalidManifestException;
use stdClass;

use function file_get_contents;
use function get_object_vars;
use function is_file;
use function is_string;
use function json_decode;
use function json_encode;
use function sprintf;
use function trim;

use const JSON_THROW_ON_ERROR;

/**
 * A JSON object with a document by ID, as "persisted-documents.json" of the client preset of graphql-codegen.
 */
final class JsonManifestLoader implements PersistedDocumentManifestInterface
{
    private string $file;
    private ?string $schemaName;

    /** @var array<string, string>|null */
    private ?array $documents = null;

    /**
     * @param string|null $schemaName the only schema the documents are registered for, null for every schema using this loader
     */
    public function __construct(string $file, ?string $schemaName = null)
    {
        $this->file = $file;
        $this->schemaName = $schemaName;
    }

    public function load(string $schemaName, string $id): ?string
    {
        return $this->getDocuments($schemaName)[$id] ?? null;
    }

    public function getDocuments(string $schemaName): array
    {
        if (null !== $this->schemaName && $schemaName !== $this->schemaName) {
            return [];
        }

        return $this->documents ??= $this->read();
    }

    public function getFiles(): array
    {
        return [$this->file];
    }

    /**
     * @return array<string, string>
     */
    private function read(): array
    {
        $content = is_file($this->file) ? file_get_contents($this->file) : false;
        if (false === $content) {
            throw new InvalidManifestException(sprintf('The manifest of persisted documents "%s" cannot be read.', $this->file));
        }

        try {
            $manifest = json_decode($content, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidManifestException(sprintf('The manifest of persisted documents "%s" is not valid JSON: %s.', $this->file, $e->getMessage()));
        }

        if (!$manifest instanceof stdClass) {
            throw new InvalidManifestException(sprintf('The manifest of persisted documents "%s" must be a JSON object with a document by ID.', $this->file));
        }

        $documents = [];
        $errors = [];
        foreach (get_object_vars($manifest) as $id => $document) {
            $id = (string) $id;
            $reference = DocumentReference::fromId($id);

            if (null === $reference) {
                $errors[] = sprintf('%s is not a valid ID.', json_encode($id));
            } elseif (!is_string($document) || '' === trim($document)) {
                $errors[] = sprintf('"%s" is not a document.', $id);
            } elseif ($reference->isHash() && !$reference->isHashOf($document)) {
                $errors[] = sprintf('"%s" is not the hash of its document.', $id);
            } else {
                $documents[$reference->getId()] = $document;
            }
        }

        if ([] !== $errors) {
            throw new InvalidManifestException(sprintf('The manifest of persisted documents "%s" is not valid:', $this->file), $errors);
        }

        return $documents;
    }
}
