# Batching

A batch request sends several GraphQL operations in one HTTP request. The bundle runs them one after another and returns a list of results.

## Endpoints

The batch routes come with the endpoint routes:

| Route file | Route name | Path, relative to the import prefix | Schema |
|---|---|---|---|
| `routing/single.yaml` | `overblog_graphql_batch_endpoint` | `/batch` | the default schema |
| `routing/multiple.yaml` | `overblog_graphql_batch_multiple_endpoint` | `/{schemaName}/batch` | the named schema |

The bundle's `routing/graphql.yml` imports `single.yaml` with the prefix `/` and `multiple.yaml` with the prefix `/graphql`. With it, the batch URLs are `/batch` and `/graphql/{schemaName}/batch`, for example `/graphql/default/batch`. See [Schema configuration](../schema/configuration.md) for routes and schemas.

## Request format

Send a JSON array with the content type `application/json`. Each entry is one operation:

| Key | Required | Description |
|---|---|---|
| `query` | yes | The GraphQL document, as a string |
| `variables` | no | The variables, as an object |
| `operationName` | no | The operation to run, if the document has several |
| `id` | no | Your identifier for the entry, returned with the result |

```json
[
  {
    "id": "post",
    "query": "query Post($id: ID!) { post(id: $id) { title } }",
    "variables": {"id": "1"}
  },
  {
    "id": "latest",
    "query": "{ posts(first: 2) { edges { node { title } } } }"
  }
]
```

The batch endpoint also accepts `multipart/form-data` for file uploads; see [File uploads](file-uploads.md). Other content types are rejected.

## Response format

`batching_method` sets the format of the response:

```yaml
# config/packages/graphql.yaml
overblog_graphql:
    batching_method: relay # default; or apollo
```

With `relay`, each result is wrapped with the entry's `id`. An entry without `id` gets `null`:

```json
[
  {
    "id": "post",
    "payload": {"data": {"post": {"title": "Hello GraphQL"}}}
  },
  {
    "id": "latest",
    "payload": {"data": {"posts": {"edges": [{"node": {"title": "Hello GraphQL"}}, {"node": {"title": "Second post"}}]}}}
  }
]
```

With `apollo`, the response is the plain list of results, in the order of the request:

```json
[
  {"data": {"post": {"title": "Hello GraphQL"}}},
  {"data": {"posts": {"edges": [{"node": {"title": "Hello GraphQL"}}, {"node": {"title": "Second post"}}]}}}
]
```

`batching_method` changes only the response. The request format is the same for both.

## How a batch runs

The bundle runs the entries one after another. Each entry is a separate execution with its own context and its own executor events. A GraphQL error in one entry appears in that entry's result and does not stop the others.

Because the entries run separately, `Deferred` values and loaders do not combine loads across entries. See [Async resolvers and DataLoader](async-and-dataloader.md).

## Errors

These requests fail as a whole with `400 Bad Request`:

| Problem | Message |
|---|---|
| Content type other than `application/json` or `multipart/form-data` | `Batching parser only accepts "application/json" or "multipart/form-data" content-type but got "...".` |
| Body is empty or not valid JSON | `POST body sent invalid JSON` |
| Body is an empty list, `[]` | `Must provide at least one valid query.` |
| An entry's `query` is missing or not a string | `... is not a valid query` |

## Batches over GET

A batch can be sent with GET, with the JSON array as the request body. GET allows only query operations. If one entry is a mutation or a subscription, the whole batch is rejected with `405 Method Not Allowed` before any entry runs. Send batches that contain mutations with POST. See [Mutations](mutations.md).

## Related

- [File uploads](file-uploads.md)
- [Mutations](mutations.md)
- [Configuration reference](../reference/configuration.md)
