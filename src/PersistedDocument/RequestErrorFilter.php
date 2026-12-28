<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\PersistedDocument;

use Closure;
use GraphQL\Error\ClientAware;
use GraphQL\Error\CoercionError;
use GraphQL\Error\Error;
use GraphQL\Executor\ExecutionResult;
use GraphQL\Language\AST\VariableDefinitionNode;

use function array_map;

/**
 * What graphql-php says about invalid variables describes the schema ("Field "x" is not defined by type
 * "OrderInput". Did you mean "internalNote"?"), and variables are not part of the registered document.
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
        // An error with a path comes from a field that was executed, one without nodes says nothing about
        // the schema (complexity, depth, name of the operation).
        $node = ($error->getNodes() ?? [])[0] ?? null;
        if (null !== $error->getPath() || null === $node) {
            return $formattedError;
        }

        $formattedError['message'] = $node instanceof VariableDefinitionNode
            ? self::getScalarMessage($error) ?? self::INVALID_VARIABLES
            : self::INVALID_DOCUMENT;

        return $formattedError;
    }

    /**
     * What a scalar of the application wrote for clients when it refused the value, without what graphql-php
     * adds around (variable, path, value). Errors of graphql-php itself do not count: its enums suggest values.
     */
    private static function getScalarMessage(Error $error): ?string
    {
        $coercionError = $error->getPrevious();
        $exception = $coercionError instanceof CoercionError ? $coercionError->getPrevious() : null;

        return $exception instanceof ClientAware && $exception->isClientSafe() && !$exception instanceof Error ? $exception->getMessage() : null;
    }
}
