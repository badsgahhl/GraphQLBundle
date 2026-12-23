# Commands

The bundle adds four console commands.

| Command | Purpose |
|---|---|
| [`graphql:compile`](#graphqlcompile) | Generate the type classes |
| [`graphql:dump-schema`](#graphqldump-schema) | Write the schema to a file |
| [`graphql:validate`](#graphqlvalidate) | Check a schema for errors |
| [`graphql:debug`](#graphqldebug) | List types, queries and mutations |

> [!NOTE]
> The service definitions declare the aliases `graph:dump-schema` and `debug:graphql`, but Symfony does not register them: `debug:graphql` reports "Command not defined". `graph:dump-schema` only works because Symfony accepts `graph` as an abbreviation of `graphql`. Use the full names.

## graphql:compile

Generates the PHP classes for all types and overwrites existing ones. You need it when `auto_compile` is `false`, see [Compilation and cache](compilation-and-cache.md).

```bash
bin/console graphql:compile
```

With `-v` the command also prints a table of every generated class and its file.

## graphql:dump-schema

Writes a schema to a file, for client code generators or to review schema changes.

```bash
# GraphQL SDL
bin/console graphql:dump-schema --format=graphql --file=schema.graphql

# Introspection JSON
bin/console graphql:dump-schema --format=json --file=schema.json
```

| Option | Default | Meaning |
|---|---|---|
| `--file` | `<cache dir>/../../schema.<format>`, `var/schema.json` in a standard Symfony app | Output file. With `--schema`, the default name is `schema.<name>.<format>`. |
| `--schema` | the default schema | Name of the schema to dump. |
| `--format` | `json` | `graphql` (SDL) or `json` (introspection result). |
| `--modern` | | JSON only: write `{"data": {"__schema": ...}}`. |
| `--classic` | | JSON only: write `{"__schema": ...}`. This is also the output without either option. Cannot be combined with `--modern`. |
| `--with-descriptions` | off | JSON only: include descriptions in the introspection result. The SDL format always contains them. |

> [!WARNING]
> The JSON format runs an introspection query. With `security.enable_introspection: false` the query is rejected, yet the command still reports success: the file contains `null`, or the error response with `--modern`. Use `--format=graphql` in that case.

## graphql:validate

Runs graphql-php's schema validation and prints the problems it finds, for example an object type without fields, or a type that implements an interface but lacks one of its fields.

```bash
bin/console graphql:validate
bin/console graphql:validate --schema=admin
```

The command prints `No error` and exits with `0` when the schema is valid, and exits with `1` otherwise. Run it in CI to catch broken type definitions early.

## graphql:debug

Lists the registered types, queries and mutations: one table per category with each solution id and its aliases. Use it to find the name to call in `query('...')` or `mutation('...')`.

```bash
bin/console graphql:debug
bin/console graphql:debug --category=query --category=mutation
```

`--category` accepts `type`, `query` and `mutation` and can be repeated. Without it, all three categories are shown.

## Related

- [Debugging and profiler](debugging-and-profiler.md)
- [Resolvers](../resolvers/index.md)
