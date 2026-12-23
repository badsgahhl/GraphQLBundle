# Access patterns

Choose where an access rule runs, so that it sees the data it needs and does not leak results.

## Problem

Hiding a field from the schema and refusing to run it are two different decisions. A rule may depend on the caller only, on the parent object, on the object the field returns, or on the target of a write. Each case needs the check at a different moment.

## Pattern

`public` decides whether a field exists for the current request. A hidden field is missing from introspection, and a query that selects it fails validation with `Cannot query field`. `access` decides at execution time. A denied field resolves to `null` and adds the warning `Access denied to this field.` to `extensions.warnings`.

When `access` runs depends on the field and on the expression:

| Field | Check runs | `value` | `object` |
|---|---|---|---|
| Rule does not use `object` (the default) | before the resolver; a denied resolver never runs | parent | `null` |
| Rule uses `object` | after the resolver | parent | the result; for a nullable list each item, for a connection each node |
| Root mutation field | always before the resolver | root value | always `null` |

A non-null list such as `[Comment!]!` is checked as a whole: `object` is the complete list.

A denied root mutation field puts its message in `errors`, not in `extensions.warnings`.

- For role checks, write the rule without `object`, for example `hasRole('ROLE_EDITOR')`.
- For a rule on the parent object, pass `value` to a voter: `isGranted('POST_EDIT', value)`. The check still runs before the field resolves.
- Use `object` only when the decision needs the field's own result.
- For a write, check the target before the mutation runs. `object` is not available there, so load the target in the expression or check it in the mutation service.

## Example

`Query.post` checks the post it returned. `Post.body` checks the parent post before it resolves. `publishPost` checks the target before it writes.

### YAML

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
                access: "@=object === null or isGranted('POST_VIEW', object)"
                resolve: "@=query('post_by_id', args['id'])"

# config/graphql/types/Post.types.yaml
Post:
    type: object
    config:
        fields:
            title: String!
            body:
                type: String
                access: "@=isGranted('POST_EDIT', value)"

# config/graphql/types/Mutation.types.yaml
Mutation:
    type: object
    config:
        fields:
            publishPost:
                type: Post!
                args:
                    id: ID!
                access: "@=isGranted('POST_EDIT', query('post_by_id', args['id']))"
                resolve: "@=mutation('publish_post', args['id'])"
```

### Attributes

```php
namespace App\Entity;

use Overblog\GraphQLBundle\Annotation as GQL;

#[GQL\Type]
#[GQL\Access("hasRole('ROLE_USER')")]
class Post
{
    #[GQL\Field]
    private string $title;

    #[GQL\Field]
    #[GQL\Access("isGranted('POST_EDIT', value)")]
    private ?string $body = null;

    // other fields, constructor and getters omitted
}
```

`#[GQL\Access]` on the class is the default for every field without its own rule, like `fieldsDefaultAccess` in YAML. `#[GQL\IsPublic]` works the same way for `public` and `fieldsDefaultPublic`. On a `#[GQL\Provider]` method they apply to that field; on the provider class they are the default for every field the provider adds.

## Pitfalls

- A rule with `object` does not prevent the lookup, and it does not fix pages or counts. The resolver loads every row first. Denied items of a nullable list become `null` in place, and denied connection nodes become `null` while their edges, cursors and `totalCount` stay. When a list or count must reflect permissions, filter in the query that loads it.
- A denied field is `null`, and `null` on a non-null field nulls the nearest nullable parent with only a warning. Items are checked one by one only in nullable lists. In `[Post!]` a denied item cannot be `null`, so the whole list becomes `null` with an internal error. Use `[Post]` for lists that you filter with `object`.
- Without `object === null or`, a rule on `object` also runs when the resolver returns `null`. A voter for `Post` subjects does not vote on `null`, so an unknown id gives an "Access denied" warning.
- On a root mutation field, `object` is always `null`, because the rule runs before the write. Load the target in the expression, as above, or check it in the mutation service and throw a `UserError`.
- `public` is evaluated when a type is built, and a schema keeps its types. In a long-running worker the first request's visibility would apply to every later request. Mark the schema `resettable: true` when `public` depends on the request, see [Long-running workers](../operations/long-running-workers.md).
- `isGranted()` and the other security functions need `symfony/security-bundle`. Without it they throw a `LogicException` at request time.

## Related

- [Access control](../security/access-control.md)
- [Expression language](../resolvers/expression-language.md)
- [Attributes reference](../schema/attributes-reference.md)
- [Nested resolvers](nested-resolvers.md)
