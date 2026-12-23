# Long-running workers

Runtimes such as FrankenPHP in worker mode, RoadRunner or Swoole keep one kernel in memory and serve many requests with it. Between two requests Symfony resets every service tagged `kernel.reset`. This page explains what the bundle keeps and what it builds again.

## What the bundle keeps between requests

| Kept for the whole process | Built again after a reset |
|---|---|
| The generated classes and their class map autoloader | Schemas marked `resettable: true`, and their types |
| Schemas without `resettable` (the default), and their types | The data of the profiler collector |
| Query depth, query complexity and introspection rules | |

Building a schema and its types costs time. By default a schema is not resettable: the first request builds it, and every later request in the same worker reuses it.

## Resettable schemas

Mark a schema as resettable when its shape depends on the current request. The typical case is a `public` expression that hides fields for some users: visibility is computed when a type is built, so a kept type would show the first user's view to everyone.

```yaml
# config/packages/graphql.yaml
overblog_graphql:
    definitions:
        schema:
            default:
                query: Query
                mutation: Mutation
                resettable: true
```

After a reset, the next request builds a resettable schema and all its types again. Other schemas stay as they are. See [Access control](../security/access-control.md) for `public`.

## Your own state

The bundle only resets its own services. Anything your resolvers cache per request must be reset too, for example a DataLoader buffer or an in-memory cache of the current user's posts. Implement `Symfony\Contracts\Service\ResetInterface`; with autoconfiguration Symfony tags the service with `kernel.reset` for you.

```php
namespace App\GraphQL\Loader;

use Symfony\Contracts\Service\ResetInterface;

final class AuthorLoader implements ResetInterface
{
    private array $pending = [];
    private array $authors = [];

    // load() collects IDs in $pending and fills $authors

    public function reset(): void
    {
        $this->pending = [];
        $this->authors = [];
    }
}
```

See [Async resolvers and DataLoader](../resolvers/async-and-dataloader.md) for the loader pattern.

## Process-wide settings

`security.query_max_depth`, `security.query_max_complexity` and `security.enable_introspection` are stored in graphql-php's global validation rules. They apply to every schema in the process and do not change between requests. See [Query limits](../security/query-limits.md).

## Related

- [Schema configuration](../schema/configuration.md)
- [Compilation and cache](compilation-and-cache.md)
