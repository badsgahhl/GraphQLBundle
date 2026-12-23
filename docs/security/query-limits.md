# Query limits

A GraphQL client decides how big its query is. A deeply nested or very wide query can keep your server busy for a long time. The bundle can reject such queries before it runs them, can turn off introspection, and accepts only queries over `GET`.

| Option | Default | Effect |
|---|---|---|
| `security.query_max_depth` | `0` (off) | Reject queries nested deeper than this |
| `security.query_max_complexity` | `0` (off) | Reject queries whose computed cost is higher than this |
| `security.enable_introspection` | `true` | Allow `__schema` and `__type` queries |

## Query depth

```yaml
# config/packages/graphql.yaml
overblog_graphql:
    security:
        query_max_depth: 10
```

Depth counts nested selections. Fields directly in the operation have depth 0, and each field with its own selection adds one level. Leaf fields do not count. This query has depth 4 (`post` 0, `author` 1, `posts` 2, `edges` 3, `node` 4):

```graphql
{
  post(id: "1") {
    author {
      posts(first: 5) {
        edges {
          node {
            title
          }
        }
      }
    }
  }
}
```

A query over the limit is not executed. With `query_max_depth: 3`, this query gets:

```json
{
  "errors": [
    {
      "message": "Max query depth should be 3 but got 4."
    }
  ]
}
```

The depth rule also counts introspection queries. A low limit can reject the introspection query that GraphiQL and code generators send.

## Query complexity

```yaml
# config/packages/graphql.yaml
overblog_graphql:
    security:
        query_max_complexity: 1000
```

By default each field costs `1` plus the cost of its selected sub-fields, and the cost of the query is the sum of its top-level fields. Fields that return many items should cost more. Set `complexity` on the field with an expression:

```yaml
# config/graphql/types/Query.types.yaml
Query:
    type: object
    config:
        fields:
            posts:
                type: PostConnection
                args:
                    first:
                        type: Int
                        defaultValue: 20
                    after: String
                    status: PostStatus
                complexity: "@=1 + childrenComplexity * (args['first'] ? args['first'] : 20)"
                # resolve and other keys as usual
```

| Variable | Content |
|---|---|
| `childrenComplexity` | The cost of the selected sub-fields |
| `args` | The field arguments with their default values, an `Overblog\GraphQLBundle\Definition\Argument` object; a missing argument is `null` |

For `{ posts(first: 5) { edges { node { title } } } }` the cost is `1 + 3 * 5 = 16`: `title` costs 1, `node` 2 and `edges` 3. Without `first`, `args['first']` holds the default `20` and the cost is `1 + 3 * 20 = 61`. The fallback `20` covers a client that sends `first: null`. A query over the limit is not executed; with `query_max_complexity: 20` the second query gets:

```json
{
  "errors": [
    {
      "message": "Max query complexity should be 20 but got 61."
    }
  ]
}
```

> [!WARNING]
> `complexity` must be an expression that starts with `@=`. A plain value such as `complexity: 50` compiles to a function that returns `0`, so the field and everything below it cost nothing. Write `complexity: "@=50 + childrenComplexity"` instead. With attributes, `#[GQL\Field(complexity: '50 + childrenComplexity')]` is always treated as an expression.

The complexity rule ignores the `__schema` field and everything below it.

## Introspection

Introspection lets clients ask for the schema itself with `__schema` and `__type`. GraphiQL uses it for documentation and autocompletion, and client code generators use it to read your types. You can turn it off, for example in production only:

```yaml
# config/packages/graphql.yaml
when@prod:
    overblog_graphql:
        security:
            enable_introspection: false
```

A query that contains `__schema` or `__type`, such as `{ __schema { types { name } } }`, is then rejected:

```json
{
  "errors": [
    {
      "message": "GraphQL introspection is not allowed, but the query contained __schema or __type",
      "locations": [{"line": 1, "column": 3}]
    }
  ]
}
```

`__typename` still works. Without introspection:

- GraphiQL cannot show the documentation or complete fields.
- `graphql:dump-schema` in its default `json` format runs an introspection query. It reports success but writes `null` to the file, or the error with `--modern`. The `graphql` format (SDL) does not use introspection and still works. See [Commands](../operations/commands.md).

## Values and environment variables

`query_max_depth` and `query_max_complexity` take an integer of `0` or more. `0` and `false` turn the limit off, numeric strings are cast to integers, and negative values are rejected when the container is built. To read the limit from an environment variable, use the `int` processor:

```yaml
# config/packages/graphql.yaml
overblog_graphql:
    security:
        query_max_depth: '%env(int:GRAPHQL_MAX_DEPTH)%'
        query_max_complexity: '%env(int:GRAPHQL_MAX_COMPLEXITY)%'
```

## The limits apply to the whole process

The bundle stores these three settings in graphql-php's global validation rules. They apply to every schema of your application; you cannot set different limits per schema. They also apply to any other code in the same PHP process that validates queries with graphql-php's default rules. In a long-running worker they stay the same for every request. See [Long-running workers](../operations/long-running-workers.md).

## Only queries over GET

The endpoint accepts `GET` for queries only. `GET` requests can be triggered by links and images from other sites, and caches may repeat them, so a mutation must use `POST`. A mutation or subscription over `GET` gets status `405`, the header `Allow: OPTIONS, GET, POST`, and this body (with `subscription` for a subscription):

```json
{
  "errors": [
    {
      "message": "Can only perform a mutation operation from a POST request."
    }
  ]
}
```

- The check uses the operation that `operationName` selects. A `GET` request with a query and a mutation in one document is accepted when `operationName` names the query.
- On the batch endpoint, one non-query operation rejects the whole batch.
- A query with a syntax error is not rejected here; the client gets the usual GraphQL syntax error.
- `OPTIONS` always returns status `200` with the body `[]`. Any method other than `OPTIONS`, `GET` and `POST` gets `405` with the same `Allow` header.

## Related

- [Access control](access-control.md)
- [CORS](cors.md)
- [Batching](../resolvers/batching.md)
- [graphql-php security](https://webonyx.github.io/graphql-php/security/): the rules behind these options
