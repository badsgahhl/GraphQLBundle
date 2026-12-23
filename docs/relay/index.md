# Relay

The bundle can generate the schema parts that the [Relay](https://relay.dev/) client expects. It covers three areas:

- [Connections](connections.md): cursor-based pagination with `edges`, `node`, `cursor` and `pageInfo`, plus PHP helpers that slice your data.
- [Node and global IDs](node.md): the `Node` interface, the `node(id:)` root field and opaque global IDs.
- [Mutations](mutations.md): mutations with a single `input` argument, a payload type and `clientMutationId`.

All of it is optional. A Relay type is a normal object, interface or input type once the bundle has expanded it, so you can mix Relay types with any other types.

The specifications are on relay.dev: [cursor connections](https://relay.dev/graphql/connections.htm) and [object identification](https://relay.dev/graphql/objectidentification.htm).

## Relay type shortcuts

Four values of `type` in a YAML type file are shortcuts. The bundle expands each one into regular types before it builds the schema.

| `type` | Expands to | Read in `config` | Page |
|---|---|---|---|
| `relay-connection` | an object type `<Name>Connection` and an object type `<Name>Edge` | `nodeType`, `resolveNode`, `resolveCursor`, `edgeFields`, `connectionFields` | [Connections](connections.md) |
| `relay-node` | an interface with the single field `id: ID!` | `resolveType` | [Node and global IDs](node.md) |
| `relay-mutation-input` | an input type whose GraphQL name ends in `Input`, plus `clientMutationId: String` | `fields` | [Mutations](mutations.md) |
| `relay-mutation-payload` | an object type whose GraphQL name ends in `Payload`, plus `clientMutationId: String` | `fields` | [Mutations](mutations.md) |

```yaml
# config/graphql/types/PostConnection.types.yaml
PostConnection:
    type: relay-connection
    config:
        nodeType: Post
```

## Relay builders

Builders generate fields or arguments from a short configuration. The general mechanism, and how to write your own builders, is on [Builders](../resolvers/builders.md). The bundle ships these Relay builders:

| Kind | Name | Generates | Page |
|---|---|---|---|
| Field builder (`builder:`) | `Relay::Node` | the `node(id: ID!)` field | [Node and global IDs](node.md) |
| Field builder | `Relay::PluralIdentifyingRoot` | a field that takes a list of identifiers and returns a list of objects | [Node and global IDs](node.md) |
| Field builder | `Relay::GlobalId` | an `id: ID!` field that returns a global ID | [Node and global IDs](node.md) |
| Field builder | `Relay::Mutation` | a mutation field with `input` argument and payload type | [Mutations](mutations.md) |
| Args builder (`argsBuilder:`) | `Relay::Connection` | `after: String`, `first: Int`, `before: String`, `last: Int` | [Connections](connections.md) |
| Args builder | `Relay::ForwardConnection` | `after: String`, `first: Int` | [Connections](connections.md) |
| Args builder | `Relay::BackwardConnection` | `before: String`, `last: Int` | [Connections](connections.md) |
| Fields builder (`config.builders`) | `relay-connection` | `edges`, `pageInfo` and `totalCount` fields | [Connections](connections.md) |
| Fields builder | `relay-edge` | `node` and `cursor` fields | [Connections](connections.md) |

> [!NOTE]
> `relay-connection` is both a type shortcut (`type: relay-connection`) and a fields builder (`builder: relay-connection` under `config.builders`). They generate different fields. See [Connections](connections.md) for the comparison.

With attributes, `#[GQL\Relay\Connection]` and `#[GQL\Relay\Edge]` use the two fields builders, and `isRelay: true` on `#[GQL\Input]` or `#[GQL\Type]` turns the class into a `relay-mutation-input` or `relay-mutation-payload` type. See the [attributes reference](../schema/attributes-reference.md).

## The built-in `PageInfo` type

Every connection has a `pageInfo` field of type `PageInfo`. The bundle defines this type for you:

```graphql
type PageInfo {
  hasNextPage: Boolean!
  hasPreviousPage: Boolean!
  startCursor: String
  endCursor: String
}
```

The type comes from the bundle's own type files, which are loaded while `definitions.mappings.auto_discover.built_in` is `true` (the default). To leave it out, for example because you define your own `PageInfo`, turn it off:

```yaml
# config/packages/graphql.yaml
overblog_graphql:
    definitions:
        mappings:
            auto_discover:
                built_in: false
```

`auto_discover: false` does not turn it off. That shortcut only disables the other discovery options and keeps `built_in: true`. With `built_in: false`, the type `PageInfo` is unknown (`Could not find type with alias "PageInfo"`) until you define your own.

## Next steps

- [Connections](connections.md)
- [Node and global IDs](node.md)
- [Mutations](mutations.md)
