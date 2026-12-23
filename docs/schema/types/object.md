# Object types

An object type is a named set of fields. Each field has a type and a resolver that produces its value. Most types in a schema are object types, including the root types `Query` and `Mutation`.

## Define an object type

```yaml
# config/graphql/types/Post.types.yaml
Post:
    type: object
    config:
        description: A blog post.
        interfaces: [Node]
        fields:
            id: ID!
            title: String!
            body:
                type: String
                description: The post content in Markdown.
            status: PostStatus!
            publishedAt: String
            author: Author!
            comments: '[Comment!]!'
            tags: '[Tag!]!'
```

The key (`Post`) is the GraphQL name of the type. `fields` is required and needs at least one field.

The same type in [GraphQL schema language](../schema-language.md):

```graphql
"""A blog post."""
type Post implements Node {
  id: ID!
  title: String!
  """The post content in Markdown."""
  body: String
  status: PostStatus!
  publishedAt: String
  author: Author!
  comments: [Comment!]!
  tags: [Tag!]!
}
```

With attributes, put `#[GQL\Type]` on a class and `#[GQL\Field]` on its properties or methods. The class must be in a directory covered by an `attribute` mapping; see [Attributes](../attributes.md) for mapping, type guessing and resolvers.

```php
namespace App\Entity;

use Overblog\GraphQLBundle\Annotation as GQL;

#[GQL\Type(interfaces: ['Node'])]
#[GQL\Description('A blog post.')]
class Post
{
    #[GQL\Field(type: 'ID!')]
    private string $id;

    #[GQL\Field]
    private string $title;

    #[GQL\Field]
    private ?string $body = null;

    #[GQL\Field(type: '[Tag!]!')]
    private array $tags = [];

    // getters
}
```

Without an explicit `type`, the type is guessed from the PHP type: `string` becomes `String!`, `?string` becomes `String`.

## Fields

A field is either a map of options or the short form `name: Type`, which sets only the type. `title: String!` is the same as `title: {type: String!}`.

