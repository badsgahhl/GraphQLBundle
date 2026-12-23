# Error handling

Decide which failures a client may read, and keep everything else in your logs.

## Problem

`publishPost` can fail because the post does not exist, because it is already published, or because the database is down. The client needs a clear message for the first two. The third needs full diagnostics in the log, but its message must not reach the client.

## Pattern

The bundle's error handler is enabled by default. It sorts what a resolver throws:

| Thrown | Response | Logged |
|---|---|---|
| `UserError` | its message in `errors`, the field is `null` | only its previous exception, level `error` |
| `UserErrors` | one entry in `errors` per message, all with the field's path | only previous exceptions of its items |
| `UserWarning` | its message in `extensions.warnings`, the field is `null`, the rest of the data stays | only its previous exception, level `warning` |
| any other exception | `Internal server Error` in `errors` | the exception, level `critical` |

`UserError`, `UserErrors` and `UserWarning` live in `Overblog\GraphQLBundle\Error`. `GraphQL\Error\UserError` from graphql-php is treated like `UserError`.

- Throw a `UserError` with a message you wrote for the client. When it replaces a known exception, pass that exception as the previous one, so the log keeps it.
- Throw `UserErrors` to report several problems of one field at once.
- Throw a `UserWarning` when the rest of the response is still useful without the field.
- Let unexpected exceptions through. The client sees the internal message, set with `errors_handler.internal_error_message`.
- To expose a third-party exception, list its class under `errors_handler.exceptions.errors` or `.warnings`. The client then sees the exception's own message.
- If clients must branch on an outcome as part of the normal flow, model it in the schema, for example as a payload field, instead of an error message.

## Example

Errors work the same for YAML and attribute mappings: they are thrown in PHP and configured in the bundle config. This is `PostMutation::publishPost()` from [Mutations](../resolvers/mutations.md), extended by a status check (`PostStatus` is `App\Entity\PostStatus`):

```php
public function publishPost(string $id): Post
{
    $post = $this->posts->find($id) ?? throw new UserError(sprintf('Post "%s" not found.', $id));

    if (PostStatus::PUBLISHED === $post->getStatus()) {
        throw new UserError('This post is already published.');
    }

    $post->publish();
    $this->entityManager->flush();

    return $post;
}
```

The request:

```graphql
mutation {
  publishPost(id: "42") { id }
}
```

returns for a published post:

```json
{
  "errors": [
    {
      "message": "This post is already published.",
      "locations": [{"line": 2, "column": 3}],
      "path": ["publishPost"]
    }
  ]
}
```

`publishPost` is non-null, so `data` is `null` and left out. If `flush()` fails, the client gets `Internal server Error` and the log gets the exception.

To expose an exception you do not throw yourself, map it:

```yaml
# config/packages/graphql.yaml
overblog_graphql:
    errors_handler:
        exceptions:
            errors:
                - App\Exception\PostLockedException
```

## Pitfalls

- `new UserError($e->getMessage())` sends an internal message, with SQL, paths or hostnames, to the client. Write the message yourself and pass `$e` as the previous exception.
- A mapped exception reaches the client with its own message. With `map_exceptions_to_parent: true`, every subclass of a listed class does too, so listing `RuntimeException` exposes almost everything. List specific classes of your application.
- Reporting one condition sometimes as an error and sometimes as data makes clients handle it twice. Pick one contract per condition.
- `UserErrors` accepts only strings and `UserError` objects. Anything else, a `UserWarning` for example, throws an `InvalidArgumentException` when you build it, and the client gets an internal error.
- With `errors_handler.enabled: false` the table above no longer applies. graphql-php formats errors itself: `UserErrors` are masked, warnings land in `errors`, exception mapping and logging stop.

## Related

- [Errors](../errors.md)
- [Events](../events.md)
- [Mutations with validation](mutations-with-validation.md)
- [Access patterns](access-patterns.md)
