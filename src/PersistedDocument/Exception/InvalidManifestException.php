<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\PersistedDocument\Exception;

use RuntimeException;

use function array_slice;
use function count;
use function implode;
use function sprintf;

final class InvalidManifestException extends RuntimeException
{
    private const MAX_ERRORS_IN_MESSAGE = 5;

    /** @var list<string> */
    private array $errors;

    /**
     * @param list<string> $errors
     */
    public function __construct(string $message, array $errors = [])
    {
        $this->errors = $errors;

        if ([] !== $errors) {
            $message .= "\n- ".implode("\n- ", array_slice($errors, 0, self::MAX_ERRORS_IN_MESSAGE));
            if (count($errors) > self::MAX_ERRORS_IN_MESSAGE) {
                $message .= sprintf("\n- and %d more", count($errors) - self::MAX_ERRORS_IN_MESSAGE);
            }
        }

        parent::__construct($message);
    }

    /**
     * @return list<string>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
