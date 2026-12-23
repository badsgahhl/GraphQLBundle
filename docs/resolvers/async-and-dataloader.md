# Async resolvers and DataLoader

A resolver can return a promise instead of a value. The executor then resolves other fields first and comes back to the promise later. This lets you collect the IDs of many fields and load them with one database query, which solves the N+1 problem.

## Promise adapters

The promise adapter decides which promises the executor accepts and how it waits for them:

| Adapter | Service id | Resolvers return |
|---|---|---|
| `GraphQL\Executor\Promise\Adapter\SyncPromiseAdapter` (default) | `GraphQL\Executor\Promise\Adapter\SyncPromiseAdapter` | `GraphQL\Deferred` |
| `Overblog\GraphQLBundle\Executor\Promise\Adapter\ReactPromiseAdapter` | `overblog_graphql.react.promise_adapter` | `React\Promise\PromiseInterface` |

Choose the adapter with `services.promise_adapter`:

```yaml
# config/packages/graphql.yaml
overblog_graphql:
    services:
        promise_adapter: overblog_graphql.react.promise_adapter
```

A custom adapter must implement `GraphQL\Executor\Promise\PromiseAdapter` and also have a `wait()` method, for example by implementing `Overblog\GraphQLBundle\Executor\Promise\PromiseAdapterInterface`. Without `wait()`, every request fails with a `RuntimeException`.

The configured adapter is also available for autowiring as `GraphQL\Executor\Promise\PromiseAdapter`. Its `create()` and `createFulfilled()` methods build promises that work with either adapter.

## Deferred values with the default adapter

With the default adapter, return a `GraphQL\Deferred`. Its callback runs later, after the executor has collected the other fields of the same level:

```php
use GraphQL\Deferred;

return new Deferred(fn () => $this->posts->find($id));
```

Other promise types do not work with the default adapter. A `React\Promise\PromiseInterface` is treated as an ordinary value. In the same way, the React adapter does not wait for a `Deferred`.

## The N+1 problem

This query lists ten posts with their authors:

```graphql
{
  posts(first: 10) {
    edges {
      node {
        title
        author {
          name
        }
      }
    }
  }
}
```

If `Post.author` loads its author with one database query, the request runs one query for the posts and ten more for the authors. With 100 posts it runs 101 queries.

## A small DataLoader

A loader collects the author IDs that the `author` fields ask for, and loads them all at once. It needs only `GraphQL\Deferred`:

```php
namespace App\GraphQL\Loader;

use App\Entity\Author;
use App\Repository\AuthorRepository;
use GraphQL\Deferred;
use Symfony\Contracts\Service\ResetInterface;

final class AuthorLoader implements ResetInterface
{
    /** @var array<string, true> */
    private array $pending = [];

    /** @var array<string, Author> */
    private array $authors = [];

    public function __construct(private AuthorRepository $repository)
    {
    }

    public function load(string $id): Deferred
    {
        if (!isset($this->authors[$id])) {
            $this->pending[$id] = true;
        }

        return new Deferred(function () use ($id): ?Author {
            if ([] !== $this->pending) {
                $ids = array_map('strval', array_keys($this->pending));
                $this->pending = [];

                foreach ($this->repository->findByIds($ids) as $author) {
                    $this->authors[(string) $author->getId()] = $author;
                }
            }

            return $this->authors[$id] ?? null;
        });
    }

    public function reset(): void
    {
        $this->pending = [];
        $this->authors = [];
    }
}
```

`AuthorRepository::findByIds()` loads all given authors with one query, and `Post::getAuthorId()` returns the ID without loading the author. Return the loader's promise from a resolver method, here added to `PostResolver`:

```php
namespace App\GraphQL\Resolver;

use App\Entity\Post;
use App\GraphQL\Loader\AuthorLoader;
use App\Repository\PostRepository;
use GraphQL\Deferred;
use Overblog\GraphQLBundle\Definition\Resolver\AliasedInterface;
use Overblog\GraphQLBundle\Definition\Resolver\QueryInterface;

final class PostResolver implements QueryInterface, AliasedInterface
{
    public function __construct(
        private PostRepository $posts,
        private AuthorLoader $authors,
    ) {
    }

    public function findById(string $id): ?Post
    {
        return $this->posts->find($id);
    }

    public function author(Post $post): Deferred
    {
        return $this->authors->load((string) $post->getAuthorId());
    }

    public static function getAliases(): array
    {
        return [
            'findById' => 'post_by_id',
            'author' => 'post_author',
        ];
    }
}
```

```yaml
# config/graphql/types/Post.types.yaml
Post:
    type: object
    config:
        fields:
            author:
                type: Author!
                resolve: "@=query('post_author', value)"
```

For the query above, each of the ten `author` fields adds its ID to the loader and returns a `Deferred`. When the executor runs the first `Deferred`, the loader fetches all ten authors with one query. The other nine find their author in memory. The request now runs two queries.

A loader batches within one operation. In a [batch request](batching.md), each operation runs on its own, so loads are not combined across operations.

## Reset loaders in long-running workers

The loader above keeps the loaded authors in memory. Under PHP-FPM that memory ends with the request. In a worker that serves many requests, the authors of one request would leak into the next. `AuthorLoader` implements `ResetInterface`; with autoconfiguration Symfony resets it between requests. See [Long-running workers](../operations/long-running-workers.md).

## The ReactPHP adapter

The `ReactPromiseAdapter` accepts promises of the [`react/promise`](https://github.com/reactphp/promise) package. Install it first; versions below 2.8 conflict with the bundle. Then select the adapter as shown in [Promise adapters](#promise-adapters) and return React promises:

```php
use React\Promise\Promise;

return new Promise(function (callable $resolve) use ($id): void {
    $resolve($this->posts->find($id));
});
```

> [!WARNING]
> `ReactPromiseAdapter::wait()` does not run a ReactPHP event loop. It checks the promise in a loop, pausing with `usleep(5)`, until the promise settles. A promise that only settles when an event loop runs, for example from an async HTTP client, never settles, and the request never returns. Settle all React promises before execution ends.

## overblog/dataloader-bundle

For a complete DataLoader implementation, see the separate [overblog/dataloader-bundle](https://github.com/overblog/dataloader-bundle) project. It is not a dependency of this bundle; check its documentation for setup and supported versions.

## Related

- [Resolvers](index.md)
- [Batching](batching.md)
- [Long-running workers](../operations/long-running-workers.md)
- [Configuration reference](../reference/configuration.md)
