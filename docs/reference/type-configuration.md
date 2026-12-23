# Type configuration reference

Every key that a YAML type definition accepts, by type kind. GraphQL SDL and PHP attributes are converted into the same structure. The guides under [Defining the schema](../schema/index.md) explain each key with examples.

Values marked *expression* accept an expression starting with `@=`, see [Expression language](../resolvers/expression-language.md).

## Type entry

```yaml
Post:                     # type name, also the default GraphQL name
    type: object          # required
    inherits: [Timestamped]
    heirs: [Article]
    decorator: false
    class_name: PostType
    config:
        # keys depend on "type", see below
```

| Key | Default | Meaning |
|---|---|---|
| `type` | required | `object`, `interface`, `union`, `enum`, `input-object`, `custom-scalar`, or a Relay type: `relay-connection`, `relay-node`, `relay-mutation-input`, `relay-mutation-payload`. |
| `config` | `{}` | Definition of the type, see the sections below. |
| `inherits` | `[]` | Types whose `config` is merged into this one. |
| `heirs` | `[]` | Types that inherit from this one; a list or a single name. |
| `decorator` | `false` | Use the type only as a source for `inherits`; no GraphQL type is generated. |
| `class_name` | `<Name>Type` | Name of the generated PHP class. The type is also registered under this name without the `Type` suffix, so changing it changes the name other types must use to reference it. Keep the default. |

Type names must match `/^[_a-z][_0-9a-z]*$/i`. Defining the same name twice is an error. Details: [Inheritance](../schema/inheritance.md).

All kinds accept `config.name` (GraphQL name, defaults to the type key) and `config.description`.

## object

| Key | Meaning |
|---|---|
| `fields` | Required, at least one. See [Output fields](#output-fields). |
| `interfaces` | Interfaces the type implements. |
| `isTypeOf` | *Expression* that tells whether a value belongs to this type. Variables: `value`, `context`, `info`. |
| `resolveField` | Resolver for every field of the type that has no `resolve`. Same forms as a field's `resolve`. |
| `fieldsDefaultAccess` | `access` for every field that has none. |
| `fieldsDefaultPublic` | `public` for every field that has none. |
| `builders` | Fields builders: list of `{builder, builderConfig}`. See [Builders](../resolvers/builders.md). |
| `validation` | Class-level validation: `link` or `constraints`. See [Validation](../validation.md). |

Details: [Object types](../schema/types/object.md).

## interface

| Key | Meaning |
|---|---|
| `fields` | Required, at least one. See [Output fields](#output-fields). |
| `resolveType` | *Expression* returning the object type for a value. Variables: `value`, `context`, `info`. |
| `interfaces` | Interfaces this interface implements. |

Details: [Interfaces](../schema/types/interface.md).

## Output fields

Fields of `object` and `interface` types. The short form `title: String!` is the same as `title: {type: String!}`.

| Key | Meaning |
|---|---|
| `type` | GraphQL type, for example `Post`, `[Tag!]!`. |
| `args` | Arguments, see [Arguments](#arguments). |
| `resolve` | *Expression*, an array callable, or a constant value. |
| `description` | Field description. |
| `deprecationReason` | Marks the field as deprecated. |
| `access` | *Expression* or boolean. See [Access control](../security/access-control.md). |
| `public` | *Expression* or boolean that hides the field. See [Access control](../security/access-control.md). |
| `complexity` | *Expression* returning the field's complexity. See [Query limits](../security/query-limits.md). |
| `validation` | Validation rules for the field. See [Validation](../validation.md). |
| `validationGroups` | Validation groups to use. |
| `builder`, `builderConfig` | Field builder and its options. See [Builders](../resolvers/builders.md). |
| `argsBuilder` | Args builder: a name, or `{builder, config}`. |

## Arguments

The short form `id: ID!` is the same as `id: {type: ID!}`.

| Key | Meaning |
|---|---|
| `type` | Required. GraphQL input type. |
| `description` | Argument description. |
| `defaultValue` | Value used when the client omits the argument. |
| `validation` | Validation rules: `link`, `constraints`, `cascade`. See [Validation](../validation.md). |

Arguments have no `deprecationReason` key.

## union

| Key | Meaning |
|---|---|
| `types` | Required, at least one. Member object types. |
| `resolveType` | *Expression* returning the object type for a value. Variables: `value`, `context`, `info`. |

Details: [Unions](../schema/types/union.md).

## enum

| Key | Meaning |
|---|---|
| `values` | Map of `NAME` to a value, or to `{value, description, deprecationReason}`. `value` defaults to the name. |
| `enumClass` | A PHP enum class whose cases become the values. |

Details: [Enums](../schema/types/enum.md).

## input-object

| Key | Meaning |
|---|---|
| `fields` | Required, at least one. Each field: `type` (required), `description`, `defaultValue`, `deprecationReason`, `public`, `validation`. Short form `title: String!` works too. |
| `validation` | Class-level validation: `link` or `constraints`. |

Details: [Input objects](../schema/types/input-object.md).

## custom-scalar

| Key | Meaning |
|---|---|
| `serialize` | Static callable that turns a PHP value into a response value. |
| `parseValue` | Static callable that turns a variable value into a PHP value. |
| `parseLiteral` | Static callable that turns a literal in the query into a PHP value. |
| `scalarType` | *Expression* returning a `GraphQL\Type\Definition\ScalarType` instance; replaces the three callables. |

Details: [Scalars](../schema/types/scalars.md).

## Relay types

| `type` | Keys | Details |
|---|---|---|
| `relay-connection` | `nodeType`, `resolveNode`, `resolveCursor`, `edgeFields`, `connectionFields` | [Connections](../relay/connections.md) |
| `relay-node` | `resolveType` | [Node](../relay/node.md) |
| `relay-mutation-input` | `fields` | [Relay mutations](../relay/mutations.md) |
| `relay-mutation-payload` | `fields` | [Relay mutations](../relay/mutations.md) |
