# Node and global IDs

Relay refetches any object through one root field, `node(id: ID!)`. For this to work, every refetchable type implements the `Node` interface and has an ID that is unique across all types. The bundle provides the three parts:

- the `relay-node` type for the `Node` interface,
- the `Relay::GlobalId` field builder for global IDs,
- the `Relay::Node` field builder for the `node` field, and `Relay::PluralIdentifyingRoot` for a field that fetches several objects at once.

In the blog, `Post`, `Author` and `Comment` implement `Node`.

## The `Node` interface

```yaml
# config/graphql/types/Node.types.yaml
Node:
    type: relay-node
    config:
        resolveType: "@=query('node_type', value)"
```

This generates:

```graphql
interface Node {
  id: ID!
}
```

`resolveType` is the only option the bundle reads. The `id` field and the description are fixed. In `resolveType`, `value` is the object the resolver returned. Return the name of its GraphQL type, or the type object.

## Global IDs

The `Relay::GlobalId` field builder generates an `id: ID!` field. Its value is the base64 encoding of `<TypeName>:<id>`. Post `1` gets the global ID `UG9zdDox`.

```yaml
# config/graphql/types/Post.types.yaml
Post:
    type: object
    config:
        interfaces: [Node]
        fields:
            id:
                builder: Relay::GlobalId
            title:
                type: String!
            # other fields left out
```

`Author` and `Comment` use the same `id` field.

| Option (`builderConfig`) | Default | Description |
|---|---|---|
| `typeName` | name of the type that holds the field | Type part of the global ID. |
| `idFetcher` | the parent's `id` | Expression that returns the ID part. `value` is the parent object, here the `Post`. |

Without `idFetcher`, the ID part is read like the default field resolver reads a field: the array key `id`, or a method such as `getId()`. If `idFetcher` returns a falsy value, the builder falls back to the same `id`.

```yaml
id:
    builder: Relay::GlobalId
    builderConfig:
        typeName: Post
        idFetcher: "@=value.getId()"
```

Global IDs are encoded, not encrypted. Clients can decode them.

## The `node` field

```yaml
# config/graphql/types/Query.types.yaml
Query:
    type: object
    config:
        fields:
            node:
                builder: Relay::Node
                builderConfig:
                    nodeInterfaceType: Node
                    idFetcher: "@=query('node_by_global_id', value)"
```

This generates `node(id: ID!): Node`. `nodeInterfaceType` is the type of the field, normally your `relay-node` interface. `idFetcher` is required; without it the build fails with `Node "idFetcher" config is invalid.`. In `idFetcher`, `value` is the global ID string from the `id` argument. `args`, `context` and `info` are available too.

The resolver decodes the ID, loads the object, and tells the interface which type it is:

```php
namespace App\GraphQL\Resolver;

use App\Entity\Author;
use App\Entity\Comment;
use App\Entity\Post;
use App\Repository\AuthorRepository;
use App\Repository\CommentRepository;
use App\Repository\PostRepository;
use Overblog\GraphQLBundle\Definition\Resolver\AliasedInterface;
use Overblog\GraphQLBundle\Definition\Resolver\QueryInterface;
use Overblog\GraphQLBundle\Relay\Node\GlobalId;

final class NodeResolver implements QueryInterface, AliasedInterface
{
    public function __construct(
        private PostRepository $posts,
        private AuthorRepository $authors,
        private CommentRepository $comments,
    ) {
    }

    public function fetch(string $globalId): ?object
    {
        ['type' => $type, 'id' => $id] = GlobalId::fromGlobalId($globalId);

        if (null === $id) {
            return null;
        }

        return match ($type) {
            'Post' => $this->posts->find($id),
            'Author' => $this->authors->find($id),
            'Comment' => $this->comments->find($id),
            default => null,
        };
    }

    public function resolveType(object $node): ?string
    {
        return match (true) {
            $node instanceof Post => 'Post',
            $node instanceof Author => 'Author',
            $node instanceof Comment => 'Comment',
            default => null,
        };
    }

    public static function getAliases(): array
    {
        return ['fetch' => 'node_by_global_id', 'resolveType' => 'node_type'];
    }
}
```

```graphql
{
  node(id: "UG9zdDox") {
    id
    ... on Post { title }
  }
}
```

```json
{
  "data": {
    "node": {"id": "UG9zdDox", "title": "Hello GraphQL"}
  }
}
```

If `idFetcher` returns `null`, `node` is `null`.

> [!NOTE]
> GraphQL only knows the types it can reach from a root type. A type that is reachable only through the `Node` interface must be listed under `schema.types`. See [Schema configuration](../schema/configuration.md). In the blog, `Post`, `Author` and `Comment` are reachable through `Query.post` and the fields of `Post`.

## Fetch several objects at once

`Relay::PluralIdentifyingRoot` generates a field that takes a list of identifiers and returns one result per identifier. A `nodes` field reuses the fetcher of `node`:

```yaml
# config/graphql/types/Query.types.yaml (under fields)
nodes:
    description: Fetches objects given their IDs
    builder: Relay::PluralIdentifyingRoot
    builderConfig:
        argName: ids
        inputType: ID
        outputType: Node
        resolveSingleInput: "@=query('node_by_global_id', value)"
```

This generates `nodes(ids: [ID!]!): [Node]`.

| Option (`builderConfig`) | Description |
|---|---|
| `argName` | Name of the list argument. |
| `inputType` | Type of one list element. The argument type is `[<inputType>!]!`. |
| `outputType` | Type of one result. The field type is `[<outputType>]`. |
| `resolveSingleInput` | Expression called once per element. `value` is the element. `args`, `context` and `info` are available too. |

All four options are required. Put `description` on the field, next to `builder`. The builder ignores a `description` inside `builderConfig`.

The results are collected by identifier, so a list with the same identifier twice returns that object once.

## Global IDs in expressions and PHP

| Helper | Returns |
|---|---|
| `globalId(id, typeName = null)` (expression) | The global ID. Without `typeName`, the type that holds the field is used. |
| `fromGlobalId(globalId)` (expression) | An array with the keys `type` and `id`. |
| `GlobalId::toGlobalId($type, $id)` (PHP) | The global ID, for example `UG9zdDox` for `('Post', 1)`. |
| `GlobalId::fromGlobalId($globalId)` (PHP) | `['type' => 'Post', 'id' => '1']`. The `id` is a string. |

`GlobalId` is `Overblog\GraphQLBundle\Relay\Node\GlobalId`. For a string that is not valid base64, `fromGlobalId()` returns `null` for both parts. An empty part is also `null`.

The `globalId()` function is an alternative to the `Relay::GlobalId` builder:

```yaml
# config/graphql/types/Comment.types.yaml
Comment:
    type: object
    config:
        interfaces: [Node]
        fields:
            id:
                type: ID!
                resolve: "@=globalId(value.getId())"
```

The [expression language page](../resolvers/expression-language.md) lists all functions.

## What `value` holds

| Option | `value` |
|---|---|
| `resolveType` of `relay-node` | the object returned for the field, for example a `Post` |
| `idFetcher` of `Relay::GlobalId` | the parent object, for example the `Post` whose `id` is resolved |
| `idFetcher` of `Relay::Node` | the global ID string from the `id` argument |
| `resolveSingleInput` of `Relay::PluralIdentifyingRoot` | one element of the list argument |

For connections and mutations, see [Connections](connections.md) and [Mutations](mutations.md).
