# OverblogGraphQLBundle documentation

This documentation describes the `master` branch. All examples use a small blog schema with posts, authors, comments and tags.

New to the bundle? Read [Installation](getting-started/installation.md), then [Quick start](getting-started/quick-start.md), then [Defining the schema](schema/index.md) and [Resolvers](resolvers/index.md).

## Getting started

- [Installation](getting-started/installation.md): requirements, Symfony Flex, manual setup, optional packages
- [Quick start](getting-started/quick-start.md): a first schema, resolver and query

## Defining the schema

- [Overview](schema/index.md): YAML, GraphQL SDL or PHP attributes, and how the bundle finds your type files
- [Schema configuration](schema/configuration.md): root types, multiple schemas, endpoints
- Types
  - [Object types](schema/types/object.md)
  - [Interfaces](schema/types/interface.md)
  - [Unions](schema/types/union.md)
  - [Enums](schema/types/enum.md)
  - [Input objects](schema/types/input-object.md)
  - [Scalars](schema/types/scalars.md)
- [Inheritance](schema/inheritance.md): share fields between types
- [GraphQL schema language](schema/schema-language.md): SDL files and resolver maps
- [Attributes](schema/attributes.md): define types with PHP attributes
- [Attributes reference](schema/attributes-reference.md)

## Resolving data

- [Resolvers](resolvers/index.md): resolver services, arguments, the default field resolver
- [Mutations](resolvers/mutations.md)
- [Expression language](resolvers/expression-language.md): functions and variables in `@=` expressions
- [Builders](resolvers/builders.md): reusable fields and arguments
- [Async resolvers and DataLoader](resolvers/async-and-dataloader.md): promises and the N+1 problem
- [Batching](resolvers/batching.md): several queries in one request
- [File uploads](resolvers/file-uploads.md)

## Relay

- [Overview](relay/index.md)
- [Connections](relay/connections.md): cursor-based pagination
- [Node](relay/node.md): the `Node` interface and global IDs
- [Mutations](relay/mutations.md)

## Validation

- [Validation](validation.md): validate arguments and input objects with the Symfony Validator

## Security

- [Access control](security/access-control.md): `access` and `public` on fields
- [Query limits](security/query-limits.md): depth, complexity, introspection, GET requests
- [CORS](security/cors.md)

## Errors and events

- [Errors](errors.md): what clients see, exception mapping, logging
- [Events](events.md): hook into execution

## Operations

- [Compilation and cache](operations/compilation-and-cache.md): generated classes and deployment
- [Long-running workers](operations/long-running-workers.md): FrankenPHP, RoadRunner, Swoole
- [Commands](operations/commands.md)
- [Debugging and profiler](operations/debugging-and-profiler.md)

## Cookbook

Worked examples for common tasks, with the reasons behind them and the mistakes to avoid.

- [Nested resolvers](cookbook/nested-resolvers.md)
- [Access patterns](cookbook/access-patterns.md)
- [Pagination](cookbook/pagination.md)
- [Mutations with validation](cookbook/mutations-with-validation.md)
- [DataLoader](cookbook/dataloader.md)
- [Error handling](cookbook/error-handling.md)
- [Interfaces and unions](cookbook/interfaces-and-unions.md)
- [Attributes or YAML](cookbook/attributes-vs-yaml.md)

## Reference

- [Configuration](reference/configuration.md): all `overblog_graphql` options
- [Type configuration](reference/type-configuration.md): all keys of a type definition
- [Service tags](reference/service-tags.md): tags, autoconfiguration, service ids
- [Upgrade notes](../UPGRADE.md)
