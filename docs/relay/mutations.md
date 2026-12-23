# Relay mutations

A Relay mutation takes one argument, `input`, and returns a payload object. Both types carry an optional `clientMutationId`. The client may send one with the input, and the bundle copies it into the payload, so the client can match responses to requests.

This page turns the blog's `createPost` into a Relay mutation. For mutations without this structure, see [Mutations](../resolvers/mutations.md).

## Define the input and payload types

```yaml
# config/graphql/types/CreatePost.types.yaml
CreatePostInput:
    type: relay-mutation-input
    config:
        fields:
            title:
                type: String!
            body:
                type: String

CreatePostPayload:
    type: relay-mutation-payload
    config:
        fields:
            post:
                type: Post!
```

The bundle adds `clientMutationId` to both types:

```graphql
input CreatePostInput {
  title: String!
  body: String
  clientMutationId: String
}

type CreatePostPayload {
  post: Post!
  clientMutationId: String
}
```

`clientMutationId` is a nullable `String` on both types. The GraphQL name of a `relay-mutation-input` type always ends in `Input`, and the name of a `relay-mutation-payload` type always ends in `Payload`. A key `CreatePost` with `type: relay-mutation-input` becomes the GraphQL type `CreatePostInput`, while your config still refers to it as `CreatePost`. Give the keys the suffix, as above, so both names match.

## Define the mutation field

```yaml
# config/graphql/types/Mutation.types.yaml
Mutation:
    type: object
    config:
        fields:
            createPost:
                builder: Relay::Mutation
                builderConfig:
                    inputType: CreatePostInput
                    payloadType: CreatePostPayload
                    mutateAndGetPayload: "@={post: mutation('create_post', value.getArrayCopy())}"
```

This generates:

```graphql
type Mutation {
  createPost(input: CreatePostInput!): CreatePostPayload
}
```

| Option (`builderConfig`) | Description |
|---|---|
| `inputType` | Type of the `input` argument. The argument is non-null: `input: <inputType>!`. |
| `payloadType` | Type of the field. It stays nullable. |
| `mutateAndGetPayload` | Required. An expression starting with `@=`, or a constant map that is returned as the payload. |

In `mutateAndGetPayload`, `value` is the `input` argument as an `ArgumentInterface` object: `value['title']` reads one input field, `value.getArrayCopy()` returns all of them as an array. `args` (all field arguments), `context` and `info` are available too. A string without `@=` is rejected with `Cannot parse "mutateAndGetPayload" configuration string.`.

The expression above reuses `PostMutation::createPost()` from [Mutations](../resolvers/mutations.md) through its alias `create_post`. The method takes the input as an array, which here also holds `clientMutationId` if the client sent one, and returns a `Post`. The hash `{post: ...}` turns the result into the payload, an array with the key `post`.

```graphql
mutation {
  createPost(input: {title: "Hello GraphQL", clientMutationId: "req-1"}) {
    clientMutationId
    post { id title }
  }
}
```

```json
{
  "data": {
    "createPost": {
      "clientMutationId": "req-1",
      "post": {"id": "UG9zdDox", "title": "Hello GraphQL"}
    }
  }
}
```

The `id` is a global ID, see [Node and global IDs](node.md).

## The payload and `clientMutationId`

After `mutateAndGetPayload` returns, the bundle writes the input's `clientMutationId` into the payload. For an array it sets the key `clientMutationId`, for an object the property of that name. If the client sent no `clientMutationId`, the value is `null`. Return an array or an object; other values are passed on unchanged.

> [!NOTE]
> On PHP 8.2 and later, writing `clientMutationId` to an object whose class does not declare that property triggers a dynamic property deprecation. Return an array, a `stdClass`, or an object with a public `clientMutationId` property.

## Returning a promise

`mutateAndGetPayload` may return a promise of the payload. The bundle sets `clientMutationId` once the promise resolves. See [Async and DataLoader](../resolvers/async-and-dataloader.md) for the promise adapters.

## Attributes

With attributes, `isRelay: true` makes an input class a `relay-mutation-input` type and an object class a `relay-mutation-payload` type:

```php
namespace App\GraphQL\Input;

use Overblog\GraphQLBundle\Annotation as GQL;

#[GQL\Input(isRelay: true)]
final class CreatePostInput
{
    #[GQL\Field(type: 'String!')]
    public string $title;

    #[GQL\Field(type: 'String')]
    public ?string $body = null;
}
```

Use `#[GQL\Type(isRelay: true)]` on the payload class in the same way. See the [attributes reference](../schema/attributes-reference.md).
