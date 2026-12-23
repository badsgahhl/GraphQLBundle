# Configuration reference

All options of the `overblog_graphql` key with their defaults. Run `bin/console config:dump-reference overblog_graphql` to print the same tree for your installed version.

```yaml
# config/packages/graphql.yaml
overblog_graphql:
    batching_method: relay                # relay or apollo: response format of batch endpoints
    definitions:
        argument_class: Overblog\GraphQLBundle\Definition\Argument
        default_field_resolver: Overblog\GraphQLBundle\Resolver\FieldResolver
        class_namespace: Overblog\GraphQLBundle\__DEFINITIONS__
        cache_dir: null
        cache_dir_permissions: null
        use_classloader_listener: true
        auto_compile: true
        show_debug_info: false
        config_validation: '%kernel.debug%'
        schema:
            # one entry per schema; a flat query/mutation pair is stored as "default"
            default:
                query: null
                mutation: null
                subscription: null
                resettable: false
                types: []
        mappings:
            auto_discover:
                bundles: false
                root_dir: false
                built_in: true
            types:
                - types: []                   # yaml, graphql, annotation, attribute; or "type: yaml"; empty: detected
                  dir: null
                  suffix: .types
        builders:
            field: []                         # alias: FQCN
            fields: []
            args: []
    errors_handler:
        enabled: true
        internal_error_message: Internal server Error
        rethrow_internal_exceptions: false
        debug: '%kernel.debug%'
        log: true
        logger_service: logger
        map_exceptions_to_parent: false
        exceptions:
            warnings: []
            errors: []
    services:
        executor: Overblog\GraphQLBundle\Executor\Executor
        promise_adapter: GraphQL\Executor\Promise\Adapter\SyncPromiseAdapter
        expression_language: Overblog\GraphQLBundle\ExpressionLanguage\ExpressionLanguage
        cache_expression_language_parser: ~   # no default
    security:
        query_max_depth: 0                    # 0 or false: disabled
        query_max_complexity: 0               # 0 or false: disabled
        enable_introspection: true
        handle_cors: false
    doctrine:
        types_mapping: []
    profiler:
        enabled: '%kernel.debug%'
        query_match: null
```

## batching_method

| Option | Default | Meaning | Details |
|---|---|---|---|
| `batching_method` | `relay` | Response format of the batch endpoints: `relay` wraps each result with the entry's `id`, `apollo` returns the plain list. | [Batching](../resolvers/batching.md) |

## definitions

| Option | Default | Meaning | Details |
|---|---|---|---|
| `argument_class` | `Overblog\GraphQLBundle\Definition\Argument` | Class of the `args` object passed to resolvers. | [Resolvers](../resolvers/index.md) |
| `default_field_resolver` | `Overblog\GraphQLBundle\Resolver\FieldResolver` | Service id of the callable used for fields without `resolve`. | [Resolvers](../resolvers/index.md) |
| `class_namespace` | `Overblog\GraphQLBundle\__DEFINITIONS__` | Namespace of the generated type classes. | [Compilation and cache](../operations/compilation-and-cache.md) |
| `cache_dir` | `null` | Directory of the generated classes; `null` means `%kernel.cache_dir%/overblog/graphql-bundle/__definitions__`. | [Compilation and cache](../operations/compilation-and-cache.md) |
| `cache_dir_permissions` | `null` | Permission mask of the directory; `null` means `0777` for the default directory, `0775` otherwise. | [Compilation and cache](../operations/compilation-and-cache.md) |
| `use_classloader_listener` | `true` | Write a class map and load it on kernel boot. | [Compilation and cache](../operations/compilation-and-cache.md) |
| `auto_compile` | `true` | Generate the classes during cache warmup. | [Compilation and cache](../operations/compilation-and-cache.md) |
| `show_debug_info` | `false` | Add execution time and memory to `extensions.debug`. | [Debugging and profiler](../operations/debugging-and-profiler.md) |
| `config_validation` | `%kernel.debug%` | Validate the schema before executing queries. | [Debugging and profiler](../operations/debugging-and-profiler.md) |
| `schema.<name>.query` | `null` | Name of the query root type. | [Schema configuration](../schema/configuration.md) |
| `schema.<name>.mutation` | `null` | Name of the mutation root type. | [Schema configuration](../schema/configuration.md) |
| `schema.<name>.subscription` | `null` | Name of the subscription root type. | [Schema configuration](../schema/configuration.md) |
| `schema.<name>.resettable` | `false` | Build the schema again after `kernel.reset`. | [Long-running workers](../operations/long-running-workers.md) |
| `schema.<name>.types` | `[]` | Types graphql-php cannot find by walking the schema, for example interface implementations. | [Schema configuration](../schema/configuration.md) |
| `mappings.auto_discover.bundles` | `false` | Load `Resources/config/graphql` of every bundle. | [Defining the schema](../schema/index.md) |
| `mappings.auto_discover.root_dir` | `false` | Has no effect on supported Symfony versions. | [Defining the schema](../schema/index.md) |
| `mappings.auto_discover.built_in` | `true` | Load the bundle's own types, such as the Relay `PageInfo`. | [Defining the schema](../schema/index.md) |
| `mappings.types[].type` / `types` | none | `yaml` (or `yml`), `graphql`, `annotation`, `attribute`. Without it, the first format with matching files in `dir` wins. | [Defining the schema](../schema/index.md) |
| `mappings.types[].dir` | `null` | Directory to scan, including subdirectories. Set it for every mapping. | [Defining the schema](../schema/index.md) |
| `mappings.types[].suffix` | `.types` | File name suffix before the extension; `~` for none. | [Defining the schema](../schema/index.md) |
| `builders.field`, `builders.fields`, `builders.args` | none | Custom builders, `alias: FQCN` or a list of `{alias, class}`. | [Builders](../resolvers/builders.md) |

