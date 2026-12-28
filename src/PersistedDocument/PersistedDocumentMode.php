<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\PersistedDocument;

use InvalidArgumentException;

use function array_map;
use function implode;
use function is_string;
use function json_encode;
use function sprintf;

enum PersistedDocumentMode: string
{
    /** As if nothing was configured. */
    case Disabled = 'disabled';
    /** IDs are resolved, any other document is accepted. */
    case Allow = 'allow';
    /** Same as allow, each document that was not referenced by its ID is reported. */
    case Log = 'log';
    /** Only registered documents referenced by their ID are executed. */
    case Enforce = 'enforce';

    /**
     * An unknown value is never replaced by a default one: it could silently switch the protection off.
     *
     * @throws InvalidArgumentException
     */
    public static function parse(mixed $value, string $schemaName): self
    {
        return (is_string($value) ? self::tryFrom($value) : null) ?? throw new InvalidArgumentException(sprintf(
            'Unknown mode %s for the persisted documents of the schema "%s", expected one of: %s.',
            json_encode($value),
            $schemaName,
            implode(', ', array_map(static fn (self $mode): string => $mode->value, self::cases()))
        ));
    }
}
