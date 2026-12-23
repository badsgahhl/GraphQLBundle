# Schema configuration

`definitions.schema` names the root types of each schema. The types themselves come from the mappings described in [Defining the schema](index.md).

## One schema

Most applications have one schema:

```yaml
# config/packages/graphql.yaml
overblog_graphql:
    definitions:
        schema:
            query: Query
            mutation: Mutation
```

This flat form defines a schema named `default`. The bundle recognizes it when `query` or `mutation` is a string. The named form is equivalent:

```yaml
overblog_graphql:
    definitions:
        schema:
            default:
                query: Query
                mutation: Mutation
```

## Options

Each schema accepts these keys:

| Key | Default | Description |
| --- | --- | --- |
| `query` | `null` | Name of the root query type. Required: without it, building the schema fails. |
| `mutation` | `null` | Name of the root mutation type. |
| `subscription` | `null` | Name of the root subscription type. The bundle adds it to the schema but provides no transport for subscription events. |
| `types` | `[]` | Types to add to the schema although no field refers to them. See [Types not reachable from a field](#types-not-reachable-from-a-field). |
| `resettable` | `false` | Build the schema again after each container reset. See [Resettable schemas](#resettable-schemas). |

The values are type names, as defined by the keys of your type definitions.

## Types not reachable from a field

graphql-php collects the types of a schema from its root types, from every type their fields lead to, and from the `types` list. A type that no field returns directly is missing from that collection. This happens with types that are only reachable through an interface, for example when the `Query` type has a `node(id: ID!): Node` field and nothing returns `Post`, `Author` or `Comment` directly. List such types:

```yaml
overblog_graphql:
    definitions:
        schema:
            query: Query
            types: [Post, Author, Comment]
```

A type missing from the collection does not appear in introspection results or in a dumped schema, and graphql-php does not list it among the implementations of its interfaces. See [Interfaces](types/interface.md) and [Relay nodes](../relay/node.md).

## Resettable schemas

The bundle builds a schema when it is first used. In a long-running worker that serves many requests, a schema and its types are kept across container resets (`kernel.reset`) by default. Their field lists are computed once, including the filtering by `public` expressions. Set `resettable: true` when the schema must be built again for each request, for example when a `public` expression depends on the current user. [Long-running workers](../operations/long-running-workers.md) explains what is kept between requests.

```yaml
overblog_graphql:
    definitions:
        schema:
            default:
                query: Query
                resettable: true
```

## Multiple schemas

Declare several schemas under their names. Every schema can use every type; each schema contains the types reachable from its root types plus its `types` list. In this example, a read-only `public` schema and an `admin` schema share the `Query` type, and only `admin` has mutations:

```yaml
overblog_graphql:
    definitions:
        schema:
            public:
                query: Query
            admin:
                query: Query
                mutation: Mutation
```

With the routes from the Flex recipe (see [Installation](../getting-started/installation.md)), the schemas are served at these paths:

| Schema | Endpoint | Batch endpoint |
| --- | --- | --- |
| The default schema | `/` | `/batch` |
| `public` | `/graphql/public` | `/graphql/public/batch` |
| `admin` | `/graphql/admin` | `/graphql/admin/batch` |

A request to `/graphql/<name>` for an unknown name fails with `404` and the message `Could not find "<name>" schema.`

To give two root types the same GraphQL name in different schemas, define them under different keys and set `config.name`, as described in [Defining the schema](index.md).

### Default schema

The default schema is the schema named `default`. Without a schema of that name, it is the first schema in the configuration; in the example above, `public`. The default schema serves the endpoints `/` and `/batch`.

Attribute providers use the same rule: a `#[GQL\Query]` or `#[GQL\Mutation]` without target types adds its field to the root types of the default schema. See [Attributes](attributes.md).

### Resolver maps

A resolver map belongs to one schema. Its `overblog_graphql.resolver_map` tag needs a `schema` attribute that names an existing schema:

```yaml
# config/services.yaml
services:
    App\GraphQL\AdminResolverMap:
        tags:
            - { name: overblog_graphql.resolver_map, schema: admin }
```

See [GraphQL schema language](schema-language.md).

## Batch endpoints

The batch endpoints run several operations in one HTTP request. `batching_method` (`relay`, the default, or `apollo`) selects the response format; the request format is the same for both. See [Batching](../resolvers/batching.md).

## GraphiQL

The bundle has no GraphiQL page of its own. The separate [OverblogGraphiQLBundle](https://github.com/overblog/GraphiQLBundle) provides one; follow its installation instructions. GraphiQL loads the schema with an introspection query, so keep `security.enable_introspection` at its default `true` in the environments where you use it. See [Query limits](../security/query-limits.md).
