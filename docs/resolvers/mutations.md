# Mutations

Mutations change data. They are the fields of the schema's mutation root type. You write them like query fields: a field in the schema calls a method of a mutation service.

## Declare the mutation type

Name the mutation root type in the schema configuration:

```yaml
# config/packages/graphql.yaml
overblog_graphql:
    definitions:
        schema:
            query: Query
            mutation: Mutation
```

Then define its fields. Each field calls a mutation service with `mutation()`:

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
            publishPost:
                type: Post!
                args:
                    id: ID!
                resolve: "@=mutation('publish_post', args['id'])"

CreatePostInput:
    type: input-object
    config:
        fields:
            title: String!
            body: String
            tags: '[String!]'
```

An input object groups the values of a mutation into one argument. See [Input object types](../schema/types/input-object.md).

## Write the mutation service

A mutation service implements `MutationInterface`. With autoconfiguration it is tagged `overblog_graphql.mutation`, and `AliasedInterface` gives its methods short names:

```php
namespace App\GraphQL\Mutation;

use App\Entity\Post;
use App\Repository\PostRepository;
use Doctrine\ORM\EntityManagerInterface;
use Overblog\GraphQLBundle\Definition\Resolver\AliasedInterface;
use Overblog\GraphQLBundle\Definition\Resolver\MutationInterface;
use Overblog\GraphQLBundle\Error\UserError;

final class PostMutation implements MutationInterface, AliasedInterface
{
    public function __construct(
        private PostRepository $posts,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function createPost(array $input): Post
    {
        $post = new Post($input['title'], $input['body'] ?? null);

        $this->entityManager->persist($post);
        $this->entityManager->flush();

        return $post;
    }

    public function publishPost(string $id): Post
    {
        $post = $this->posts->find($id) ?? throw new UserError(sprintf('Post "%s" not found.', $id));

        $post->publish();
        $this->entityManager->flush();

        return $post;
    }

    public static function getAliases(): array
    {
        return [
            'createPost' => 'create_post',
            'publishPost' => 'publish_post',
        ];
    }
}
```

`args['input']` is a plain PHP array with the input fields. An optional field the client leaves out, such as `body`, is not in the array, hence `$input['body'] ?? null`.

The method receives the expression's arguments by position, under strict types. Registration, names and the calling convention are the same as for queries; see [Resolvers](index.md).

## Send a mutation

Send mutations with POST. Pass the input as a variable:

```json
{
  "query": "mutation CreatePost($input: CreatePostInput!) { createPost(input: $input) { id title } }",
  "variables": {
    "input": {
      "title": "Hello GraphQL",
      "body": "My first post."
    }
  }
}
```

```json
{
  "data": {
    "createPost": {
      "id": "42",
      "title": "Hello GraphQL"
    }
  }
}
```

If one request contains several mutation fields, they run one after another in the order of the request.

## What a mutation returns

The return value of the method becomes the parent value of the fields the client selects. Return what the field's type can be read from: here a `Post` entity, whose fields the default field resolver reads through its getters. An array with matching keys works as well. See [Resolvers](index.md) for the lookup rules.

## Errors

Throw `Overblog\GraphQLBundle\Error\UserError` for errors the client may see, as `publishPost` does for an unknown id:

```graphql
mutation { publishPost(id: "99") { id } }
```

```json
{
  "errors": [
    {
      "message": "Post \"99\" not found.",
      "locations": [{"line": 1, "column": 12}],
      "path": ["publishPost"]
    }
  ]
}
```

`publishPost` returns the non-null type `Post!`, so the response carries no data for it. Other exceptions are reported as `Internal server Error`. See [Errors](../errors.md) for the error format, warnings and exception mapping.

## Validation

To validate the input before the mutation runs, configure `validation` on the mutation field or its arguments. See [Validation](../validation.md).

## Access control

An `access` expression on a root mutation field is checked before the mutation runs. If it denies access, the method is not called and the client gets the error `Access denied to this field.`. See [Access control](../security/access-control.md).

## Mutations need POST

The endpoint accepts only query operations over GET. A mutation sent with GET gets the status `405 Method Not Allowed`, the header `Allow: OPTIONS, GET, POST` and this body:

```json
{
  "errors": [
    {
      "message": "Can only perform a mutation operation from a POST request."
    }
  ]
}
```

When a document contains several operations, the operation selected by `operationName` decides. Subscriptions over GET are rejected the same way. On the batch endpoint, one mutation sent with GET rejects the whole batch; see [Batching](batching.md).

## Related

- [Resolvers](index.md)
- [Validation](../validation.md)
- [Errors](../errors.md)
- [Relay mutations](../relay/mutations.md)
