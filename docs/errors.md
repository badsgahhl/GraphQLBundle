# Errors

When a resolver throws an exception, graphql-php records an error and resolves the field to `null`. The bundle's error handler then decides what the client sees. It keeps messages that are meant for clients, hides all other messages, maps your own exceptions, moves warnings to `extensions.warnings`, and logs.

## What the client sees

| Thrown in a resolver | Appears in | Message |
|---|---|---|
| `UserError` (`Overblog\GraphQLBundle\Error\UserError` or `GraphQL\Error\UserError`) | `errors` | as thrown |
| `Overblog\GraphQLBundle\Error\UserErrors` | `errors`, one entry per error | as thrown |
| `Overblog\GraphQLBundle\Error\UserWarning` | `extensions.warnings` | as thrown |
| An exception listed under `exceptions.errors` or `exceptions.warnings` | `errors` or `extensions.warnings` | the exception's message |
| Another exception that implements `GraphQL\Error\ClientAware` and returns `true` from `isClientSafe()` | `errors` | as thrown |
| Any other exception | `errors` | `internal_error_message`, by default `Internal server Error` |

Errors that do not come from an exception keep their message. These are syntax errors, validation errors such as `Cannot query field ...`, and the [query limits](security/query-limits.md).

Hiding messages does not depend on debug mode. In every environment an internal exception shows the `internal_error_message`; debug mode only adds details, see [Debug output](#debug-output).

In every case the field resolves to `null`. On a non-null field, the `null` goes up to the nearest nullable parent. If a non-null root field becomes `null`, the response has no `data` key.

## Errors and warnings from resolvers

### UserError

Throw a `UserError` for a problem the client should know about:

```php
use Overblog\GraphQLBundle\Error\UserError;

// in App\GraphQL\Mutation\PostMutation::publishPost()
if (null !== $post->getPublishedAt()) {
    throw new UserError(sprintf('Post "%s" is already published.', $id));
}
```

```json
{
  "errors": [
    {
      "message": "Post \"1\" is already published.",
      "locations": [{"line": 2, "column": 3}],
      "path": ["publishPost"]
    }
  ]
}
```

`publishPost` returns `Post!`, so there is no `data` key.

### UserErrors

`UserErrors` reports several errors for the same field. Each becomes its own entry in `errors`, with the same `path` and `locations`. It accepts messages as strings and `UserError` objects; anything else throws an `InvalidArgumentException`.

```php
use Overblog\GraphQLBundle\Error\UserErrors;

// in App\GraphQL\Mutation\PostMutation::createPost()
throw new UserErrors(['The title must not be empty.', 'A post can have at most 5 tags.']);
```

To validate input with Symfony constraints instead, see [Validation](validation.md).

### UserWarning

A `UserWarning` ends the resolver like any exception, and the field resolves to `null`. The message goes to `extensions.warnings` instead of `errors`, so clients that treat any entry in `errors` as a failure keep working. The blog no longer supports the `status` filter on `posts`, and old clients get a warning instead of an error:

```php
use Overblog\GraphQLBundle\Error\UserWarning;

// in the resolver of Query.posts
if (null !== $status) {
    throw new UserWarning('Filtering posts by status is no longer supported.');
}
```

```json
{
  "data": {
    "posts": null
  },
  "extensions": {
    "warnings": [
      {
        "message": "Filtering posts by status is no longer supported.",
        "locations": [{"line": 2, "column": 3}],
        "path": ["posts"]
      }
    ]
  }
}
```

[Access control](security/access-control.md) uses the same mechanism: a denied field adds the warning `Access denied to this field.`

## Configuration

All options with their defaults:

```yaml
# config/packages/graphql.yaml
overblog_graphql:
    errors_handler:
        enabled: true
        internal_error_message: 'Internal server Error'
        debug: '%kernel.debug%'
        rethrow_internal_exceptions: false
        log: true
        logger_service: logger
        map_exceptions_to_parent: false
        exceptions:
            errors: []
            warnings: []
```

`internal_error_message` cannot be empty. `errors_handler: false` is short for `enabled: false`; see [Turn the error handler off](#turn-the-error-handler-off).

## Map your own exceptions

Your application code may throw its own exceptions, for example when a post does not exist:

```php
namespace App\Exception;

final class PostNotFound extends \RuntimeException
{
}
```

```php
// in App\GraphQL\Mutation\PostMutation::publishPost()
$post = $this->posts->find($id) ?? throw new PostNotFound(sprintf('Post "%s" does not exist.', $id));
```

Unmapped, the client sees `Internal server Error`. List the class under `exceptions.errors` to show its message as an error, or under `exceptions.warnings` to show it as a warning:

```yaml
# config/packages/graphql.yaml
overblog_graphql:
    errors_handler:
        exceptions:
            errors:
                - App\Exception\PostNotFound
```

- By default only the exact class matches. With `map_exceptions_to_parent: true`, an entry also matches subclasses and classes that implement a listed interface. An exact match always wins over a parent match.
- The client sees the exception's message. Map only exceptions whose messages are safe to show.
- Exceptions that implement `GraphQL\Error\ClientAware` are never mapped; they keep their own behavior.
- The mapped error keeps the original exception as its previous exception, so the logger still records it, at level `error` or `warning`.

## Custom exception converter

The mapping is done by a service that implements `Overblog\GraphQLBundle\Error\ExceptionConverterInterface`. Replace it when a static list of classes is not enough and you need to decide per exception. The converter only chooses how an exception is treated: return a `UserError` to show it as an error, a `UserWarning` to show it as a warning, or the exception itself to keep it internal.

> [!NOTE]
> The client always sees the message of the original exception, whatever the converter returns. To show a different message, throw a `UserError` with that message in the resolver.

This converter shows Symfony HTTP exceptions with a 4xx status as errors and passes everything else to the bundle's converter:

```php
namespace App\GraphQL\Error;

use Overblog\GraphQLBundle\Error\ExceptionConverter;
use Overblog\GraphQLBundle\Error\ExceptionConverterInterface;
use Overblog\GraphQLBundle\Error\UserError;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class BlogExceptionConverter implements ExceptionConverterInterface
{
    public function __construct(private ExceptionConverter $inner)
    {
    }

    public function convertException(Throwable $exception): Throwable
    {
        if ($exception instanceof HttpExceptionInterface && $exception->getStatusCode() < 500) {
            return new UserError($exception->getMessage(), 0, $exception);
        }

        return $this->inner->convertException($exception);
    }
}
```

Point the interface to your service:

```yaml
# config/services.yaml
services:
    Overblog\GraphQLBundle\Error\ExceptionConverterInterface:
        alias: App\GraphQL\Error\BlogExceptionConverter
```

The converter is only used while the error handler is enabled. Pass the original exception as the previous exception, as above: the logger uses it to record the real cause.

## Error codes in extensions

An exception can add an `extensions` entry to its error by implementing `GraphQL\Error\ProvidesExtensions`. Extend `UserError` so that the message is shown and the error is not logged as critical:

```php
namespace App\Exception;

use GraphQL\Error\ProvidesExtensions;
use Overblog\GraphQLBundle\Error\UserError;

final class CommentsClosed extends UserError implements ProvidesExtensions
{
    public function getExtensions(): ?array
    {
        return ['code' => 'COMMENTS_CLOSED'];
    }
}
```

When `addComment` throws `new CommentsClosed('Comments are closed for this post.')`, the client gets:

```json
{
  "errors": [
    {
      "message": "Comments are closed for this post.",
      "locations": [{"line": 2, "column": 3}],
      "path": ["addComment"],
      "extensions": {"code": "COMMENTS_CLOSED"}
    }
  ]
}
```

Your own exception can also implement `ClientAware` and return `true` from `isClientSafe()`. Its message is then shown, but the logger treats it like an internal error and logs it as critical. To add fields to errors that you do not throw yourself, listen to `graphql.error_formatting`; see [Events](events.md).

## Debug output

With `debug: true` (the default when `kernel.debug` is on) the error handler adds details under `extensions` of each error and warning:

| Key | Added for |
|---|---|
| `debugMessage` | errors whose message was replaced; it holds the original message |
| `file`, `line` | every error; for an exception, where it was thrown |
| `trace` | errors that come from an exception |

The message itself stays hidden. Keep `debug` off in production, because file paths and traces reveal your code.

## Rethrow internal exceptions

With `rethrow_internal_exceptions: true` the error handler throws the first exception that is not a `UserError` or `UserWarning` after mapping. This includes client-safe exceptions such as validation errors. Symfony then handles it like any exception from a controller: the client gets no GraphQL response, and in development you see the exception page with its stack trace. This helps in tests. Errors that do not come from an exception are never thrown.

## Logging

The bundle logs errors that wrap an exception:

| Error | Level | What is logged |
|---|---|---|
| `UserError` with a previous exception, including mapped errors | `error` | the previous exception |
| Validation error with a previous exception | `error` | the previous exception |
| `UserWarning` with a previous exception, including mapped warnings | `warning` | the previous exception |
| Any other exception, including client-safe ones | `critical` | the exception |
| `UserError`, `UserWarning` or validation error without a previous exception | not logged | |
| Errors that do not come from an exception | not logged | |

The message has this form, and the exception is in the log context under `exception`:

```text
[GraphQL] App\Exception\PostNotFound: Post "1" does not exist.[0] (caught throwable) at /app/src/GraphQL/Mutation/PostMutation.php line 31.
```

- `log: false` turns logging off.
- `logger_service` is the id of a PSR-3 logger service. With the default `logger`, nothing is logged when the application has no `logger` service. Any other id must exist, or the container fails to build.
- Logging happens while errors are formatted. Warnings are formatted during `graphql.post_executor`, errors when the result is converted to an array. The controller does that for every request; if you call `Overblog\GraphQLBundle\Request\Executor::execute()` yourself, call `toArray()` on the result, or errors are not logged.

## The error pipeline

1. graphql-php catches the exception, wraps it in a `GraphQL\Error\Error` with `path` and `locations`, and resolves the field to `null`.
2. On `graphql.post_executor`, the bundle's `ErrorHandlerListener` runs the error handler. It splits each `UserErrors` into single errors and passes each wrapped exception to the exception converter. Warnings move to `extensions.warnings` and are formatted right away. With `rethrow_internal_exceptions`, an internal exception is thrown here.
3. When the result is converted to an array, each error is formatted: the message is replaced unless it is client-safe, and debug details are added.
4. For each formatted error and warning the bundle dispatches `graphql.error_formatting`. The logger, the [validation](validation.md) formatter and your own listeners run here.

## Turn the error handler off

```yaml
# config/packages/graphql.yaml
overblog_graphql:
    errors_handler: false
```

Without the error handler:

- graphql-php formats errors itself. Client-safe exceptions keep their message; all others show `Internal server error`.
- A `UserWarning` appears in `errors`, not in `extensions.warnings`.
- `UserErrors` is not client-safe, so the client sees `Internal server error` instead of the messages.
- There is no exception mapping, no custom converter, no logging and no `graphql.error_formatting` event. Validation errors lose their `extensions.validation` entry.
- `errors_handler.debug` has no effect.

You can then format errors in your own `graphql.post_executor` listener with `setErrorFormatter()` and `setErrorsHandler()` on the result. See [Events](events.md) and [error handling in graphql-php](https://webonyx.github.io/graphql-php/error-handling/).

## Related

- [Events](events.md)
- [Access control](security/access-control.md)
- [Configuration reference](reference/configuration.md)
