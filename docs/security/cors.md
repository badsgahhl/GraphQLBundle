# CORS

A browser lets a page on one origin read responses from another origin only if the response carries CORS headers (Cross-Origin Resource Sharing). The bundle has a minimal CORS handler for development. It is off by default.

```yaml
# config/packages/graphql.yaml
overblog_graphql:
    security:
        handle_cors: true
```

## What the handler does

When `handle_cors` is `true` and the request has an `Origin` header, the GraphQL controller adds these headers to its response:

| Header | Value |
|---|---|
| `Access-Control-Allow-Origin` | the value of the request's `Origin` header |
| `Access-Control-Allow-Credentials` | `true` |
| `Access-Control-Allow-Headers` | `Content-Type, Authorization` |
| `Access-Control-Allow-Methods` | `OPTIONS, GET, POST` |
| `Access-Control-Max-Age` | `3600` |

- The headers go on every response of the GraphQL endpoints and batch endpoints, whatever the method: the `OPTIONS` preflight, `GET`, `POST`, and the `405` responses for other methods and for mutations over `GET`.
- Without an `Origin` header, no CORS header is added.
- The values are fixed. You cannot configure origins, headers or methods.
- `OPTIONS` requests always get status `200` with the body `[]`, also when `handle_cors` is `false`. Then they carry no CORS headers.
- Errors that the controller does not turn into a response get no CORS headers. Examples are an invalid JSON body or a missing `query` (status `400`) and an unknown schema name (status `404`). Symfony renders these, and the browser reports a CORS failure instead of the error.

> [!WARNING]
> The handler accepts every origin: it copies any `Origin` back into `Access-Control-Allow-Origin` and also sends `Access-Control-Allow-Credentials: true`. Any website can then send requests with the visitor's cookies to your API and read the responses. If your API authenticates with session cookies, a malicious page can read the visitor's data and run mutations as that visitor. Do not enable `handle_cors` in production.

## CORS in production

Use [NelmioCorsBundle](https://github.com/nelmio/NelmioCorsBundle) with a list of allowed origins, and keep `handle_cors` at its default `false`:

```yaml
# config/packages/nelmio_cors.yaml
nelmio_cors:
    paths:
        '^/graphql': # match the path of your GraphQL routes
            allow_origin: ['https://blog.example.com']
            allow_methods: ['GET', 'POST']
            allow_headers: ['Content-Type', 'Authorization']
            max_age: 3600
```

Add `allow_credentials: true` only if the browser must send cookies to the API. Each key under `paths` is a regular expression for the request path; see the bundle's documentation for all options.

## Related

- [Query limits](query-limits.md): why mutations need `POST`
- [Schema configuration](../schema/configuration.md): routes and endpoint paths
