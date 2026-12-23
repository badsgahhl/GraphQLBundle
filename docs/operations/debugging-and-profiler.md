# Debugging and profiler

These options and tools help you inspect requests and schemas during development.

## Execution time and memory

`definitions.show_debug_info` adds the duration and memory usage of each execution to the response.

```yaml
# config/packages/dev/graphql.yaml
overblog_graphql:
    definitions:
        show_debug_info: true
```

```json
{
    "data": { "post": { "title": "Hello GraphQL" } },
    "extensions": {
        "debug": {
            "executionTime": "12 ms",
            "memoryUsage": "0.50 MiB"
        }
    }
}
```

## Schema validation on every request

`definitions.config_validation` runs graphql-php's schema validation (`Schema::assertValid()`) before a query is executed. It reports broken type definitions as an exception instead of letting them fail in odd places. It defaults to `%kernel.debug%`, so it is on in `dev` and off in `prod`. To check a schema without sending a request, use `bin/console graphql:validate`, see [Commands](commands.md).

## Error details

`errors_handler.debug` adds debug details under `extensions` of each error and warning: `file` and `line` always, `trace` when the error wraps an exception, and `debugMessage` with the original message when `message` was masked. The `message` itself stays masked. It also defaults to `%kernel.debug%`. See [Errors](../errors.md).

## Symfony profiler

With the Symfony WebProfilerBundle and Twig installed, the bundle adds a GraphQL panel to the profiler. For every GraphQL request it shows:

- the query, its variables and the result,
- the execution time,
- the first error, if any,
- the number of root fields that were queried,
- the SDL of every schema.

| Option (`overblog_graphql.profiler.*`) | Default | Meaning |
|---|---|---|
| `enabled` | `%kernel.debug%` | Register the data collector and the panel. |
| `query_match` | `null` | Part of the URL that marks GraphQL requests in the profile list. `null` uses the path of the `overblog_graphql_endpoint` route. |

The panel lists only `POST` requests, at most the last 100. If your endpoint has a different path, set `query_match` to a string that occurs in its URL:

```yaml
# config/packages/dev/graphql.yaml
overblog_graphql:
    profiler:
        query_match: /api/graphql
```

> [!NOTE]
> The panel needs the route `overblog_graphql_endpoint`. It exists when you import `routing/graphql.yml` or `routing/single.yaml`. An app that imports only `routing/multiple.yaml` has no such route.

## GraphiQL

The bundle has no built-in GraphiQL page. Install [OverblogGraphiQLBundle](https://github.com/overblog/GraphiQLBundle) for a GraphiQL interface in development. GraphiQL relies on introspection, so keep `security.enable_introspection` enabled where you use it.

```bash
composer require --dev overblog/graphiql-bundle
```

## Related

- [Commands](commands.md)
- [Events](../events.md)
