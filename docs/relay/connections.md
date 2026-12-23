# Connections

A connection is a paginated list in the shape Relay expects. The client asks for a page with `first` and `after` (forward) or `last` and `before` (backward). The response holds a list of `edges`, each with a `node` and a `cursor`, and a `pageInfo` object.

This page builds the blog's two post lists:

```graphql
type Query {
  posts(after: String, first: Int = 20, status: PostStatus): PostConnection
}

type Author implements Node {
  posts(after: String, first: Int): PostConnection
}
```

## Define the connection type

```yaml
# config/graphql/types/PostConnection.types.yaml
PostConnection:
    type: relay-connection
    config:
        nodeType: Post
        connectionFields:
            totalCount:
                type: Int
```

The bundle expands this into two object types (descriptions left out):

```graphql
type PostConnection {
  totalCount: Int
  pageInfo: PageInfo!
  edges: [PostEdge]
}

type PostEdge {
  node: Post
  cursor: String!
}
```

`PageInfo` is a built-in type, see [Relay](index.md). Name the type `<Something>Connection`: the bundle strips `Connection` from the name and adds `Edge` to get the edge type name.

| Option | Description |
|---|---|
| `nodeType` | Type of the `node` field on the edge. |
| `resolveNode` | Resolver of `node`. `value` is the edge object. Without it, the default field resolver calls `getNode()` on the edge. |
| `resolveCursor` | Resolver of `cursor`. `value` is the edge object. Without it, `getCursor()` is called. |
| `edgeFields` | Extra fields of the edge type. They come before `node` and `cursor`. |
| `connectionFields` | Extra fields of the connection type. They come before `pageInfo` and `edges`. |
| `name` | GraphQL name, if it differs from the YAML key. Other types still refer to the type by its key. |

> [!NOTE]
> `type: relay-connection` adds no `totalCount` field. Declare it in `connectionFields` as above. Without a `resolve`, the default field resolver calls `getTotalCount()` on the connection, which `Paginator::auto()` fills in.

## Add the connection arguments

An args builder adds the pagination arguments to a field:

| `argsBuilder` | Adds |
|---|---|
| `Relay::Connection` | `after: String`, `first: Int`, `before: String`, `last: Int` |
| `Relay::ForwardConnection` | `after: String`, `first: Int` |
| `Relay::BackwardConnection` | `before: String`, `last: Int` |

```yaml
# config/graphql/types/Query.types.yaml
Query:
    type: object
    config:
        fields:
            posts:
                type: PostConnection
                argsBuilder: Relay::ForwardConnection
                args:
                    first:
                        type: Int
                        defaultValue: 20
                    status:
                        type: PostStatus
                resolve: "@=query('post_list', args)"
```

```yaml
# config/graphql/types/Author.types.yaml
Author:
    type: object
    config:
        interfaces: [Node]
        fields:
            # id and name left out
            posts:
                type: PostConnection
                argsBuilder: Relay::ForwardConnection
                resolve: "@=query('posts_by_author', value, args)"
```

Arguments under `args` are added after the builder's arguments and replace builder arguments with the same name. Here `first` gets a default value and `status` is added. `argsBuilder` also accepts the long form `{builder: Relay::ForwardConnection}`.

## Resolve with the Paginator

`Overblog\GraphQLBundle\Relay\Connection\Paginator` builds the connection from one slice of your data. You give it a fetcher: a callable that loads the slice from your storage.

