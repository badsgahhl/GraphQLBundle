# OverblogGraphQLBundle

[![Coverage Status](https://coveralls.io/repos/github/overblog/GraphQLBundle/badge.svg?branch=master)](https://coveralls.io/github/overblog/GraphQLBundle?branch=master)
[![Latest Stable Version](https://poser.pugx.org/overblog/graphql-bundle/version)](https://packagist.org/packages/overblog/graphql-bundle)
[![Total Downloads](https://poser.pugx.org/overblog/graphql-bundle/downloads)](https://packagist.org/packages/overblog/graphql-bundle)

A Symfony bundle that serves a [GraphQL](https://graphql.org/) API with [webonyx/graphql-php](https://github.com/webonyx/graphql-php). You define the schema in YAML, GraphQL SDL or PHP attributes; the bundle compiles it into PHP classes and exposes it over HTTP.

- Schema definitions in YAML, GraphQL SDL or PHP attributes, freely mixed
- Resolvers as Symfony services, with the Symfony expression language in type definitions
- [Relay](https://relay.dev/docs/guides/graphql-server-specification/) connections, nodes, global IDs and mutations
- Input validation with the Symfony Validator
- Field access control and visibility, query depth and complexity limits
- Query batching and file uploads
- A Symfony profiler panel and console commands

## Requirements

- PHP 8.1 or higher
- Symfony 5.4, 6.4, 7.x or 8.x
- webonyx/graphql-php 15.24 or higher

## Installation

```bash
composer require overblog/graphql-bundle
```

Symfony Flex registers the bundle and creates a starting configuration. Continue with the [installation guide](docs/getting-started/installation.md) and the [quick start](docs/getting-started/quick-start.md).

## Documentation

Start at the [documentation index](docs/index.md).

This documentation describes the `master` branch. Documentation for older releases is kept in the release branches of this repository, for example `0.14` and `0.13`. Upgrade notes are in [UPGRADE.md](UPGRADE.md).

## Community

- Ask questions in the `#overblog-graphql` channel of the [Symfony Slack](https://symfony.com/slack).
- Join the Telegram group [Overblog GraphQL](https://t.me/overblog_graphql).
- Report bugs and propose changes on GitHub.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md). The bundle is released under the [MIT license](LICENSE).
