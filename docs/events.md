# Events

The bundle dispatches [Symfony events](https://symfony.com/doc/current/event_dispatcher.html) around every GraphQL execution. Listen to them to fill the context, change the execution arguments, add data to the response, or change formatted errors.

## Event list

| Event name | Constant | Event class | Dispatched |
|---|---|---|---|
| `graphql.executor.context` | `Events::EXECUTOR_CONTEXT` | `ExecutorContextEvent` | At the start of every execution |
| `graphql.pre_executor` | `Events::PRE_EXECUTOR` | `ExecutorArgumentsEvent` | Right after that, before graphql-php runs the query |
| `graphql.post_executor` | `Events::POST_EXECUTOR` | `ExecutorResultEvent` | After the query ran, before the result is converted to an array |
| `graphql.error_formatting` | `Events::ERROR_FORMATTING` | `ErrorFormattingEvent` | Once for each error and each warning, when the error handler formats it |
| `graphql.type_loaded` | `Events::TYPE_LOADED` | `TypeLoadedEvent` | When a type is built |
| `Overblog\GraphQLBundle\Event\SchemaCompiledEvent` | none | `SchemaCompiledEvent` | After the type classes were generated |

`Events` and all event classes live in the namespace `Overblog\GraphQLBundle\Event`.

An execution is one query: each HTTP request to the endpoint, each entry of a [batch](resolvers/batching.md), and each call to `Overblog\GraphQLBundle\Request\Executor::execute()` from your own code.

## Event classes

### ExecutorContextEvent

`getExecutorContext(): ArrayObject` returns the context of the execution. Add entries to it; resolvers and expressions see it as `context`. The bundle's `RequestListener` stores the current `Request` under `request`.

### ExecutorArgumentsEvent

Holds the arguments for graphql-php. Every value has a getter and a setter, and the execution uses the values as the listeners leave them.

| Property | Type |
|---|---|
| `SchemaName` | `string` |
| `Schema` | `Overblog\GraphQLBundle\Definition\Type\ExtensibleSchema` |
| `RequestString` | `string`, the query document |
| `RootValue` | `mixed` |
| `ContextValue` | `ArrayObject`, the context from `graphql.executor.context` |
| `VariableValue` | `?array` |
| `OperationName` | `?string` |
| `StartTime` | `?float`, set when the event is created |

For example `getRootValue()` and `setRootValue()`. `setSchemaName()` only changes the name that later listeners and the profiler see; `setSchema()` changes the schema that runs.

### ExecutorResultEvent

- `getResult(): GraphQL\Executor\ExecutionResult`: change the result in place, for example `$result->extensions`, `$result->data` or `$result->errors`, or call `setErrorFormatter()` and `setErrorsHandler()`.
- `getExecutorArguments(): ExecutorArgumentsEvent`: the arguments the query ran with.

### ErrorFormattingEvent

- `getError(): GraphQL\Error\Error`: the error. `getPrevious()` returns the exception after [mapping](errors.md); for a mapped exception, the original exception is the previous one of that.
- `getFormattedError(): ArrayObject`: the formatted error that goes into the response. Change it in place; nested keys work, for example `$formatted['extensions']['code'] = 'X'`.

The event is dispatched only while the error handler is enabled. Warnings are formatted during `graphql.post_executor`, errors when the result is converted to an array.

### TypeLoadedEvent

- `getType(): GraphQL\Type\Definition\Type`: the type that was built. You can change it before the schema uses it.
- `getSchemaName(): ?string`: the schema that was executing when the type was built.

Types are built lazily, the first time a schema needs them, so the event fires once per type. In a [long-running worker](operations/long-running-workers.md) it fires again after a reset for the types that are built again, which are the types of resettable schemas.

### SchemaCompiledEvent

Has no methods. The bundle dispatches it under its class name after it generated the type classes: when you run `graphql:compile`, and during cache warmup when `definitions.auto_compile` is `true`. The pass that reads your types while Symfony builds the container does not dispatch it to your listeners. See [Compilation and cache](operations/compilation-and-cache.md).

## Register a listener

Use the `#[AsEventListener]` attribute with autoconfiguration:

```php
namespace App\EventListener;

use Overblog\GraphQLBundle\Event\Events;
use Overblog\GraphQLBundle\Event\ExecutorArgumentsEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener(event: Events::PRE_EXECUTOR)]
final class LogOperationName
{
    public function __invoke(ExecutorArgumentsEvent $event): void
    {
        // $event->getOperationName(), $event->getVariableValue(), ...
    }
}
```

Always pass `event:`. Without it, Symfony uses the class of the first parameter as the event name, here `ExecutorArgumentsEvent`. The bundle dispatches its events under the `graphql.*` names, so such a listener is never called, and Symfony reports no error. `SchemaCompiledEvent` is the only event dispatched under its class name.

Without the attribute, tag the service in YAML instead:

```yaml
# config/services.yaml
services:
    App\EventListener\LogOperationName:
        tags:
            - { name: kernel.event_listener, event: graphql.pre_executor, method: __invoke }
```

Use one of the two ways for each listener, not both.

## The bundle's own listeners

| Listener | Event | Priority | Registered when | Does |
|---|---|---|---|---|
| `EventListener\RequestListener` | `graphql.executor.context` | 0 | always | stores the current request in `context['request']` |
| `EventListener\DebugListener` | `graphql.pre_executor`, `graphql.post_executor` | 0 | `definitions.show_debug_info: true` | adds `extensions.debug` with time and memory |
| `EventListener\ErrorHandlerListener` | `graphql.post_executor` | 0 | `errors_handler` is enabled | maps exceptions, splits `UserErrors`, moves warnings |
| `DataCollector\GraphQLCollector` | `graphql.post_executor` | 0 | `profiler.enabled` | collects data for the profiler |
| `EventListener\ErrorLoggerListener` | `graphql.error_formatting` | 0 | `errors_handler` is enabled and `log: true` | logs errors |
| `Validator\Formatter` | `graphql.error_formatting` | 0 | always | adds `extensions.validation` for [validation](validation.md) errors |
| `EventListener\ValidationErrorsListener` | `graphql.error_formatting` | 0 | always | adds a `state` key to the error entry for invalid arguments from the `ArgumentsTransformer` |
| `EventListener\TypeDecoratorListener` | `graphql.type_loaded` | 0 | always | applies [resolver maps](schema/schema-language.md) |

All classes are in the namespace `Overblog\GraphQLBundle`.

Symfony calls listeners with a higher priority first. Listeners with the same priority run in registration order, which you should not rely on. Set a priority when the order matters:

- A `graphql.post_executor` listener with a priority above `0` sees the raw errors. Below `0` it runs after the error handler: exceptions are mapped, `UserErrors` are split and warnings are in `extensions.warnings`. Error messages are hidden later, when each error is formatted; to change that output, listen to `graphql.error_formatting`.
- A `graphql.executor.context` listener that reads `context['request']` needs a priority below `0`. In `graphql.pre_executor` the request is always there during an HTTP request.

## Examples

### Put the current user into the context

Resolvers and expressions can then read `context['userId']` instead of asking the security system again.

```php
namespace App\EventListener;

use Overblog\GraphQLBundle\Event\Events;
use Overblog\GraphQLBundle\Event\ExecutorContextEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

#[AsEventListener(event: Events::EXECUTOR_CONTEXT)]
final class AddUserToContext
{
    public function __construct(private TokenStorageInterface $tokenStorage)
    {
    }

    public function __invoke(ExecutorContextEvent $event): void
    {
        $user = $this->tokenStorage->getToken()?->getUser();

        $event->getExecutorContext()['userId'] = $user?->getUserIdentifier();
    }
}
```

### Add a request id to the response

This listener copies the `X-Request-Id` header into `extensions`, so clients can quote it in bug reports. It reads the request from the context.

```php
namespace App\EventListener;

use Overblog\GraphQLBundle\Event\Events;
use Overblog\GraphQLBundle\Event\ExecutorResultEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;

#[AsEventListener(event: Events::POST_EXECUTOR, priority: -10)]
final class AddRequestId
{
    public function __invoke(ExecutorResultEvent $event): void
    {
        $request = $event->getExecutorArguments()->getContextValue()['request'] ?? null;
        $requestId = $request instanceof Request ? $request->headers->get('X-Request-Id') : null;

        if (null !== $requestId) {
            $event->getResult()->extensions['requestId'] = $requestId;
        }
    }
}
```

```json
{
  "data": {
    "post": {
      "title": "Hello GraphQL"
    }
  },
  "extensions": {
    "requestId": "7f3c2a91"
  }
}
```

### Add an error code

With `App\Exception\PostNotFound` mapped under `errors_handler.exceptions.errors` (see [Errors](errors.md)), this listener adds a code to its errors:

```php
namespace App\EventListener;

use App\Exception\PostNotFound;
use Overblog\GraphQLBundle\Event\ErrorFormattingEvent;
use Overblog\GraphQLBundle\Event\Events;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener(event: Events::ERROR_FORMATTING)]
final class AddErrorCode
{
    public function __invoke(ErrorFormattingEvent $event): void
    {
        // The mapped UserError is the previous exception; PostNotFound is its previous.
        $exception = $event->getError()->getPrevious()?->getPrevious();

        if ($exception instanceof PostNotFound) {
            $event->getFormattedError()['extensions']['code'] = 'POST_NOT_FOUND';
        }
    }
}
```

### React to generated classes

`SchemaCompiledEvent` is dispatched under its class name, so here `#[AsEventListener]` needs no `event:`:

```php
namespace App\EventListener;

use Overblog\GraphQLBundle\Event\SchemaCompiledEvent;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final class LogSchemaCompiled
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    public function __invoke(SchemaCompiledEvent $event): void
    {
        $this->logger->info('GraphQL type classes were generated.');
    }
}
```

## Related

- [Errors](errors.md)
- [Debugging and profiler](operations/debugging-and-profiler.md)
- [Long-running workers](operations/long-running-workers.md)
