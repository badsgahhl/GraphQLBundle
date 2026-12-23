# GraphQL schema language

You can write types in the GraphQL schema language (SDL) instead of YAML. SDL has no place for resolvers, so you add them in PHP with a resolver map.

## Mapping

```yaml
# config/packages/graphql.yaml
overblog_graphql:
    definitions:
        schema:
            query: Query
            mutation: Mutation
        mappings:
            types:
                - type: graphql
                  dir: '%kernel.project_dir%/config/graphql/types'
```

With the default suffix `.types`, the bundle reads files named `*.types.graphql` or `*.types.graphqls`. Set `suffix: ~` to read every `.graphql` and `.graphqls` file in the directory. The root types come from the `schema` configuration; see [Schema configuration](configuration.md).

## Define types

```graphql
# config/graphql/types/Blog.types.graphql
"""An object with a global ID."""
interface Node {
  id: ID!
}

"""Publication state of a post."""
enum PostStatus {
  DRAFT
  PUBLISHED
}

"""A blog post."""
type Post implements Node {
  id: ID!
  title: String!
  body: String
  status: PostStatus!
  author: Author!
  tags: [Tag!]!
}

type Author implements Node {
  id: ID!
  name: String!
}

type Tag {
  name: String!
}

input CreatePostInput {
  title: String!
  body: String
  tags: [String!] = []
}

type Query {
  post(id: ID!): Post
}

type Mutation {
  createPost(input: CreatePostInput!): Post!
}
```

| Definition | Becomes |
| --- | --- |
| `type` | [object type](types/object.md), with fields, arguments and `implements` |
| `interface` | [interface type](types/interface.md), also with `implements` |
| `union` | [union type](types/union.md) |
| `enum` | [enum type](types/enum.md); each value is its own name |
| `input` | [input object type](types/input-object.md) |
| `scalar` | [custom scalar](types/scalars.md) without callbacks |

Other definitions fail with `... definition is not supported right now.`: `schema { ... }`, `extend type ...`, `directive @...` and operations. For example, a `schema` block fails with `Schema definition is not supported right now.`

### Descriptions, defaults and deprecation

- Only string descriptions count: `"..."` or `"""..."""` before the definition. `#` comments are ignored.
- `= value` after an argument or an input field sets its `defaultValue`.
- `@deprecated` or `@deprecated(reason: "...")` works on fields, enum values and input fields. Without a reason, the reason is `No longer supported`.
- Other directives are ignored.

> [!WARNING]
> Do not put `@deprecated` on arguments. The bundle turns it into a `deprecationReason` key that the argument configuration does not accept, so loading the types fails with an "Unrecognized option" error.

SDL cannot express `access`, `public`, `complexity`, `validation` or `inherits`. Define types that need them in YAML or with attributes; they can reference SDL types by name.

## Resolver maps

A resolver map assigns resolvers to the types of one schema. Extend `Overblog\GraphQLBundle\Resolver\ResolverMap` and return a map of type name to field name to resolver from `map()`:

```php
namespace App\GraphQL\Resolver;

use App\Entity\Author;
use App\Entity\PostStatus;
use App\GraphQL\Mutation\PostMutation;
use App\Repository\PostRepository;
use Overblog\GraphQLBundle\Definition\ArgumentInterface;
use Overblog\GraphQLBundle\Resolver\ResolverMap;

final class BlogResolverMap extends ResolverMap
{
    public function __construct(
        private PostRepository $posts,
        private PostMutation $postMutation,
    ) {
    }

    protected function map(): array
    {
        return [
            'Query' => [
                'post' => fn ($value, ArgumentInterface $args) => $this->posts->find($args['id']),
            ],
            'Mutation' => [
                'createPost' => fn ($value, ArgumentInterface $args) => $this->postMutation->createPost($args['input']),
            ],
            'Node' => [
                self::RESOLVE_TYPE => fn (object $value): string => $value instanceof Author ? 'Author' : 'Post',
            ],
            'PostStatus' => [
                'DRAFT' => PostStatus::DRAFT,
                'PUBLISHED' => PostStatus::PUBLISHED,
            ],
        ];
    }
}
```

- A field resolver is any PHP callable. It receives `$value`, `$args` (an `ArgumentInterface`), `$context` (an `ArrayObject`) and `$info` (a `ResolveInfo`).
- Fields without an entry, here `Post.title` or `Author.name`, use the default field resolver. See [Resolvers](../resolvers/index.md).
- For an enum, the map gives the PHP value of each name. Here arguments of type `PostStatus` arrive as `App\Entity\PostStatus` cases, and `Post::getStatus()` can return a case.
- `map()` can also return an object that implements both `ArrayAccess` and `Traversable`.