When the `mappings` key is missing altogether, `bundles`, `root_dir` and `built_in` are all enabled.

## errors_handler

`errors_handler: false` turns the whole section off; `true` or `~` turns it on with the defaults.

| Option | Default | Meaning |
|---|---|---|
| `enabled` | `true` | Mask internal errors, map exceptions, move warnings to `extensions.warnings`, log. |
| `internal_error_message` | `Internal server Error` | Message that replaces the message of internal errors. |
| `rethrow_internal_exceptions` | `false` | Rethrow internal exceptions instead of formatting them. |
| `debug` | `%kernel.debug%` | Add message, file, line and trace of internal errors. |
| `log` | `true` | Log errors with the logger. |
| `logger_service` | `logger` | Logger service id. |
| `map_exceptions_to_parent` | `false` | Match `exceptions` entries with `instanceof` instead of the exact class. |
| `exceptions.errors` | `[]` | Exception classes shown to clients as errors. |
| `exceptions.warnings` | `[]` | Exception classes shown to clients as warnings. |

Details: [Errors](../errors.md).

## services

| Option | Default | Meaning |
|---|---|---|
| `executor` | `Overblog\GraphQLBundle\Executor\Executor` | Service that runs queries. |
| `promise_adapter` | `GraphQL\Executor\Promise\Adapter\SyncPromiseAdapter` | Promise adapter, see [Async resolvers and DataLoader](../resolvers/async-and-dataloader.md). |
| `expression_language` | `Overblog\GraphQLBundle\ExpressionLanguage\ExpressionLanguage` | Expression language service. |
| `cache_expression_language_parser` | none | Cache pool service for parsed expressions, see [Expression language](../resolvers/expression-language.md). |

Each option becomes a service alias `overblog_graphql.<option>`.

## security

| Option | Default | Meaning |
|---|---|---|
| `query_max_depth` | `0` (disabled) | Maximum query depth. `false` also disables it. |
| `query_max_complexity` | `0` (disabled) | Maximum query complexity. `false` also disables it. |
| `enable_introspection` | `true` | Allow introspection queries. |
| `handle_cors` | `false` | Add CORS headers to GraphQL responses. |

Details: [Query limits](../security/query-limits.md), [CORS](../security/cors.md).

## doctrine

| Option | Default | Meaning |
|---|---|---|
| `types_mapping` | `[]` | Doctrine column type to GraphQL type, used when guessing types for attribute mappings. |

Details: [Attributes](../schema/attributes.md).

## profiler

| Option | Default | Meaning |
|---|---|---|
| `enabled` | `%kernel.debug%` | Add the GraphQL panel to the Symfony profiler. |
| `query_match` | `null` | URL part that marks GraphQL requests; `null` uses the path of the `overblog_graphql_endpoint` route. |

Details: [Debugging and profiler](../operations/debugging-and-profiler.md).