```php
namespace App\GraphQL\Resolver;

use App\Repository\PostRepository;
use Overblog\GraphQLBundle\Definition\ArgumentInterface;
use Overblog\GraphQLBundle\Definition\Resolver\AliasedInterface;
use Overblog\GraphQLBundle\Definition\Resolver\QueryInterface;
use Overblog\GraphQLBundle\Relay\Connection\ConnectionInterface;
use Overblog\GraphQLBundle\Relay\Connection\Paginator;

final class PostResolver implements QueryInterface, AliasedInterface
{
    public function __construct(private PostRepository $posts)
    {
    }

    // findById(), see Resolvers; byAuthor(), see below

    public function latest(ArgumentInterface $args): ConnectionInterface
    {
        $paginator = new Paginator(
            fn (int $offset, ?int $limit): array => $this->posts->findLatest($limit ?? 20, $offset)
        );

        return $paginator->auto($args, fn (): int => $this->posts->count());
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

The example ignores `status`. Read it with `$args['status']` and pass it to your repository if you filter.

```graphql
{
  posts(first: 2) {
    totalCount
    edges {
      cursor
      node { title }
    }
    pageInfo { hasNextPage endCursor }
  }
}
```

```json
{
  "data": {
    "posts": {
      "totalCount": 3,
      "edges": [
        {"cursor": "YXJyYXljb25uZWN0aW9uOjA=", "node": {"title": "Hello GraphQL"}},
        {"cursor": "YXJyYXljb25uZWN0aW9uOjE=", "node": {"title": "Cursor pagination"}}
      ],
      "pageInfo": {"hasNextPage": true, "endCursor": "YXJyYXljb25uZWN0aW9uOjE="}
    }
  }
}
```

The next page is `posts(first: 2, after: "YXJyYXljb25uZWN0aW9uOjE=")`.

### The fetcher

The fetcher receives `int $offset` and `?int $limit` and returns a list of nodes starting at position `$offset`. The paginator asks for one or two extra rows to compute `hasNextPage`, and it cuts the page out of whatever the fetcher returns, so returning more rows is harmless.

| Call | `$offset` | `$limit` |
|---|---|---|
| `forward()`, no valid `after` | `0` | `first + 1` |
| `forward()` with `after` | position of the `after` item (the paginator drops that item) | `first + 2` |
| `backward()` | position of `before` (or the total without `before`) minus `last`, at least `0` | `last` |

Without `first`, `forward()` passes `$limit = null`; with `first: 0` it passes `0`. Positions start at `0`.

### `forward()`, `backward()` and `auto()`

| Method | Use |
|---|---|
| `__construct(callable $fetcher, bool $promise = Paginator::MODE_REGULAR, ?ConnectionBuilder $connectionBuilder = null)` | `MODE_REGULAR` (`false`) or `MODE_PROMISE` (`true`). The third argument sets a custom [connection builder](#use-the-connectionbuilder-directly). |
| `forward(ArgumentInterface $args)` | Reads `first` and `after`. Needs no total. |
| `backward(ArgumentInterface $args, int\|callable $total, array $callableArgs = [])` | Reads `last` and `before`. Needs the total to count from the end. |
| `auto(ArgumentInterface $args, int\|callable $total, array $callableArgs = [])` | Calls `backward()` when `last` is set, otherwise `forward()`. Then stores the total with `setTotalCount()`. |

`$total` is an `int` or a callable that returns one. The paginator calls the callable with `$callableArgs`; string keys become named arguments. It calls it once per `Paginator` instance and keeps the result, so create a new `Paginator` in each resolver call. `auto()` computes the total for forward pages too. Use `forward()` if you do not expose `totalCount`.

> [!WARNING]
> The total must be an `int`. A numeric string, as some database drivers return for `COUNT(*)`, throws a `TypeError`. Cast it with `(int)`.

### Promise mode

With `Paginator::MODE_PROMISE` the fetcher returns a promise of the list, for example from a DataLoader. `forward()`, `backward()` and `auto()` then return a promise of the connection, and `auto()` sets the total when the promise resolves.

```php
$paginator = new Paginator(
    // returns a promise that resolves to a list of posts
    fn (int $offset, ?int $limit) => $this->postLoader->loadLatest($limit ?? 20, $offset),
    Paginator::MODE_PROMISE,
);

