# Service tags and autoconfiguration

The bundle finds your resolvers, types and extensions through service tags. With Symfony's default `autoconfigure: true`, most tags are added for you.

## Tags

| Tag | Attributes | Purpose |
|---|---|---|
| `overblog_graphql.query` | `alias` (optional), `method` (optional) | Register a service method callable with `query()`. Without `method`, every public method is registered. |
| `overblog_graphql.mutation` | `alias` (optional), `method` (optional) | Register a service method callable with `mutation()`. Without `method`, every public method is registered. |
| `overblog_graphql.type` | `alias` (optional) | Register a `GraphQL\Type\Definition\Type` instance as a type. |
| `overblog_graphql.resolver_map` | `schema` (required), `priority` (default `0`) | Register a resolver map for a schema. See [GraphQL schema language](../schema/schema-language.md). |
| `overblog_graphql.service` | `alias` (required), `public` (default `true`) | Make a service available as a variable in expressions. With `public: false` it is only available to the bundle's generated code, not as a variable. |
| `overblog_graphql.expression_function` | none | Add a custom expression function. See [Expression language](../resolvers/expression-language.md). |
| `overblog_graphql.definition_config_processor` | `priority` (optional) | Change the configuration of types at runtime, before a type is created. |

### Names under which resolvers are registered

For a service `App\GraphQL\Resolver\PostResolver`:

| Tag attributes | Name to use in `query()` |
|---|---|
| none (and autoconfiguration) | `App\GraphQL\Resolver\PostResolver::findById` for each public method, plus `App\GraphQL\Resolver\PostResolver` for `__invoke` |
| `method: findById` | `App\GraphQL\Resolver\PostResolver::findById` |
| `method: findById, alias: post_by_id` | `post_by_id` as well |

Implementing `AliasedInterface` adds the `alias` attributes for you. See [Resolvers](../resolvers/index.md).

## Autoconfiguration

| Your class implements or extends | Tag added |
|---|---|
| `Overblog\GraphQLBundle\Definition\Resolver\QueryInterface` | `overblog_graphql.query` |
| `Overblog\GraphQLBundle\Definition\Resolver\MutationInterface` | `overblog_graphql.mutation` |
| `GraphQL\Type\Definition\Type` | `overblog_graphql.type` |

`Overblog\GraphQLBundle\Definition\Resolver\AliasedInterface` is not autoconfigured by itself. The bundle reads `getAliases()` from services that already carry one of the three tags above.

Resolver maps, expression functions and config processors are not autoconfigured. Tag them in `config/services.yaml`:

```yaml
# config/services.yaml
services:
    App\GraphQL\Resolver\BlogResolverMap:
        tags:
            - { name: overblog_graphql.resolver_map, schema: default }

    App\GraphQL\ExpressionFunction\IsDraft:
        tags:
            - { name: overblog_graphql.expression_function }
```

## Public service ids

These aliases are public and can be fetched from the container or used with `service()` in expressions.

| Service id | Class |
|---|---|
| `overblog_graphql.request_executor` | `Overblog\GraphQLBundle\Request\Executor` |
| `overblog_graphql.request_parser` | `Overblog\GraphQLBundle\Request\Parser` |
| `overblog_graphql.request_batch_parser` | `Overblog\GraphQLBundle\Request\BatchParser` |
| `overblog_graphql.type_resolver` | `Overblog\GraphQLBundle\Resolver\TypeResolver` |
| `overblog_graphql.query_resolver` | `Overblog\GraphQLBundle\Resolver\QueryResolver` |
| `overblog_graphql.mutation_resolver` | `Overblog\GraphQLBundle\Resolver\MutationResolver` |
| `overblog_graphql.access_resolver` | `Overblog\GraphQLBundle\Resolver\AccessResolver` |
| `overblog_graphql.interface_type_resolver` | `Overblog\GraphQLBundle\Resolver\InterfaceTypeResolver` |
| `overblog_graphql.arguments_transformer` | `Overblog\GraphQLBundle\Transformer\ArgumentsTransformer` |
| `overblog_graphql.cache_compiler` | `Overblog\GraphQLBundle\Generator\TypeGenerator` |
| `overblog_graphql.react.promise_adapter` | `Overblog\GraphQLBundle\Executor\Promise\Adapter\ReactPromiseAdapter` |

The options under `overblog_graphql.services` add the aliases `overblog_graphql.executor`, `overblog_graphql.promise_adapter`, `overblog_graphql.expression_language` and, when set, `overblog_graphql.cache_expression_language_parser`. `overblog_graphql.default_field_resolver` points to the service set in `definitions.default_field_resolver`.

## Variables registered by the bundle

The bundle tags some of its own services with `overblog_graphql.service`. They are available in every expression:

| Variable | Service |
|---|---|
| `typeResolver` | `Overblog\GraphQLBundle\Resolver\TypeResolver` |
| `queryResolver` | `Overblog\GraphQLBundle\Resolver\QueryResolver` |
| `mutationResolver` | `Overblog\GraphQLBundle\Resolver\MutationResolver` |
| `argumentFactory` | `Overblog\GraphQLBundle\Definition\ArgumentFactory` |
