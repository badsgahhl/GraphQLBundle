<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\PersistedDocument;

use Closure;
use GraphQL\Error\ClientAware;
use GraphQL\Error\CoercionError;
use GraphQL\Error\Error;
use GraphQL\Error\SyntaxError;
use GraphQL\Executor\ExecutionResult;
use GraphQL\Language\AST\VariableDefinitionNode;

use function array_map;
use function preg_match;

/**
 * What graphql-php says about documents and variables describes the schema ("Field "x" is not defined by type
 * "OrderInput". Did you mean "internalNote"?"): replaces it by neutral messages.
 *
 * Only what is sent changes: the errors of the result, given to the listeners, are left as they are.
 */
final class RequestErrorFilter
{
    public const INVALID_VARIABLES = 'The variables are not valid.';
    public const INVALID_DOCUMENT = 'The document is not valid.';

    /**
     * @var (Closure(ExecutionResult): ?callable)|null
     */
    private static ?Closure $getErrorsHandler = null;

    public static function apply(ExecutionResult $result): void
    {
        self::$getErrorsHandler ??= Closure::bind(
            static fn (ExecutionResult $result): ?callable => $result->errorsHandler,
            null,
            ExecutionResult::class
        );
        $errorsHandler = (self::$getErrorsHandler)($result) ?? static fn (array $errors, callable $formatter): array => array_map($formatter, $errors);

        $result->setErrorsHandler(static fn (array $errors, callable $formatter): array => $errorsHandler(
            $errors,
            // the error is formatted, and the listeners called, before
            static fn (Error $error): array => self::filter($error, $formatter($error))
        ));
    }

    /**
     * @param array<string, mixed> $formattedError
     *
     * @return array<string, mixed>
     */
    private static function filter(Error $error, array $formattedError): array
    {
        $message = self::getNeutralMessage($error);
        if (null !== $message) {
            $formattedError['message'] = $message;
        }

        return $formattedError;
    }

    private static function getNeutralMessage(Error $error): ?string
    {
        // An error with a path comes from a field that was executed: from the application, except for these ones.
        if (null !== $error->getPath()) {
            return 1 === preg_match('/^Argument "\w+" (?:of (?:non-null|required) type|has invalid value) /', $error->getMessage())
                ? self::INVALID_VARIABLES
                : null;
        }

        if ($error instanceof SyntaxError) {
            return self::INVALID_DOCUMENT;
        }

        // without nodes, it says nothing about the schema (complexity, depth, name of the operation)
        $node = ($error->getNodes() ?? [])[0] ?? null;
        if (null === $node) {
            return null;
        }

        return self::getApplicationMessage($error) ?? ($node instanceof VariableDefinitionNode ? self::INVALID_VARIABLES : self::INVALID_DOCUMENT);
    }

    /**
     * What an input type of the application wrote for clients when it refused the value, without what
     * graphql-php adds around (variable, path, value). Errors of graphql-php do not count, even when the
     * application maps them to a user error: its enums suggest values.
     */
    private static function getApplicationMessage(Error $error): ?string
    {
        $exception = $error->getPrevious();
        if ($exception instanceof CoercionError) {
            $exception = $exception->getPrevious();
        }

        return $exception instanceof ClientAware && $exception->isClientSafe() && !$exception instanceof Error && !$exception->getPrevious() instanceof Error
            ? $exception->getMessage()
            : null;
    }
}