return $paginator->forward($args);
```

The promise must fit the configured promise adapter. See [Async and DataLoader](../resolvers/async-and-dataloader.md).

## Use the ConnectionBuilder directly

`Overblog\GraphQLBundle\Relay\Connection\ConnectionBuilder` turns an array into a connection. The paginator uses it internally. Use it yourself when the full list is already in memory, as in the `byAuthor()` method of the `PostResolver` above (`Author` is `App\Entity\Author`):

```php
public function byAuthor(Author $author, ArgumentInterface $args): ConnectionInterface
{
    $posts = $author->getPosts(); // array of Post
    $connection = (new ConnectionBuilder())->connectionFromArray($posts, $args);
    $connection->setTotalCount(count($posts));

    return $connection;
}
```

For a slice of a larger list, tell the builder where the slice sits:

```php
// posts at positions 10 to 19
$connection = (new ConnectionBuilder())->connectionFromArraySlice(
    $this->posts->findLatest(10, 10),
    $args,
    ['sliceStart' => 10, 'arrayLength' => $this->posts->count()],
);
```

| Method | Description |
|---|---|
| `connectionFromArray(array $data, array\|ArgumentInterface $args = [])` | Paginates a complete list. |
| `connectionFromArraySlice(array $arraySlice, array\|ArgumentInterface $args, array $meta)` | Paginates a slice. `sliceStart` is the position of the slice's first item, `arrayLength` the length of the full list. |
| `connectionFromPromisedArray($dataPromise, array\|ArgumentInterface $args = [])` | Takes a promise of a list, returns a promise of the connection. |
| `connectionFromPromisedArraySlice($dataPromise, array\|ArgumentInterface $args, array $meta)` | The same for a slice. |
| `cursorForObjectInConnection(array $data, mixed $object): ?string` | Cursor of `$object` in `$data` (compared with `==`), or `null`. |
| `offsetToCursor()`, `cursorToOffset()`, `getOffsetWithDefault()` | Convert between positions and cursors. |

The promised variants throw `InvalidArgumentException` (`This is not a valid promise.`) if the value has no `then()` method.

## Cursors and cursor encoders

A cursor is the encoded string `arrayconnection:<position>`. The default encoder uses base64, so `YXJyYXljb25uZWN0aW9uOjA=` is position `0`. Cursors are positions, not IDs: if posts are added while a client pages, the positions shift.

Three encoders ship in `Overblog\GraphQLBundle\Relay\Connection\Cursor`:

| Encoder | Cursor for position `1` |
|---|---|
| `Base64CursorEncoder` (default) | `YXJyYXljb25uZWN0aW9uOjE=` |
| `Base64UrlSafeCursorEncoder` | `YXJyYXljb25uZWN0aW9uOjE` (`-` and `_` instead of `+` and `/`, no padding) |
| `PlainCursorEncoder` | `arrayconnection:1` |

There is no bundle option for the encoder. Pass it to the `ConnectionBuilder`, and pass the builder to the `Paginator`:

```php
use Overblog\GraphQLBundle\Relay\Connection\ConnectionBuilder;
use Overblog\GraphQLBundle\Relay\Connection\Cursor\Base64UrlSafeCursorEncoder;
use Overblog\GraphQLBundle\Relay\Connection\Paginator;

$builder = new ConnectionBuilder(new Base64UrlSafeCursorEncoder());
$paginator = new Paginator($fetcher, Paginator::MODE_REGULAR, $builder);
```

For your own format, implement `CursorEncoderInterface` with `encode($value): string` and `decode(string $cursor)`. `encode()` receives `arrayconnection:<position>`, and `decode()` must return that string again.

## Custom connection and edge classes

The `ConnectionBuilder` constructor takes two optional callables after the encoder: `?callable $connectionCallback` and `?callable $edgeCallback`.

- The connection callback receives `array $edges` and `PageInfoInterface $pageInfo` and must return a `ConnectionInterface`.
- The edge callback receives `string $cursor`, the item from your data and `int $index`, the item's position in the current page (starting at `0`). It must return an `EdgeInterface`.

A callback that returns another type throws `InvalidArgumentException`. Extend `Output\Connection` and `Output\Edge` (in `Overblog\GraphQLBundle\Relay\Connection`) to add data for extra fields:

```php
namespace App\GraphQL\Relay;

