# Input object types

An input object groups several values that a client sends as one argument, typically the data of a mutation. Its fields hold scalars, enums, other input objects, or lists of them.

## Define an input object

```yaml
# config/graphql/types/CreatePostInput.types.yaml
CreatePostInput:
    type: input-object
    config:
        description: Data for a new post.
        fields:
            title: String!
            body:
                type: String
                description: Content in Markdown.
            tags:
                type: '[String!]'
                defaultValue: []
```

`fields` is required and needs at least one field. The short form `title: String!` sets only the type.

| Key | Description |
| --- | --- |
| `type` | Required. An input type: scalar, enum, input object, or a list of them. |
| `description` | Text shown in introspection. |
| `defaultValue` | Value used when the client omits the field. |
| `deprecationReason` | Marks the field as deprecated, with this text as the reason. |
| `public` | Whether the field is part of the schema. See [Access control](../../security/access-control.md). |
| `validation` | Validation rules for the field. See [Validation](../../validation.md). |

The type itself also accepts `description` and a class-level `validation`.

The same type in [GraphQL schema language](../schema-language.md):

```graphql
"""Data for a new post."""
input CreatePostInput {
  title: String!
  """Content in Markdown."""
  body: String
  tags: [String!] = []
}
```

## Use it as an argument

```yaml
# config/graphql/types/Mutation.types.yaml
Mutation:
    type: object
    config:
        fields:
            createPost:
                type: Post!
                args:
                    input: CreatePostInput!
                resolve: "@=mutation('create_post', args['input'])"
```

```graphql
mutation {
  createPost(input: {title: "Hello", tags: ["php"]}) {
    id
  }
}
```

## Values in the resolver

`args` is an `Overblog\GraphQLBundle\Definition\Argument` object. `args['input']` is a PHP array with one key per field the client sent:

```php
namespace App\GraphQL\Mutation;

use App\Entity\Post;
use Overblog\GraphQLBundle\Definition\Resolver\AliasedInterface;
use Overblog\GraphQLBundle\Definition\Resolver\MutationInterface;

final class PostMutation implements MutationInterface, AliasedInterface
{
    public function createPost(array $input): Post
    {
        // ['title' => 'Hello', 'tags' => ['php']]
        $post = new Post($input['title'], $input['body'] ?? null);
        // ...

        return $post;
    }

    public static function getAliases(): array
    {
        return ['createPost' => 'create_post'];
    }
}
```

A field the client omits is missing from the array, unless it has a `defaultValue`: for `{title: "Hello"}`, `$input['tags']` is `[]` and `body` is not set.

## Attributes

Put `#[GQL\Input]` on a class and `#[GQL\InputField]` (or `#[GQL\Field]`) on its properties. The GraphQL name is the short class name with the suffix `Input`, added if missing.

```php
namespace App\GraphQL\Input;

use Overblog\GraphQLBundle\Annotation as GQL;

#[GQL\Input]
final class CreatePostInput
{
    #[GQL\InputField]
    public string $title;

    #[GQL\InputField]
    public ?string $body = null;

    #[GQL\InputField(type: '[String!]', defaultValue: [])]
    public array $tags = [];
}
```

Types are guessed from the PHP types when `type` is missing: `string` becomes `String!`, `?string` becomes `String`.

The resolver still receives an array. To get a `CreatePostInput` instance instead, use the `arguments()` expression function or an attribute-based mutation; see [Attributes](../attributes.md).