| Key | Description |
| --- | --- |
| `type` | The field type. See [Type references](#type-references). |
| `args` | The field arguments. See [Arguments](#arguments). |
| `resolve` | How the value is produced. See [Resolvers](#resolvers). |
| `description` | Text shown in introspection. |
| `deprecationReason` | Marks the field as deprecated, with this text as the reason. |
| `access` | Access check for the field. See [Access control](../../security/access-control.md). |
| `public` | Whether the field is part of the schema. See [Access control](../../security/access-control.md). |
| `complexity` | Cost of the field for the complexity limit. See [Query limits](../../security/query-limits.md). |
| `validation`, `validationGroups` | Validation of the field arguments. See [Validation](../../validation.md). |
| `builder`, `builderConfig`, `argsBuilder` | Generate the field or its arguments. See [Builders](../../resolvers/builders.md). |

A deprecated field still works. Introspection lists it only when the client asks for deprecated fields (`includeDeprecated: true`).

### Type references

`type` names a type and can wrap it in the list (`[...]`) and non-null (`!`) modifiers. You can combine and nest them.

| `type` | The field returns |
| --- | --- |
| `Tag` | a `Tag` or `null` |
| `Tag!` | a `Tag`, never `null` |
| `[Tag]` | `null` or a list; the items can be `null` |
| `[Tag!]` | `null` or a list of non-null items |
| `[Tag!]!` | a list, never `null`, of non-null items |
| `[[Int]]` | a list of lists |

`String`, `Int`, `Float`, `Boolean` and `ID` are the built-in scalars. Any other name refers to a type of your schema.

> [!NOTE]
> Quote list types in YAML: `'[Tag!]!'`. Without quotes, YAML reads `[Tag!]!` as a sequence and the configuration is invalid.

### Arguments

Arguments use the same short form: `id: ID!`. The long form accepts these keys:

| Key | Description |
| --- | --- |
| `type` | Required. An input type: scalar, enum, input object, or a list of them. |
| `description` | Text shown in introspection. |
| `defaultValue` | Value used when the client omits the argument. |
| `validation` | Validation rules. See [Validation](../../validation.md). |

Arguments have no `deprecationReason`.

```yaml
# config/graphql/types/Query.types.yaml
Query:
    type: object
    config:
        fields:
            post:
                type: Post
                args:
                    id: ID!
                resolve: "@=query('post_by_id', args['id'])"
            posts:
                type: PostConnection
                args:
                    first:
                        type: Int
                        description: Maximum number of posts to return.
                        defaultValue: 20
                    after: String
                    status: PostStatus
                resolve: "@=query('post_list', args)"
```

In a resolver, `args` is an `Overblog\GraphQLBundle\Definition\Argument` object. Read values with `args['first']`; it is `20` when the client omits `first`. [Connections](../../relay/connections.md) shows the `post_list` resolver.

## Resolvers

`resolve` takes one of three forms.

| Form | Example | Behavior |
| --- | --- | --- |
| Expression | `"@=query('post_by_id', args['id'])"` | Compiled to PHP. Variables: `value` (the parent value), `args`, `context`, `info`. See [Expression language](../../resolvers/expression-language.md). |
| Array callable | `['App\GraphQL\Resolver\PostFormatter', 'publishedAt']` | Called with `$value`, `$args`, `$context`, `$info`. The method must be public and static, and the class must be autoloadable when the types are compiled. |
| Any other value | `true`, `[]`, `Draft` | Returned as is for every object. |

```yaml
Post:
    type: object
    config:
        fields:
            title:
                type: String!
                resolve: "@=value.getTitle()"
            publishedAt:
                type: String
                resolve: ['App\GraphQL\Resolver\PostFormatter', 'publishedAt']
            tags:
                type: '[Tag!]!'
                resolve: []
```

```php
namespace App\GraphQL\Resolver;

use App\Entity\Post;
use Overblog\GraphQLBundle\Definition\ArgumentInterface;

final class PostFormatter
{
    public static function publishedAt(Post $post, ArgumentInterface $args): ?string
    {
        return $post->getPublishedAt()?->format(\DateTimeInterface::ATOM);
    }
}
```

> [!WARNING]
> A string like `'App\GraphQL\Resolver\PostFormatter::publishedAt'` is not a callable here. Without `@=` it is a constant: the field returns that string. Use the array form or an expression. The same applies to an array whose method is not public and static: the field returns the array.

A field without `resolve` uses the default field resolver. For a field `title` it reads the array key `title`, calls `getTitle()`, `isTitle()`, `hasTitle()` or `title()`, or reads a public property `title`. See [Resolvers](../../resolvers/index.md).

### `resolveField`

`resolveField` on the type resolves every field that has no `resolve` of its own. It accepts the same three forms and the same variables. `info.fieldName` tells you which field is asked for.

```yaml
Author:
    type: object
    config:
        # authors come as arrays, for example from a remote API
        resolveField: "@=value[info.fieldName]"
        fields:
            id: ID!
            name: String!
```

A field with its own `resolve` does not use `resolveField`.

## Interfaces and `isTypeOf`

`interfaces` lists the [interfaces](interface.md) the type implements. The type must declare every field of each interface with a compatible type.

`isTypeOf` tells graphql-php whether a value belongs to this type. Use an expression that returns a boolean; the variables are `value`, `context` and `info`. graphql-php calls it in two cases:

- An interface or union without `resolveType` asks each possible type through `isTypeOf`.
- Every value returned for this type is checked. When `isTypeOf` returns `false`, the field fails with `Expected value of type "Post" but got: ...`.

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

The `isTypeOf()` expression function returns `true` when `value` is an instance of the class. A value without `@=` is a constant: `isTypeOf: true` matches every value.

## Other options

| Key | Description |
| --- | --- |
| `fieldsDefaultAccess` | Default `access` for fields without their own. See [Access control](../../security/access-control.md). |
| `fieldsDefaultPublic` | Default `public` for fields without their own. See [Access control](../../security/access-control.md). |
| `validation` | Class-level validation. See [Validation](../../validation.md). |
| `builders` | Fields builders that add fields to the type. See [Builders](../../resolvers/builders.md). |

To reuse fields across types, see [Inheritance](../inheritance.md). All keys are listed in the [type configuration reference](../../reference/type-configuration.md).
