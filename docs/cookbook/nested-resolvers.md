# Nested resolvers

Give a field below the root its own resolver, so it loads data only when a client selects it.

## Problem

`Query.post` returns a post. A client may also select the post's comments, or an author's posts page by page. If the root resolver loads all of that up front, every request pays for data most clients never select. Each nested lookup also needs the right parent object and its own arguments.

## Pattern

Put a `resolve` expression on the nested field. A nested resolver is a field resolver, not a second GraphQL operation: `query('alias', ...)` calls a method of a resolver service during the current execution. Registering an alias does not add a field to the schema.

Inside the expression:

- `value` is the parent object, the result of the parent field's resolver.
- `args` holds the arguments of this field only.
- `context` is an `ArrayObject` shared by all resolvers of the operation. Pass it only when the resolver needs request state.

Whatever the resolver returns becomes `value` for the fields selected below it.

Leave `resolve` out when the parent already holds the data. The default resolver reads an array key, then a `get`, `is` or `has` getter or a method with the field's name, then a public property. Use `resolveField` only when one function must resolve every field of a type.

## Example

`Post.comments` needs only the parent. `Author.posts` needs the parent and its own `first` and `after` arguments.

### YAML

```yaml
# config/graphql/types/Post.types.yaml
Post:
    type: object
    config:
        fields:
            id: ID!
            title: String!
            comments:
                type: '[Comment!]!'
                resolve: "@=query('comments_by_post', value)"

# config/graphql/types/Author.types.yaml
Author:
    type: object
    config:
        fields:
            id: ID!
            name: String!
            posts:
                type: PostConnection
                argsBuilder: Relay::ForwardConnection
                resolve: "@=query('posts_by_author', value, args)"
```

### Attributes

```php
namespace App\Entity;

use Overblog\GraphQLBundle\Annotation as GQL;

#[GQL\Type]
class Author
{
    #[GQL\Field(type: 'ID!')]
    private string $id;

    #[GQL\Field(type: 'PostConnection', resolve: "query('posts_by_author', value, args)")]
    #[GQL\ArgsBuilder('Relay::ForwardConnection')]
    private array $posts = [];

    // other fields, constructor and getters omitted
}
```

`Post.comments` follows the same form: `#[GQL\Field(type: '[Comment!]!', resolve: "query('comments_by_post', value)")]`. `value` is the `Author` the parent field returned. Fields without `resolve`, such as `id`, use the default resolver, here the getter `getId()`.

### Resolver

```php
namespace App\GraphQL\Resolver;

use App\Entity\Post;
use App\Repository\CommentRepository;
use Overblog\GraphQLBundle\Definition\Resolver\AliasedInterface;
use Overblog\GraphQLBundle\Definition\Resolver\QueryInterface;

final class CommentResolver implements QueryInterface, AliasedInterface
{
    public function __construct(private CommentRepository $comments)
    {
    }

    public function byPost(Post $post): array
    {
        return $this->comments->findBy(['post' => $post]);
    }

    public static function getAliases(): array
    {
        return ['byPost' => 'comments_by_post'];
    }
}
```

`posts_by_author` receives the author and an `ArgumentInterface` with `first` and `after`. [Pagination](pagination.md) shows how to turn them into a connection.

## Pitfalls

- A child sees only its own arguments. `args` in `Post.comments` does not contain the `status` filter of `Query.posts`. If a descendant needs an ancestor's argument, have the ancestor's resolver return it together with the data.
- `query()` calls the method once per parent. It does not deduplicate or batch calls, so 20 posts with `comments` selected run 20 queries. Batch them with a buffer, see [DataLoader and N+1 queries](dataloader.md).
- Sibling fields have no guaranteed order. The GraphQL specification runs only root mutation fields in sequence. Do not let one field depend on a side effect of another; return shared data from the parent or share a request-scoped loader.
- Expression arguments reach the method by position and under `strict_types`. A `string $postId` parameter that receives an `int` from `value.getId()` throws a `TypeError`. Match the parameter types, or pass the parent object as above.
- A nested field does not inherit the parent's `access` rule. `Author.posts` returns posts even if `Query.post` checks `POST_VIEW`. Add the rule to every field that exposes the data, see [Access patterns](access-patterns.md).

## Related

- [Resolvers](../resolvers/index.md)
- [Expression language](../resolvers/expression-language.md)
- [Async resolvers and DataLoader](../resolvers/async-and-dataloader.md)
- [Attributes](../schema/attributes.md)
