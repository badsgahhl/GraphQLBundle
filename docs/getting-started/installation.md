# Installation

This page lists the requirements, shows the installation with and without Symfony Flex, explains the routes the bundle adds, and lists the optional packages that enable extra features.

## Requirements

| Package | Version |
| --- | --- |
| PHP | 8.1 or later, with `ext-json` |
| Symfony | 5.4, 6.4, 7.x or 8.x |
| `webonyx/graphql-php` | `^15.24` |

Composer also checks a minimum patch release for each Symfony component, for example `symfony/http-kernel` 5.4.50 or 6.4.32.

## Install with Symfony Flex

```bash
composer require overblog/graphql-bundle
```

The recipe for the bundle lives in the `symfony/recipes-contrib` repository. Flex asks before it runs a contrib recipe; answer yes. The recipe makes these changes:

| File | Change |
| --- | --- |
| `config/bundles.php` | Registers `Overblog\GraphQLBundle\OverblogGraphQLBundle` for all environments. |
| `config/packages/graphql.yaml` | Bundle configuration, see below. |
| `config/graphql/types/.gitignore` | An empty file, so that the types directory exists. |
| `config/routes/graphql.yaml` | Imports the routes of the bundle, see [Endpoints](#endpoints). |

The bundle configuration names the root query type and tells the bundle where to find type files:

```yaml
# config/packages/graphql.yaml
overblog_graphql:
    definitions:
        schema:
            query: Query
        mappings:
            types:
                -
                    type: yaml
                    dir: "%kernel.project_dir%/config/graphql/types"
                    suffix: null
```

The bundle reads every `.yaml` and `.yml` file in `config/graphql/types` and its subdirectories as type definitions. `suffix: null` means that file names need no `.types` suffix. The directory starts empty, so requests fail with `Could not find type with alias "Query"` until you define a `Query` type. The [Quick start](quick-start.md) does that.

## Endpoints

The recipe imports one routing file of the bundle:

```yaml
# config/routes/graphql.yaml
overblog_graphql_endpoint:
    resource: "@OverblogGraphQLBundle/Resources/config/routing/graphql.yml"
```

`graphql.yml` imports `single.yaml` with the prefix `/` and `multiple.yaml` with the prefix `/graphql`. You get these routes:

| Route name | Path | Serves |
| --- | --- | --- |
| `overblog_graphql_endpoint` | `/` | The default schema |
| `overblog_graphql_batch_endpoint` | `/batch` | The default schema, batched requests |
| `overblog_graphql_multiple_endpoint` | `/graphql/{schemaName}` | The schema called `schemaName` |
| `overblog_graphql_batch_multiple_endpoint` | `/graphql/{schemaName}/batch` | The schema called `schemaName`, batched requests |

All four routes answer with JSON. They accept `GET` and `POST`, answer `OPTIONS` with status `200`, and return `405` for any other method. Over `GET`, only query operations run; a mutation or subscription sent over `GET` gets a `405` response.

[Schema configuration](../schema/configuration.md) explains which schema is the default one and how to declare named schemas. [Batching](../resolvers/batching.md) describes the batch format.

### Serve the endpoint under /graphql

With the recipe's import, the main endpoint is the root path `/`. To serve it at `/graphql` instead, import the two route files yourself:

```yaml
# config/routes/graphql.yaml
overblog_graphql_single_endpoint:
    resource: "@OverblogGraphQLBundle/Resources/config/routing/single.yaml"
    prefix: /graphql
    trailing_slash_on_root: false

overblog_graphql_multiple_endpoint:
    resource: "@OverblogGraphQLBundle/Resources/config/routing/multiple.yaml"
    prefix: /graphql
```

This gives `/graphql`, `/graphql/batch`, `/graphql/{schemaName}` and `/graphql/{schemaName}/batch`. Without `trailing_slash_on_root: false`, Symfony creates the path `/graphql/` with a trailing slash. Leave out the second import if you have only one schema.

The single endpoint is imported first, so `/graphql/batch` always reaches the batch endpoint of the default schema. With this layout, do not name a schema `batch`.

Keep the route names of the bundle's files. The GraphQL panel of the Symfony profiler needs the route `overblog_graphql_endpoint`: it uses its path to find GraphQL requests.

## Install without Flex

Install the package:

```bash
composer require overblog/graphql-bundle
```

Register the bundle:

```php
// config/bundles.php
return [
    // ...
    Overblog\GraphQLBundle\OverblogGraphQLBundle::class => ['all' => true],
];
```

Then create the files the recipe would create: `config/packages/graphql.yaml` and `config/routes/graphql.yaml` with the content shown above, and the directory `config/graphql/types`.

## Optional packages

The bundle works without these packages. Each one enables a feature.

| Package | Needed for | Without it |
| --- | --- | --- |
| `symfony/yaml` | YAML type files (`type: yaml`) | YAML type files cannot be read. Applications with YAML configuration files already have it. |
| `symfony/validator` | `validation` rules on fields, arguments and input objects, see [Validation](../validation.md) | A field with validation rules fails when it runs: "The 'validator' service is not found." Input objects built from attribute classes are not validated. |
| `symfony/translation` | Translated validation messages (`validators` domain) | Validation messages are not translated. |
| `symfony/security-bundle` | Security expression functions such as `isGranted()`, `hasRole()` and `getUser()`, see [Access control](../security/access-control.md) | These functions throw a `LogicException`. |
| `react/promise` (2.8 or later) | The ReactPHP promise adapter, see [Async and DataLoader](../resolvers/async-and-dataloader.md) | Use the default `SyncPromiseAdapter`. |
| `doctrine/annotations` | Legacy docblock annotations (`type: annotation`), see [Attributes](../schema/attributes.md) | Annotation mappings fail with "you need to install 'doctrine/annotations' first". PHP attributes do not need it. |
| `overblog/graphiql-bundle` | A GraphiQL page for your endpoint | The bundle has no GraphiQL page of its own. |
| `nelmio/cors-bundle` | Configurable CORS headers, see [CORS](../security/cors.md) | Only the bundle's own `security.handle_cors` option is available. |
| `symfony/web-profiler-bundle`, `symfony/twig-bundle` | The GraphQL panel in the Symfony profiler, see [Debugging and profiler](../operations/debugging-and-profiler.md) | No GraphQL panel. The panel needs the `profiler` and `twig` services. |

## Next steps

Follow the [Quick start](quick-start.md) to define a first type and send a query. [Defining the schema](../schema/index.md) explains the type formats and the `mappings` options.
