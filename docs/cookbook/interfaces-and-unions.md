# Interfaces and unions

Return different object types from one field and tell the executor which type each value is.

## Problem

`Query.search` returns posts, authors and tags in one list. For every value, the executor must pick a concrete object type before it can resolve the selected fields. Clients also want to select `id` on anything that has one, without a fragment per type.

## Pattern

Use an interface when the types share fields clients can select directly, such as `Node { id: ID! }`. Use a union when the types only belong together in one result, such as `SearchResult = Post | Author | Tag`.

The executor picks the type in one of two ways:

- `resolveType` on the interface or union gets each value and returns the type, or its name. Prefer it when one place can recognize every value, for example by its PHP class.
- Without `resolveType`, the executor asks each possible type's `isTypeOf` in turn and takes the first that returns `true`.

## Example

Query services map entity classes to type names: `node_type` for the interface and `search_result_type` for the union.

### YAML

```yaml
# config/graphql/types/Node.types.yaml
Node:
    type: interface
    config:
        fields:
            id: ID!
        resolveType: "@=query('node_type', value)"

# config/graphql/types/Post.types.yaml
Post:
    type: object
    config:
        interfaces: [Node]
        fields:
            id: ID!
            title: String!

# config/graphql/types/SearchResult.types.yaml
SearchResult:
    type: union
    config:
        types: [Post, Author, Tag]
        resolveType: "@=query('search_result_type', value)"
```

### Attributes

```php
// src/Entity/NodeInterface.php
namespace App\Entity;

use Overblog\GraphQLBundle\Annotation as GQL;

#[GQL\TypeInterface(name: 'Node', resolveType: "query('node_type', value)")]
interface NodeInterface
{
    #[GQL\Field(name: 'id', type: 'ID!')]
    public function getId(): string;
}

// src/Entity/Post.php
namespace App\Entity;

use Overblog\GraphQLBundle\Annotation as GQL;

#[GQL\Type]
class Post implements NodeInterface
{
    #[GQL\Field(type: 'ID!')]
    private string $id;

    // other fields and getters omitted
}

// src/GraphQL/Type/SearchResult.php
namespace App\GraphQL\Type;

use Overblog\GraphQLBundle\Annotation as GQL;

#[GQL\Union(types: ['Post', 'Author', 'Tag'], resolveType: "query('search_result_type', value)")]
final class SearchResult
{
}
```

`Post` implements `Node` because the class implements `NodeInterface`; it still declares its own `id` field. Without `resolveType`, the interface picks the attribute type whose class `value` is an instance of. `#[GQL\Union]` without `resolveType` needs a public static `resolveType()` method on the class; otherwise the schema does not compile.

### Resolver

The services behind the aliases are `NodeResolver::resolveType()` from [Interface types](../schema/types/interface.md) and `SearchResolver::resolveType()` from [Union types](../schema/types/union.md). Each maps classes to names, for example in `SearchResolver`:

```php
return match (true) {
    $value instanceof Post => 'Post',
    $value instanceof Author => 'Author',
    $value instanceof Tag => 'Tag',
};
```

## Pitfalls

- `resolveType` can name a type that is not a member of the union, or that does not declare the interface. The field then fails with an internal error, and the log shows `Runtime Object type "Comment" is not a possible type for "SearchResult".` Add the type to `types`, or `Node` to its `interfaces`.
- With `isTypeOf`, the first possible type that returns `true` wins. Two overlapping checks put a value under the wrong type, and if none returns `true` the field fails. Make the checks exclusive, or use `resolveType`.
- A type that no field returns directly, only through an interface, is missing from the schema's type map. It does not appear in introspection, and the `isTypeOf` fallback never tries it. List it in `definitions.schema.types`.
- In YAML, `inherits: [Node]` copies the interface's fields, but it does not declare the interface. Clients get no `Node` contract until the type also lists `interfaces: [Node]`.
- `#[GQL\Type(isTypeOf: ...)]` is not prefixed with `@=` for you, unlike `resolveType`. Write the prefix yourself, or use `resolveType` on the interface or union.

## Related

- [Interface types](../schema/types/interface.md)
- [Union types](../schema/types/union.md)
- [Type inheritance](../schema/inheritance.md)
- [Schema configuration](../schema/configuration.md)
- [Attributes](../schema/attributes.md)
