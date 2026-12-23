# Pagination

Return a long list in pages with a Relay connection, a stable order and a count that matches the page.

## Problem

A client wants the published posts, 20 at a time, and the total number of matching posts. The filter and the sort order must be the same for every page and for the count, or posts are skipped, repeated or counted twice.

## Pattern

Expose a connection and treat its cursors as opaque. In the resolver, give `Paginator` a fetcher `fn (int $offset, ?int $limit)` that loads one slice from your storage. The `Paginator` turns `first`, `after`, `last` and `before` into an offset and a limit, asks for a little more than the page to compute `hasNextPage`, and trims the slice.

- Sort by a unique key, or add one as a tie-breaker, for example `ORDER BY published_at DESC, id DESC`.
- Use the same filter in the fetcher and in the count.
- `Paginator::auto()` sets `totalCount`; `forward()` and `backward()` do not.

## Example

### YAML

```yaml
# config/graphql/types/PostConnection.types.yaml
PostConnection:
    type: relay-connection
    config:
        nodeType: Post
        connectionFields:
            totalCount:
                type: Int!

# config/graphql/types/Query.types.yaml
Query:
    type: object
    config:
        fields:
            posts:
                type: PostConnection
                argsBuilder: Relay::ForwardConnection
                args:
                    status: PostStatus
                resolve: "@=query('post_list', args)"
```

The `relay-connection` type generates `PostConnection` and `PostEdge`. It does not add `totalCount`, so declare it in `connectionFields`. The default resolver reads it from the connection that `auto()` returns.

### Attributes

```php
namespace App\GraphQL\Relay;

use Overblog\GraphQLBundle\Annotation as GQL;
use Overblog\GraphQLBundle\Relay\Connection\Output\Connection;

#[GQL\Relay\Connection(node: 'Post')]
final class PostConnection extends Connection
{
}
```

This generates a different shape: the edge type is named `PostConnectionEdge`, `pageInfo` is nullable, and `totalCount: Int` is added for you. Pick one form per connection. The resolver below works with both.

### Resolver

This version of `PostResolver::latest()` from [Connections](../relay/connections.md) adds a page size limit and the `status` filter:

```php
namespace App\GraphQL\Resolver;

use App\Repository\PostRepository;
use Overblog\GraphQLBundle\Definition\ArgumentInterface;
use Overblog\GraphQLBundle\Definition\Resolver\AliasedInterface;
use Overblog\GraphQLBundle\Definition\Resolver\QueryInterface;
use Overblog\GraphQLBundle\Error\UserError;
use Overblog\GraphQLBundle\Relay\Connection\ConnectionInterface;
use Overblog\GraphQLBundle\Relay\Connection\Paginator;

final class PostResolver implements QueryInterface, AliasedInterface
{
    public function __construct(private PostRepository $posts)
    {
    }

    // findById() and byAuthor() as in Connections

    public function latest(ArgumentInterface $args): ConnectionInterface
    {
        $first = $args['first'] ?? 20;
        if ($first < 0 || $first > 50) {
            throw new UserError('"first" must be between 0 and 50.');
        }
        $args['first'] = $first;
        $status = $args['status'];

        $paginator = new Paginator(
            // WHERE status = :status ORDER BY published_at DESC, id DESC
            fn (int $offset, ?int $limit): array => $this->posts->findByStatus($status, $offset, $limit),
        );

        return $paginator->auto($args, fn (): int => $this->posts->countByStatus($status));
    }

    public static function getAliases(): array
    {
        return [
            'findById' => 'post_by_id',
            'latest' => 'post_list',
            'byAuthor' => 'posts_by_author',
        ];
    }
}
```

## Pitfalls

- Rows with equal sort values have no fixed order, so they can move between pages. Add a unique column, such as `id`, as the last sort key.
- The cursors are offsets: `base64("arrayconnection:<offset>")`. A post inserted or deleted before the cursor shifts the next page, so rows are skipped or repeated. If you need keyset cursors, build `Connection`, `Edge` and `PageInfo` objects yourself; the `Paginator` and `ConnectionBuilder` always encode offsets.
- A cursor does not record the filter. A cursor taken with `status: DRAFT` points into a different list when sent with `status: PUBLISHED`. A cursor that does not decode to an offset is ignored, and the client silently gets the first page; a cursor that is not valid base64 ends in an internal error. Keep the filter arguments identical while paging.
- Without `first`, the fetcher receives `$limit = null` and loads every row. A negative `first` reaches the fetcher before the bundle rejects it with an internal error. Check `first` yourself, as above.
- `auto()` runs the count on every request, even when the client does not select `totalCount`. If the count is expensive, pass `info` to the resolver and call `forward()`, then set the total only when `$info->getFieldSelection()` contains `totalCount`.
- The `Paginator` stores the total in an `int` property. A count that returns a numeric string, as some database drivers do, throws a `TypeError`. Cast it to `int`.

## Related

- [Connections](../relay/connections.md)
- [Relay](../relay/index.md)
- [Nested resolvers](nested-resolvers.md)
- [Access patterns](access-patterns.md)