### Register the map

Resolver maps are not autoconfigured. Tag the service with `overblog_graphql.resolver_map`:

```yaml
# config/services.yaml
services:
    App\GraphQL\Resolver\BlogResolverMap:
        tags:
            - { name: overblog_graphql.resolver_map, schema: default }
```

| Attribute | Description |
| --- | --- |
| `schema` | Required. The name of the schema the map applies to. A schema configured without a name is called `default`. |
| `priority` | Optional, default `0`. With several maps for one schema, the one with the highest priority is asked first; the first map that has an entry wins. Equal priorities keep the order in which the services are registered. |

### Special keys

Besides field names, a type entry accepts these keys. They are constants of `Overblog\GraphQLBundle\Resolver\ResolverMapInterface`.

| Constant | Value | Type kinds | Replaces |
| --- | --- | --- | --- |
| `RESOLVE_TYPE` | `'%%resolveType'` | interface, union | `resolveType` |
| `RESOLVE_FIELD` | `'%%resolveField'` | object | `resolveField` |
| `IS_TYPEOF` | `'%%isTypeOf'` | object | `isTypeOf` |
| `SCALAR_TYPE` | `'%%scalarType'` | custom scalar | `scalarType` |
| `SERIALIZE` | `'%%serialize'` | custom scalar | `serialize` |
| `PARSE_VALUE` | `'%%parseValue'` | custom scalar | `parseValue` |
| `PARSE_LITERAL` | `'%%parseLiteral'` | custom scalar | `parseLiteral` |

`RESOLVE_TYPE` receives `$value`, `$context` and `$info` and returns a type name or a type object. For a scalar, give either `SCALAR_TYPE` (a `ScalarType` instance or a callable that returns one) or the three callbacks:

```php
// in map(), for `scalar DateTime`
'DateTime' => [
    self::SERIALIZE => [DateTimeScalar::class, 'serialize'],
    self::PARSE_VALUE => [DateTimeScalar::class, 'parseValue'],
    self::PARSE_LITERAL => [DateTimeScalar::class, 'parseLiteral'],
],
```

`DateTimeScalar` is the class from [Scalars](types/scalars.md).

### Errors

These errors occur at runtime, when the affected type or its fields are first used, not when the container is built.

| Cause | Message |
| --- | --- |
| A field that the type does not have | `"Post".{"summary"} defined in resolverMap, but not in schema.` |
| An interface or union entry other than `RESOLVE_TYPE` | `"Node".{"id"} defined in resolverMap, but only "Overblog\GraphQLBundle\Resolver\ResolverMapInterface::RESOLVE_TYPE" is allowed.` |
| A scalar entry other than the four scalar keys | `"DateTime".{"format"} defined in resolverMap, but only "Overblog\GraphQLBundle\Resolver\ResolverMapInterface::{SCALAR_TYPE, SERIALIZE, PARSE_VALUE, PARSE_LITERAL}" is allowed.` |
| An enum value that the enum does not have | `"PostStatus".{"ARCHIVED"} defined in resolverMap, was defined in resolvers, but enum is not in schema.` |
| An entry for an input object | `"CreatePostInput".{"title"} defined in resolverMap, but type is not managed by TypeDecorator.` |
| `map()` returns neither an array nor an `ArrayAccess` and `Traversable` object | `RuntimeException`: `...::map() should return an array or an instance of \ArrayAccess and \Traversable ...` |

A tag without `schema`, or with a schema that does not exist, fails when the container is built.

You can also implement `ResolverMapInterface` directly. Its `resolve($typeName, $fieldName)` must throw `Overblog\GraphQLBundle\Resolver\UnresolvableException` for an entry that `isResolvable()` reports as missing; `covered($typeName)` lists the entries of a type.

### Resolver maps and YAML types

A resolver map applies to every type of its schema, whichever format defines it. An entry for a YAML or attribute type replaces the `resolve`, `resolveField`, `isTypeOf`, `resolveType` or scalar callbacks of that type.

> [!WARNING]
> The bundle wraps a field resolver with its `access` check before the resolver map runs. A resolver map entry replaces the wrapped resolver, so `access` and `fieldsDefaultAccess` no longer apply to that field. Check access inside the resolver for such fields, or do not combine the two.
