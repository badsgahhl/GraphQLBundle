# Union types

A union is a choice between object types that share no fields. A field typed with a union returns one of its member types. Clients select fields with fragments such as `... on Post { title }`.

## Define a union

```yaml
# config/graphql/types/SearchResult.types.yaml
SearchResult:
    type: union
    config:
        description: A result of the full-text search.
        types: [Post, Author, Tag]
        resolveType: "@=query('search_result_type', value)"
```

| Key | Description |
| --- | --- |
| `types` | Required, at least one. The member object types. |
| `resolveType` | Returns the object type of a value. Variables: `value`, `context`, `info`. |
| `description` | Text shown in introspection. |

`resolveType` returns the type name or the type object. Here it calls a query service:

```php
namespace App\GraphQL\Resolver;

use App\Entity\Author;
use App\Entity\Post;
use App\Entity\Tag;
use Overblog\GraphQLBundle\Definition\Resolver\AliasedInterface;
use Overblog\GraphQLBundle\Definition\Resolver\QueryInterface;

final class SearchResolver implements QueryInterface, AliasedInterface
{
    public function resolveType(object $value): string
    {
        return match (true) {
            $value instanceof Post => 'Post',
            $value instanceof Author => 'Author',
            $value instanceof Tag => 'Tag',
        };
    }

    public static function getAliases(): array
    {
        return ['resolveType' => 'search_result_type'];
    }
}
```

A field uses the union like any other type:

```yaml
# config/graphql/types/Query.types.yaml
Query:
    type: object
    config:
        fields:
            search:
                type: '[SearchResult!]!'
                args:
                    term: String!
                resolve: "@=query('search', args['term'])"
```

`search` stands for a query alias that returns a mixed list of `Post`, `Author` and `Tag` entities.

Without `resolveType`, graphql-php calls [`isTypeOf`](object.md) on each member type and takes the first one that returns `true`. Member types are always part of the schema, so they need no entry under `schema.types`.

## Schema language

```graphql
"""A result of the full-text search."""
union SearchResult = Post | Author | Tag
```

The schema language has no `resolveType`. Add it with a [resolver map](../schema-language.md) under the `RESOLVE_TYPE` key.

## Attributes

Put `#[GQL\Union]` on a class or a PHP interface. The GraphQL name defaults to the short class name.

```php
namespace App\GraphQL\Union;

use App\Entity\Author;
use App\Entity\Post;
use App\Entity\Tag;
use GraphQL\Type\Definition\Type;
use Overblog\GraphQLBundle\Annotation as GQL;
use Overblog\GraphQLBundle\Resolver\TypeResolver;

#[GQL\Union(types: ['Post', 'Author', 'Tag'])]
final class SearchResult
{
    public static function resolveType(TypeResolver $types, object $value): ?Type
    {
        return match (true) {
            $value instanceof Post => $types->resolve('Post'),
            $value instanceof Author => $types->resolve('Author'),
            $value instanceof Tag => $types->resolve('Tag'),
            default => null,
        };
    }
}
```

- `types` is optional. Without it, the bundle takes every `#[GQL\Type]` class that implements the PHP interface, or extends the class, that carries `#[GQL\Union]`.
- The type needs a resolver. Either pass an expression, `#[GQL\Union(resolveType: "query('search_result_type', value)")]`, or give the class a public static `resolveType()` method. The bundle calls that method with its type resolver (`Overblog\GraphQLBundle\Resolver\TypeResolver`) and the value.
- With neither, parsing fails: `The metadata #[Union] has no "resolveType" attribute and the related class has no "resolveType()" public static method.` A `resolveType()` method that is not public and static fails too.

See [Attributes](../attributes.md).