use Overblog\GraphQLBundle\Relay\Connection\Output\Edge;

final class PostEdge extends Edge
{
    public function __construct(?string $cursor, mixed $node, private int $pageIndex)
    {
        parent::__construct($cursor, $node);
    }

    public function getPageIndex(): int
    {
        return $this->pageIndex;
    }
}
```

```php
$builder = new ConnectionBuilder(
    null,
    null,
    fn (string $cursor, Post $post, int $index): PostEdge => new PostEdge($cursor, $post, $index),
);
```

Declare the field with `edgeFields: { pageIndex: { type: Int! } }`. The default field resolver calls `getPageIndex()`.

| Class | Methods |
|---|---|
| `Output\Connection` | `getEdges()`, `setEdges(iterable $edges)`, `getPageInfo()`, `setPageInfo(PageInfoInterface $pageInfo)`, `getTotalCount()`, `setTotalCount($totalCount)` |
| `Output\Edge` | `getNode()`, `setNode($node)`, `getCursor()`, `setCursor(string $cursor)` |
| `Output\PageInfo` (final) | `getStartCursor()`, `getEndCursor()`, `getHasPreviousPage()`, `getHasNextPage()`, and a setter for each |

Reading or writing the protected properties directly, such as `$connection->edges`, still works but triggers a deprecation notice. Use the methods.

## Build the types with fields builders

Instead of `type: relay-connection`, you can define both object types yourself and let fields builders add the Relay fields:

```yaml
# config/graphql/types/PostConnection.types.yaml
PostConnection:
    type: object
    config:
        builders:
            - builder: relay-connection
              builderConfig:
                  edgeType: PostEdge

PostEdge:
    type: object
    config:
        builders:
            - builder: relay-edge
              builderConfig:
                  nodeType: Post
```

```graphql
type PostConnection {
  edges: [PostEdge]
  pageInfo: PageInfo
  totalCount: Int
}

type PostEdge {
  node: Post
  cursor: String!
}
```

| Builder | Options |
|---|---|
| `relay-connection` | `edgeType` (required), `edgeDescription`, `pageInfoType` (default `PageInfo`), `pageInfoDescription`, `totalCountDescription` |
| `relay-edge` | `nodeType` (required), `nodeDescription` |

| | `type: relay-connection` | Fields builders |
|---|---|---|
| Types | one entry defines both types | you define both types |
| `pageInfo` | `PageInfo!` | `PageInfo` (nullable), type configurable |
| `totalCount` | only if you add it to `connectionFields` | always added |
| Extra fields | `edgeFields`, `connectionFields` | regular `fields` next to `builders` |

With attributes, `#[GQL\Relay\Connection(node: 'Post')]` on a class that implements `ConnectionInterface` (for example by extending `Output\Connection`) uses these builders. It also creates the edge type `<ClassName>Edge`, so a class `PostConnection` gets `PostConnectionEdge`. Use `edge: 'PostEdge'` instead of `node` to point to an edge class marked `#[GQL\Relay\Edge(node: 'Post')]`. Set exactly one of `node` and `edge`. See the [attributes reference](../schema/attributes-reference.md).

## Errors

| Situation | Result |
|---|---|
| `first` or `last` is negative | `InvalidArgumentException`: `Argument "first" must be a non-negative integer` (or `"last"`) |
| The position of `after` is greater than the position of `before`, or than the list length when there is no `before` | `InvalidArgumentException`: `Arguments "before" and "after" cannot be intersected` |
| A cursor that does not decode to a position, a `before` past the end, or an `after` before the start | Ignored |
| A cursor with characters outside the base64 alphabet (default encoder) | `InvalidArgumentException` from the encoder |

These exceptions are not user errors, so the client gets the generic internal error message. To return a readable message, check the arguments in your resolver and throw a `UserError`, or configure exception mapping. See [Errors](../errors.md).
