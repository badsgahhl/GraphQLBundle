# Mutations with validation

Reject invalid input before a mutation writes anything, and tell the client which field is wrong.

## Problem

GraphQL rejects a missing `title` or a `title` that is not a string. It accepts an empty string, a title of 5000 characters or 300 tags. The mutation must reject such input before it changes data, and the client needs to know which input field failed.

## Pattern

Put Symfony Validator constraints on the input. Both mapping styles validate before your mutation code runs, but they use different mechanisms and report errors in different formats. Both need `symfony/validator` with validation enabled in the framework.

- YAML: add `validation` to arguments and input fields, and `cascade` on the argument that holds an input object. When `resolve` is an `@=` expression, the bundle validates before it evaluates the expression and throws an error with the message `validation`. `validationGroups` on the field selects the groups.
- Attributes: map the input as a class with `#[GQL\Input]`, put `#[Assert\...]` constraints on its properties, and type the mutation parameter with that class. The bundle creates an instance from the arguments and validates it before it calls the method.

Checks that need the database, such as a unique title, belong in the mutation service. Run them before the first write and throw a `UserError` when they fail.

## Example

### YAML

```yaml
# config/graphql/types/Mutation.types.yaml
Mutation:
    type: object
    config:
        fields:
            createPost:
                type: Post!
                args:
                    input:
                        type: CreatePostInput!
                        validation: cascade
                resolve: "@=mutation('create_post', args['input'])"

# config/graphql/types/CreatePostInput.types.yaml
CreatePostInput:
    type: input-object
    config:
        fields:
            title:
                type: String!
                validation:
                    - NotBlank: ~
                    - Length: { max: 120 }
            body: String
            tags:
                type: '[String!]'
                validation:
                    - Count: { max: 5 }
```

The resolver receives `args['input']` as an array. A blank title:

```graphql
mutation {
  createPost(input: {title: ""}) { id }
}
```

returns:

```json
{
  "errors": [
    {
      "message": "validation",
      "locations": [{"line": 2, "column": 3}],
      "path": ["createPost"],
      "extensions": {
        "validation": {
          "input.title": [
            {"message": "This value should not be blank.", "code": "c1051bb4-d103-4f74-8988-acbcafc7fdc3"}
          ]
        }
      }
    }
  ]
}
```

There is no `data` key: `createPost` is non-null, so `data` is `null` and left out.

### Attributes

```php
namespace App\GraphQL\Input;

use Overblog\GraphQLBundle\Annotation as GQL;
use Symfony\Component\Validator\Constraints as Assert;

#[GQL\Input]
final class CreatePostInput
{
    #[GQL\Field]
    #[Assert\NotBlank]
    #[Assert\Length(max: 120)]
    public string $title;

    #[GQL\Field]
    public ?string $body = null;

    #[GQL\Field(type: '[String!]')]
    #[Assert\Count(max: 5)]
    public ?array $tags = null;
}
```

```php
namespace App\GraphQL\Provider;

use App\Entity\Post;
use App\GraphQL\Input\CreatePostInput;
use Overblog\GraphQLBundle\Annotation as GQL;

#[GQL\Provider]
final class PostProvider
{
    #[GQL\Mutation(type: 'Post!')]
    public function createPost(CreatePostInput $input): Post
    {
        // $input is a validated CreatePostInput
    }
}
```

The parameter becomes the argument `input: CreatePostInput!`. The provider must be a public service whose id is its class name, and its fields go to the `Mutation` root type mapped with `#[GQL\Type]`. A violation returns an error with the message `An unknown error occurred.` and, next to the message in the same error entry, a `state` key: `{"input": [{"path": "title", "message": "This value should not be blank.", "code": "c1051bb4-d103-4f74-8988-acbcafc7fdc3"}]}`.

## Pitfalls

- `String!` rejects `null`, not `""`. Add `NotBlank` where an empty string is invalid.
- Constraints of a nested input object do not run by themselves. In YAML, put `cascade` on every argument or input field that holds an input object. With attributes, the bundle validates only the top-level object, or each item of a list; add `#[Assert\Valid]` to properties that hold nested input objects.
- In YAML, a resolver that injects `validator` turns automatic validation off, and `validationGroups` is then ignored. Call `$validator->validate($groups)` yourself before the first write.
- Without the `validator` service, the YAML path fails at request time with an internal error. The attributes path skips validation without any error.
- The two paths report errors differently: `extensions.validation` for YAML, a `state` key in the error entry with a generic message for attributes. Clients that read one format do not see the other.

## Related

- [Validation](../validation.md)
- [Mutations](../resolvers/mutations.md)
- [Input object types](../schema/types/input-object.md)
- [Attributes](../schema/attributes.md)
- [Error handling](error-handling.md)
