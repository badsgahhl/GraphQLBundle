# Access control

The bundle has two ways to restrict fields:

- `access` keeps a field in the schema, but withholds its value when a check fails.
- `public` removes a field from the schema, so a client cannot see or query it.

Both take a boolean or an [expression](../resolvers/expression-language.md). Access control works per field. There is no type-level check; `fieldsDefaultAccess` sets the same check on every field of a type.

## Field access

Add `access` to a field of an object type. The field resolves only if the expression returns `true`. Here only logged-in users can read the body of a post:

```yaml
# config/graphql/types/Post.types.yaml
Post:
    type: object
    config:
        fields:
            id: ID!
            title: String!
            body:
                type: String
                access: "@=isAuthenticated()"
```

`fieldsDefaultAccess` copies a check into every field of the type that has no `access` of its own. A field's own `access` always wins. Here every mutation needs a logged-in user, and `publishPost` needs an editor:

```yaml
# config/graphql/types/Mutation.types.yaml
Mutation:
    type: object
    config:
        fieldsDefaultAccess: "@=hasRole('ROLE_USER')"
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
                access: "@=hasRole('ROLE_EDITOR')"
```

`access` also accepts literals:

- `access: true` turns the check off for this field. Use it to exempt a field from `fieldsDefaultAccess`.
- `access: false` always denies. The client gets the warning described below, also on root mutation fields.

Set `access` on object type fields. An `access` on an interface field does not protect the fields of the types that implement the interface.

> [!WARNING]
> A [resolver map](../schema/schema-language.md) entry for a field replaces the resolver that carries the `access` check. `access` and `fieldsDefaultAccess` then no longer apply to that field, and nothing reports it. Check access inside the resolver for such fields, or do not combine resolver maps with `access`.

## What a denied client sees

A denied field resolves to `null`, and the response gets a warning under `extensions.warnings`. There is no entry in `errors`. An anonymous client that asks for `body`:

```graphql
{
  post(id: "1") {
    title
    body
  }
}
```

gets:

```json
{
  "data": {
    "post": {
      "title": "Hello GraphQL",
      "body": null
    }
  },
  "extensions": {
    "warnings": [
      {
        "message": "Access denied to this field.",
        "locations": [{"line": 4, "column": 5}],
        "path": ["post", "body"]
      }
    ]
  }
}
```

Three cases differ:

- **Root mutation fields** are always checked before the resolver runs. A denied mutation does not run, and the client gets an error in `errors` instead of a warning. Since `publishPost` is non-null (`Post!`), the `null` reaches the root and the response has no `data` at all:

  ```json
  {
    "errors": [
      {
        "message": "Access denied to this field.",
        "locations": [{"line": 2, "column": 3}],
        "path": ["publishPost"]
      }
    ]
  }
  ```

- **Fields in a mutation result**, such as `status` of the returned `Post`, follow the rules for queries.
- **Non-null fields**: a denied `title: String!` cannot be `null`, so its parent `post` becomes `null`. The response still has only the warning. Give fields with `access` a nullable type if the rest of the object should stay readable.

## Expression variables

| Variable | Content |
|---|---|
| `value` | The parent value, for example the `Post` when `body` is resolved |
| `args` | The field arguments, an `Overblog\GraphQLBundle\Definition\Argument` object |
| `context` | The context `ArrayObject`; `context['request']` holds the current request |
| `info` | The `GraphQL\Type\Definition\ResolveInfo` of the field |
| `object` | The value the resolver returned (see below) |

All expression functions are available, for example `isGranted()`, `hasRole()` and `query()`. See [Expression language](../resolvers/expression-language.md).

The check runs every time the field resolves. For `body` on a list of 50 posts it runs 50 times, so keep it cheap.

## Check the resolved value with `object`

By default the bundle checks access before it calls the resolver. If the check fails, the resolver does not run.

When the expression uses `object`, the order changes: the resolver runs first, then the check runs with its result in `object`. Use this when the decision depends on the returned data. Drafts, for example, should only be visible to editors:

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
                access: "@=object === null or isGranted('POST_VIEW', object)"
