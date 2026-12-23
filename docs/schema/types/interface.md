# Interface types

An interface declares fields that several object types share. A field typed with an interface can return any object type that implements it. Clients select type-specific fields with fragments such as `... on Post { title }`.

## Define an interface

```yaml
# config/graphql/types/Node.types.yaml
Node:
    type: interface
    config:
        description: An object with a global ID.
        resolveType: "@=query('node_type', value)"
        fields:
            id: ID!
```

Each implementing type lists the interface under `interfaces` and declares its fields again:

```yaml
# config/graphql/types/Post.types.yaml
Post:
    type: object
    config:
        interfaces: [Node]
        fields:
            id: ID!
            title: String!

Author:
    type: object
    config:
        interfaces: [Node]
        fields:
            id: ID!
            name: String!
```

To avoid repeating the fields, let the types inherit them. See [Inheritance](../inheritance.md).

The same types in [GraphQL schema language](../schema-language.md):

```graphql
"""An object with a global ID."""
interface Node {
  id: ID!
}

type Post implements Node {
  id: ID!
  title: String!
}

type Author implements Node {
  id: ID!
  name: String!
}
```

| Key | Description |
| --- | --- |
| `fields` | Required. Same options as [object type fields](object.md). |
| `resolveType` | Returns the object type of a value. See below. |
| `interfaces` | Interfaces this interface implements. |
| `description` | Text shown in introspection. |

## `resolveType`

When a field returns an interface, graphql-php calls `resolveType` to learn the object type of each value. Write it as an expression; the variables are `value`, `context` and `info`. Return the type name or the type object.

```php
namespace App\GraphQL\Resolver;

use App\Entity\Author;
use App\Entity\Comment;
use App\Entity\Post;
use Overblog\GraphQLBundle\Definition\Resolver\AliasedInterface;
use Overblog\GraphQLBundle\Definition\Resolver\QueryInterface;

final class NodeResolver implements QueryInterface, AliasedInterface
{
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
        return ['resolveType' => 'node_type'];
    }
}
```

[Relay nodes](../../relay/node.md) extends this class with the fetcher of the `node` field. To return the type object, use the `typeResolver` variable: `"@=typeResolver.resolve(query('node_type', value))"`.

## `isTypeOf` instead of `resolveType`

`resolveType` is optional. Without it, graphql-php calls `isTypeOf` on each type that implements the interface and takes the first one that returns `true`. Define [`isTypeOf`](object.md) on every implementing type:

```yaml
Post:
    type: object
    config:
        interfaces: [Node]
        isTypeOf: '@=isTypeOf("App\\Entity\\Post")'
        fields:
            id: ID!
            title: String!
```

This checks the types one after the other. graphql-php reports the fallback once per process with a PHP warning (`E_USER_WARNING`) about a full schema scan. Prefer `resolveType`.

## Interfaces that implement interfaces

An interface can implement other interfaces with `interfaces`. Each object type must then list the whole chain:

```yaml
Content:
    type: interface
    config:
        interfaces: [Node]
        resolveType: "@=query('node_type', value)"
        fields:
            id: ID!
            body: String

Comment:
    type: object
    config:
        interfaces: [Node, Content]
        fields:
            id: ID!
            body: String!
```

If `Comment` listed only `Content`, schema validation fails with `Type Comment must implement Node because it is implemented by Content.`

## Types that no field references

graphql-php collects the types of a schema by walking from the root types through fields, arguments, interfaces and union members. An object type that no field returns, and that only implements an interface, is not part of this collection. For such a type:

- introspection and `graphql:dump-schema` do not list it, and it is missing from the interface's `possibleTypes`;
- the `isTypeOf` fallback cannot find it, so the field fails:

  ```text
  Abstract type Node must resolve to an Object type at runtime for field ... received "null". Either the Node type should provide a "resolveType" function or each possible type should provide an "isTypeOf" function.
  ```

With `resolveType`, the bundle loads the returned type by name, so execution works. Introspection is still incomplete. List such types under `types` in the schema configuration:

```yaml
# config/packages/graphql.yaml
overblog_graphql:
    definitions:
        schema:
            query: Query
            mutation: Mutation
            types: [Post, Author, Comment]
```

See [Schema configuration](../configuration.md).

## Attributes

Put `#[GQL\TypeInterface]` on an abstract class or a PHP interface. Its `resolveType` parameter takes an expression; `@=` is optional.

```php
namespace App\Entity;

use Overblog\GraphQLBundle\Annotation as GQL;

#[GQL\TypeInterface(resolveType: "query('node_type', value)")]
#[GQL\Description('An object with a global ID.')]
abstract class Node
{
    #[GQL\Field(type: 'ID!')]
    protected string $id;
}
```

A `#[GQL\Type]` class that extends `Node` gets the `id` field from it. When its `interfaces` parameter is empty, the bundle also adds `Node` to the interfaces of the type.

Without `resolveType`, the bundle uses the service `overblog_graphql.interface_type_resolver`. Among the `#[GQL\Type]` classes that implement the interface, it picks the one the value is an instance of. A value that matches none of them fails with an `UnresolvableException`. See [Attributes](../attributes.md).
