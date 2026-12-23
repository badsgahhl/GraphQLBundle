# DataLoader and N+1 queries

Collect the keys of many sibling fields and load them with one query, using `GraphQL\Deferred` and a buffer.

## Problem

`Query.posts` returns 20 posts. When the client selects `comments` on each post, `Post.comments` resolves 20 times and runs 20 queries: one for the list, N for the comments. Loading all comments in the root resolver instead wastes work when the client does not select them.

## Pattern

With the default promise adapter, `SyncPromiseAdapter`, a resolver can return a `GraphQL\Deferred`. The executor first resolves every field it can, then runs the queued `Deferred` callbacks.

1. The field resolver adds its key to a buffer and returns a `Deferred`. It does not query anything.
2. The first callback that runs loads every buffered key with one query and stores the results by key.
3. Each callback returns the result for its own key.

Keep the buffer in a service. Symfony creates one instance per container, which is one request under PHP-FPM. A long-running worker keeps the instance for many requests, so implement `Symfony\Contracts\Service\ResetInterface`. With autoconfiguration, Symfony tags the service with `kernel.reset` and clears it between requests.

## Example

The field configuration is the one from [Nested resolvers](nested-resolvers.md): `resolve: "@=query('comments_by_post', value)"` in YAML, or the same expression in `#[GQL\Field(resolve: ...)]`. Only the service behind the alias changes. It replaces `CommentResolver`.

```php
namespace App\GraphQL\Resolver;

use App\Entity\Post;
use App\Repository\CommentRepository;
use GraphQL\Deferred;
use Overblog\GraphQLBundle\Definition\Resolver\AliasedInterface;
use Overblog\GraphQLBundle\Definition\Resolver\QueryInterface;
use Symfony\Contracts\Service\ResetInterface;

final class CommentLoader implements QueryInterface, AliasedInterface, ResetInterface
{
    private array $pending = []; // post ID => true, waiting for the next batch
    private array $loaded = [];  // post ID => list of comments

    public function __construct(private CommentRepository $comments)
    {
    }

    public function byPost(Post $post): Deferred
    {
        $postId = $post->getId();
        if (!isset($this->loaded[$postId])) {
            $this->pending[$postId] = true;
        }

        return new Deferred(function () use ($postId): array {
            $this->loadPending();

            return $this->loaded[$postId];
        });
    }

    public function reset(): void
    {
        $this->pending = [];
        $this->loaded = [];
    }

    public static function getAliases(): array
    {
        return ['byPost' => 'comments_by_post'];
    }

    private function loadPending(): void
    {
        if ([] === $this->pending) {
            return;
        }
        $postIds = array_keys($this->pending);
        $this->pending = [];

        foreach ($postIds as $postId) {
            $this->loaded[$postId] = [];
        }
        // one query: WHERE post_id IN (:postIds)
        foreach ($this->comments->findByPostIds($postIds) as $comment) {
            $this->loaded[$comment->getPost()->getId()][] = $comment;
        }
    }
}
```

The comments of all 20 posts now load with one query instead of 20.

## Pitfalls

- A resolver that queries right away, instead of returning the `Deferred`, runs one query per field again. Only buffer the key in the resolver; load in the callback.
- `GraphQL\Deferred` works with the default `SyncPromiseAdapter` only. With the React adapter (`overblog_graphql.react.promise_adapter`), a `Deferred` is not treated as a promise: the executor takes the `Deferred` object itself as the field value instead of the loaded data. Return React promises there.
- A batch query returns rows in any order and leaves out keys without rows. Store results by key and give every requested key a value: an empty list as above, or `null` for a single object on a nullable field.
- Without `reset()`, a worker keeps loaded data across requests. Later requests get stale data, memory grows, and results loaded for one user can reach another. Keep the buffer and the loaded results request-scoped.
- Each nesting level is batched separately. Comments of 20 posts load in one batch; the authors of those comments load in the next round. Give each relation its own loader.

## Related

- [Async resolvers and DataLoader](../resolvers/async-and-dataloader.md)
- [Long-running workers](../operations/long-running-workers.md)
- [Nested resolvers](nested-resolvers.md)
- [Pagination](pagination.md)