```

`isGranted('POST_VIEW', object)` asks the Symfony security system, so a [voter](https://symfony.com/doc/current/security/voters.html) for `POST_VIEW` and `Post` subjects can decide per post, for example: published posts for everyone, drafts for `ROLE_EDITOR`. `hasPermission(object, 'POST_VIEW')` does the same.

The check also runs when the resolver returns `null`; `object` is then `null`. A voter for `Post` subjects does not vote on `null`, so without `object === null or` an unknown id would produce an "Access denied" warning.

What `object` holds depends on the field type:

| Field returns | `object` is | When denied |
|---|---|---|
| A single value, for example `Post` | the returned value | field `null` and a warning |
| A nullable list, for example `[Comment]` | each item in turn | that item becomes `null`, no warning |
| A Relay connection built by `ConnectionBuilder` or `Paginator` | each edge's `node` in turn | that `node` becomes `null`, no warning |
| A non-null list, for example `[Comment]!` | the whole list | the parent becomes `null`, and a warning |

With the same expression on `Query.posts`, a reader gets the published posts as nodes and `{"node": null}` for drafts.

Keep in mind:

- The resolver runs even for clients who are denied. Do not use `object` checks on fields whose resolver changes data.
- A denied item of a list with non-null items (`[Comment!]`) cannot become `null`. The whole list becomes `null` and the client gets an internal error. Use nullable items for lists that you filter this way.
- On root mutation fields the check always runs first, so `object` is `null` there.
- Per-item filtering applies to the bundle's `Overblog\GraphQLBundle\Relay\Connection\Output\Connection` class and its subclasses. Another connection class is checked as a whole. See [Connections](../relay/connections.md).

## Promises

An access expression may return a promise instead of a boolean, for example a `GraphQL\Deferred` from a service that loads permissions in batches. The bundle waits for the promise in both modes, also for list items and connection nodes. See [Async resolvers and DataLoader](../resolvers/async-and-dataloader.md).

## Hide fields with `public`

`public` decides whether a field exists in the schema. A hidden field is missing from introspection, and a query that uses it fails validation with an error such as `Cannot query field "status" on type "Post".` Nothing in the query runs.

Readers of the blog do not need to know that drafts exist, so `status` is visible to editors only:

```yaml
# config/graphql/types/Post.types.yaml
Post:
    type: object
    config:
        fields:
            title: String!
            status:
                type: PostStatus!
                public: "@=hasRole('ROLE_EDITOR')"
```

- `public: false` always hides a field, `public: true` always shows it.
- `fieldsDefaultPublic` on an object type sets `public` for every field without its own `public`.
- In a `public` expression, `fieldName` holds the field name and `typeName` the name of the type the field belongs to. `value`, `args`, `context`, `info` and `object` do not exist here, because the expression runs when the type is built, not when a field resolves.

```yaml
Post:
    type: object
    config:
        fieldsDefaultPublic: "@=fieldName != 'status' or hasRole('ROLE_EDITOR')"
```

> [!WARNING]
> Do not use `fieldName` and `typeName` in the same expression. The generated PHP code then declares the parameter `$fieldName` twice, and PHP stops with a fatal error when it loads the type class. Write the type name as a string and use only `fieldName`.

The bundle evaluates `public` once, when it builds the type. With PHP-FPM that happens in every request. A long-running worker keeps built types between requests, so a visibility that depends on the current user needs `resettable: true` on the schema. See [Long-running workers](../operations/long-running-workers.md).

### Input fields

`public` also works on fields of an input object. A hidden input field is removed from the input type, and a client that sends it gets an error:

```yaml
# config/graphql/types/CreatePostInput.types.yaml
CreatePostInput:
    type: input-object
    config:
        fields:
            title: String!
            body: String
            tags:
                type: "[String!]"
                public: "@=hasRole('ROLE_EDITOR')"
```

Keep at least one visible field in every input type; an input type without fields is not valid GraphQL. `fieldsDefaultPublic` does not exist for input objects.

## Attributes

With PHP attributes, put `#[GQL\Access]` or `#[GQL\IsPublic]` next to `#[GQL\Field]`. Without `#[GQL\Field]` the bundle throws an exception. The `@=` prefix is optional.

```php
namespace App\Entity;

use Overblog\GraphQLBundle\Annotation as GQL;

#[GQL\Type]
class Post
{
    #[GQL\Field]
    private string $title;

    #[GQL\Field]
    #[GQL\Access('isAuthenticated()')]
    private ?string $body = null;

    #[GQL\Field]
    #[GQL\IsPublic("hasRole('ROLE_EDITOR')")]
    private PostStatus $status = PostStatus::DRAFT;

    // other fields, constructor and getters omitted
}
```

On a `#[GQL\Type]` class the two attributes set `fieldsDefaultAccess` and `fieldsDefaultPublic`. On a `#[GQL\Provider]` class they apply to every field of the provider without its own attribute. `#[GQL\IsPublic]` also works on properties of a `#[GQL\Input]` class. See [Attributes](../schema/attributes.md).

## Security functions

`isGranted()`, `hasRole()`, `hasAnyRole()`, `hasPermission()`, `hasAnyPermission()`, `isAuthenticated()` and `isFullyAuthenticated()` delegate to the Symfony security system, so they need SecurityBundle. Role checks follow your role hierarchy.

> [!WARNING]
> `isAnonymous()` returns `true` for every user, logged in or not, because Symfony always grants `PUBLIC_ACCESS`. Use `not isAuthenticated()` to detect anonymous users. `isRememberMe()` returns `true` for every logged-in user, not only for users logged in by a remember-me cookie. See [Expression language](../resolvers/expression-language.md).

## Related

- [Query limits](query-limits.md): depth, complexity, introspection
- [Errors](../errors.md): how warnings and errors reach the client
- [Type configuration](../reference/type-configuration.md): all field keys
