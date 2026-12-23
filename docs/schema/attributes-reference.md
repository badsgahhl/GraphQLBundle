# Attributes reference

Every attribute of the `attribute` mapping, with its targets and parameters. [Attributes](attributes.md) explains how they work together: generated resolvers, type guessing, providers and the hydration of input objects.

All attributes live in the namespace `Overblog\GraphQLBundle\Annotation` and are imported as `GQL`. The examples show only the relevant part of each class.

```php
use Overblog\GraphQLBundle\Annotation as GQL;
```

## Overview

| Attribute | Targets | Defines |
|---|---|---|
| [`Access`](#access-and-ispublic) | class, method, property | access expression of fields |
| [`Arg`](#arg) | method, property (repeatable) | a field argument |
| [`ArgsBuilder`](#argsbuilder-fieldbuilder-fieldsbuilder) | method, property | an args builder of a field |
| [`Deprecated`](#description-and-deprecated) | method, property, class constant | deprecation reason |
| [`Description`](#description-and-deprecated) | class, method, property, class constant | description |
| [`Enum`](#enum) | class | enum type |
| [`EnumValue`](#enumvalue) | none, see warning | enum value details (annotations only) |
| [`Field`](#field) | method, property | a field |
| [`FieldBuilder`](#argsbuilder-fieldbuilder-fieldsbuilder) | method, property | a field built by a field builder |
| [`FieldsBuilder`](#argsbuilder-fieldbuilder-fieldsbuilder) | class (repeatable) | fields of an object type built by a fields builder |
| [`Input`](#input) | class | input object type |
| [`InputField`](#inputfield) | method, property | an input field with a default value |
| [`IsPublic`](#access-and-ispublic) | class, method, property | visibility expression of fields |
| [`Mutation`](#query-and-mutation) | method | a mutation field from a provider |
| [`Provider`](#provider) | class | a service that adds root fields |
| [`Query`](#query-and-mutation) | method | a query field from a provider |
| [`Relay\Connection`](#relayconnection-and-relayedge) | class | Relay connection type |
| [`Relay\Edge`](#relayconnection-and-relayedge) | class | Relay edge type |
| [`Scalar`](#scalar) | class (repeatable) | custom scalar type |
| [`Type`](#type) | class | object type |
| [`TypeInterface`](#typeinterface) | class | interface type |
| [`Union`](#union) | class | union type |

## General rules

- Parameters can be passed by name or by position, in the order of the tables below.
- Attributes on a property or method are read only when the same member also has a field attribute: `#[GQL\Field]`, `#[GQL\InputField]`, `#[GQL\Query]` or `#[GQL\Mutation]`.
- In type and interface classes, `#[GQL\Access]` or `#[GQL\IsPublic]` on a member without a field attribute stops the build. The same goes for `#[GQL\IsPublic]` on an input property without one.
- Methods with a field attribute must be public. Properties can have any visibility.
- PHP accepts `#[GQL\Description]` and `#[GQL\Deprecated]` on parameters, but the bundle does not read them there. Use `description` of `#[GQL\Arg]`.

### Expressions

These parameters take an expression. The bundle adds the `@=` prefix when it is missing:

- `Access` and `IsPublic`;
- `resolve` and `complexity` of `Field`, `Query` and `Mutation`;
- `resolveField` of `Type`;
- `resolveType` of `TypeInterface` and `Union`;
- `scalarType` of `Scalar`.

`isTypeOf` of `Type` gets no prefix. Write `@=` yourself, otherwise the value is not evaluated as an expression. See [Expression language](../resolvers/expression-language.md) for functions and variables.

## Access and IsPublic

`#[GQL\Access]` sets an access expression, `#[GQL\IsPublic]` a visibility expression: fields for which it evaluates to `false` are left out of the schema. See [Access control](../security/access-control.md).

Targets: class, method, property.

| Parameter | Type | Default | Meaning |
|---|---|---|---|
| `value` | `string` | required | Expression. `@=` is added. |

| Placed on | `Access` sets | `IsPublic` sets |
|---|---|---|
| A member with `Field`, `Query` or `Mutation` | `access` of the field | `public` of the field |
| A `#[GQL\Type]` class | `fieldsDefaultAccess` | `fieldsDefaultPublic` |
| A `#[GQL\Provider]` class | `access` of each provider field without its own `Access` | `public` of each provider field without its own `IsPublic` |
| A property of a `#[GQL\Input]` class, with a field attribute | nothing | `public` of the input field |
| Other classes (`TypeInterface`, `Input`, ...) | nothing | nothing |

```php
#[GQL\Type]
#[GQL\Access('isAuthenticated()')]
class Post
{
    #[GQL\Field]
    #[GQL\IsPublic("hasRole('ROLE_EDITOR')")]
    private PostStatus $status = PostStatus::DRAFT;
}
```

## Arg

Declares a field argument.

Targets: method, property. Repeatable.

| Parameter | Type | Default | Meaning |
|---|---|---|---|
| `name` | `string` | required | Argument name. On a method, it must equal a parameter name. |
| `type` | `string` | required | GraphQL type, for example `ID!` or `[String!]`. |
| `description` | `?string` | `null` | Argument description. |
| `defaultValue` | `mixed` | `null` | Default value. `null` means no default. |
| `default` | `mixed` | `null` | Deprecated: triggers a deprecation notice. Use `defaultValue`. |

- On a method, `#[GQL\Arg]` replaces the argument guessed from the parameter with the same name. A `name` that matches no parameter stops the build. Arguments keep the parameter order.
- On a property, `#[GQL\Arg]` adds an argument. Use it together with `resolve`.

```php
#[GQL\Provider]
final class PostProvider
{
    #[GQL\Query]
    #[GQL\Arg(name: 'id', type: 'ID!', description: 'ID of the post.')]
    public function post(string $id): ?Post
    {
        // ...
    }
}
```

## ArgsBuilder, FieldBuilder, FieldsBuilder

Apply a [builder](../resolvers/builders.md) registered under a name.

| Attribute | Targets | Sets |
|---|---|---|
| `ArgsBuilder` | method, property | `argsBuilder: {builder: <name>, config: <config>}` on the field |
| `FieldBuilder` | method, property | `builder: <name>` and `builderConfig: <config>` on the field |
| `FieldsBuilder` | class, repeatable | adds `{builder: <name>, builderConfig: <config>}` to `builders` of the type |

| Parameter | Type | Default | Meaning |
|---|---|---|---|
| `name` | `?string` | `null` | Name of the builder. Set it. |
| `config` | `array` | `[]` | Builder configuration. |

- The first parameter is `name`. There is no `value` parameter.
- `ArgsBuilder` and `FieldBuilder` need a field attribute on the same member. `FieldsBuilder` is read on `#[GQL\Type]` classes only.
- `ArgsBuilder`: `#[GQL\Arg]` arguments win over builder arguments with the same name. A method field receives only the arguments that match its parameters, so use args builders on fields with a `resolve` expression.
- `FieldBuilder`: the field type is not guessed. Keys of the field override the builder output, including the resolver the bundle generates for methods, for properties with another `name` and for properties of root types.
- `FieldsBuilder`: fields declared in the class win over builder fields with the same name.

```php
#[GQL\Type]
class Post
{
    #[GQL\Field]
    #[GQL\FieldBuilder('Relay::GlobalId', ['typeName' => 'Post'])]
    private string $id;
}
```

## Description and Deprecated

`#[GQL\Description]` sets a description, `#[GQL\Deprecated]` a deprecation reason.

| Attribute | Targets | Applies to |
|---|---|---|
| `Description` | class, method, property, class constant (including enum cases) | types, fields, input fields, enum values; not read on `#[GQL\Provider]` classes |
| `Deprecated` | method, property, class constant (including enum cases) | fields, input fields, enum values |

| Parameter | Type | Default | Meaning |
|---|---|---|---|
| `value` | `string` | required | Description text or deprecation reason. |

```php
#[GQL\Type]
#[GQL\Description('A blog post.')]
class Post
{
    #[GQL\Field(name: 'content')]
    #[GQL\Deprecated('Use "body" instead.')]
    public function getContent(): ?string
    {
        return $this->body;
    }
}
```

## Enum

Defines an enum type from a native PHP enum or from a class with constants. See [Enums](types/enum.md).

Targets: class.

| Parameter | Type | Default | Meaning |
|---|---|---|---|
| `name` | `?string` | `null` | GraphQL name. Default: short class name. |

- Native PHP enum: each case becomes a value named after the case. The type gets `enumClass`, so fields return enum cases and arguments receive enum cases.
- Class with constants: each constant becomes a value named after the constant, with the constant value as internal value.
- `#[GQL\Description]` and `#[GQL\Deprecated]` on a case or constant describe that value.

## EnumValue

> [!WARNING]
> `EnumValue` is not a PHP attribute: the class has no `#[Attribute]` declaration. `#[GQL\EnumValue(...)]` fails with "Attempting to use non-attribute class". It works only as a docblock annotation on the enum class, with the `annotation` mapping. With attributes, put `#[GQL\Description]` and `#[GQL\Deprecated]` on the case or constant.

| Parameter | Type | Default | Meaning |
|---|---|---|---|
| `name` | `?string` | `null` | Name of the constant or case to describe. |
| `description` | `?string` | `null` | Description of the value. |
| `deprecationReason` | `?string` | `null` | Deprecation reason of the value. |

## Field

Declares a field of an object or interface type, or an input field of an input object.

Targets: method, property.

| Parameter | Type | Default | Meaning |
|---|---|---|---|
| `name` | `?string` | `null` | Field name. Default: property or method name, unchanged. Ignored on input objects. |
| `type` | `?string` | `null` | GraphQL type. Guessed when missing. |
| `resolve` | `?string` | `null` | Resolver expression. `@=` is added. Default: generated, see [Attributes](attributes.md). |
| `complexity` | `?string` | `null` | Complexity expression. `@=` is added. Ignored on input objects. |

On input objects, only properties are read, and fields with `resolve` are skipped.

```php
#[GQL\Type]
class Post
{
    #[GQL\Field(name: 'comments', type: '[Comment!]!', complexity: '10 + childrenComplexity')]
    public function getComments(): array
    {
        return $this->comments;
    }
}
```

## Input

Defines an input object type. See [Input objects](types/input-object.md).

Targets: class.

| Parameter | Type | Default | Meaning |
|---|---|---|---|
| `name` | `?string` | `null` | GraphQL name. Default: short class name with `Input` appended, unless it already ends with `Input`. |
| `isRelay` | `bool` | `false` | Generate a `relay-mutation-input` type instead of `input-object`. See [Relay mutations](../relay/mutations.md). |

- Fields come from properties with `#[GQL\Field]` or `#[GQL\InputField]`, including properties of parent classes. Methods are ignored.
- The field name is always the property name.
- A property default other than `null` becomes the default value of the field. A `null` default is never written.
- Field types must be input objects, enums or scalars. Another attribute type stops the build.
- A class can carry `#[GQL\Type]` and `#[GQL\Input]` together. It then defines two types, for example `Post` and `PostInput`. Fields with `resolve` exist only in the object type.

## InputField

Declares an input field with an explicit default value. It extends `Field` without `resolve`.

Targets: method, property.

| Parameter | Type | Default | Meaning |
|---|---|---|---|
| `name` | `?string` | `null` | Ignored on input objects. |
| `type` | `?string` | `null` | GraphQL type. Guessed when missing. |
| `complexity` | `?string` | `null` | Ignored on input objects. |
| `defaultValue` | `mixed` | `null` | Default value. It takes precedence over the property default. `null` means no default. |

On a `#[GQL\Type]` class, `#[GQL\InputField]` acts as `#[GQL\Field]`, and `defaultValue` has no effect.

```php
#[GQL\Input]
final class CreatePostInput
{
    #[GQL\InputField(type: '[String!]', defaultValue: [])]
    public ?array $tags = null;
}
```

## Provider

Marks a service whose `#[GQL\Query]` and `#[GQL\Mutation]` methods become fields of other types.

Targets: class.

| Parameter | Type | Default | Meaning |
|---|---|---|---|
| `prefix` | `?string` | `null` | Text put in front of the name of every field of the provider. |
| `targetQueryTypes` | `string\|string[]\|null` | `null` | Default targets of the queries. Default: the query type of the default schema. |
| `targetMutationTypes` | `string\|string[]\|null` | `null` | Default targets of the mutations. Default: the mutation type of the default schema. |

- The class must be a public service whose ID is its fully qualified class name. The generated resolvers fetch it with `service()`.
- Target types must be defined with attributes, root types included. Other types never receive provider fields.
- The default schema is the one named `default`, or else the first one.

A provider for a second schema:

```yaml
# config/packages/graphql.yaml
overblog_graphql:
    definitions:
        schema:
            default:
                query: Query
                mutation: Mutation
            admin:
                query: AdminQuery
                mutation: AdminMutation
```

```php
#[GQL\Provider(prefix: 'admin_', targetQueryTypes: 'AdminQuery', targetMutationTypes: 'AdminMutation')]
#[GQL\Access("hasRole('ROLE_EDITOR')")]
final class AdminPostProvider
{
    #[GQL\Mutation]
    #[GQL\Arg(name: 'id', type: 'ID!')]
    public function publishPost(string $id): Post
    {
        // ...
    }
}
```

This adds `admin_publishPost(id: ID!): Post!` to `AdminMutation`.

## Query and Mutation

Add a field from a method of a `#[GQL\Provider]` class: `#[GQL\Query]` to query types, `#[GQL\Mutation]` to mutation types. Both extend `Field`; outside a provider class they act as `#[GQL\Field]`.

Targets: method.

| Parameter | Type | Default | Meaning |
|---|---|---|---|
| `name` | `?string` | `null` | Field name. Default: method name. |
| `type` | `?string` | `null` | GraphQL type. Guessed from the return type when missing. |
| `resolve` | `?string` | `null` | Resolver expression. `@=` is added. Default: calls the method on the provider service. |
| `complexity` | `?string` | `null` | Complexity expression. `@=` is added. |
| `targetTypes` | `string\|string[]\|null` | `null` | Types that get the field. Default: `targetQueryTypes` or `targetMutationTypes` of the provider, else the root type of the default schema. |

- `Mutation` targets must be mutation types of a schema. `Query` targets can be any attribute object type that is not a mutation type. A wrong target stops the build.
- The field always resolves on the provider service. On a type other than a root type, the method does not receive the parent object.

```php
#[GQL\Provider]
final class PostProvider
{
    #[GQL\Query(targetTypes: ['Query', 'AdminQuery'])]
    #[GQL\Arg(name: 'id', type: 'ID!')]
    public function post(string $id): ?Post
    {
        // ...
    }
}
```

## Relay\Connection and Relay\Edge

Define Relay connection and edge types. See [Connections](../relay/connections.md).

Targets: class.

| Attribute | Parameter | Type | Default | Meaning |
|---|---|---|---|---|
| `Relay\Connection` | `edge` | `?string` | `null` | Name of the edge type. |
| `Relay\Connection` | `node` | `?string` | `null` | Name of the node type. Generates an edge type named after the connection type plus `Edge`, for example `PostConnectionEdge`. |
| `Relay\Edge` | `node` | `string` | required | Name of the node type. |

- `Relay\Connection` needs exactly one of `edge` and `node`. Both or none stop the build.
- A connection class must implement `Overblog\GraphQLBundle\Relay\Connection\ConnectionInterface`, an edge class `Overblog\GraphQLBundle\Relay\Connection\EdgeInterface`. Extending `Output\Connection` or `Output\Edge` in that namespace does that.
- A connection gets `edges: [<Edge>]`, `pageInfo: PageInfo` and `totalCount: Int`; an edge gets `node: <Node>` and `cursor: String!`. Fields declared in the class are added.
- The attributes take no other parameters. The type name is the short class name.

```php
use Overblog\GraphQLBundle\Relay\Connection\Output\Connection;
use Overblog\GraphQLBundle\Relay\Connection\Output\Edge;

#[GQL\Relay\Edge(node: 'Post')]
final class PostEdge extends Edge
{
}

#[GQL\Relay\Connection(edge: 'PostEdge')]
final class PostConnection extends Connection
{
}
```

## Scalar

Defines a custom scalar type. See [Scalars](types/scalars.md) for a complete class.

Targets: class. Repeatable.

| Parameter | Type | Default | Meaning |
|---|---|---|---|
| `name` | `?string` | `null` | GraphQL name. Default: short class name. |
| `scalarType` | `?string` | `null` | Expression that returns a `GraphQL\Type\Definition\ScalarType` to reuse. `@=` is added. |

- Without `scalarType`, the class must have the public static methods `serialize()`, `parseValue()` and `parseLiteral()`.
- Repeat the attribute with different names to define several scalars with one class.

## Type

Defines an object type. See [Object types](types/object.md).

Targets: class.

| Parameter | Type | Default | Meaning |
|---|---|---|---|
| `name` | `?string` | `null` | GraphQL name. Default: short class name. |
| `interfaces` | `string[]` | `[]` | Names of the implemented interfaces. Empty: every `#[GQL\TypeInterface]` class that the class extends or implements. |
| `isRelay` | `bool` | `false` | Generate a `relay-mutation-payload` type instead of `object`. See [Relay mutations](../relay/mutations.md). |
| `resolveField` | `?string` | `null` | Expression that resolves every field of the type. `@=` is added. |
| `isTypeOf` | `?string` | `null` | `isTypeOf` expression. `@=` is not added. |

- `#[GQL\Description]`, `#[GQL\Access]`, `#[GQL\IsPublic]` and `#[GQL\FieldsBuilder]` on the class apply to the type.
- When the name equals the `query`, `mutation` or `subscription` type of a schema, the class is a root type. Its generated resolvers use `service('<class>')`, and it receives provider fields.
- Two classes with the same GraphQL name stop the build with "has already been registered".
- The class attribute is not inherited. Fields of parent classes are.

```php
#[GQL\Type(isTypeOf: "@=isTypeOf('App\\\\Entity\\\\Post')")]
class Post implements NodeInterface
{
    // ...
}
```

In the expression language, a backslash in a string is written `\\`. Inside a PHP string, that makes four backslashes per separator.

## TypeInterface

Defines an interface type from an abstract class or a PHP interface. See [Interfaces](types/interface.md).

Targets: class.

| Parameter | Type | Default | Meaning |
|---|---|---|---|
| `resolveType` | `?string` | `null` | Expression that returns the object type of a value. `@=` is added. This is the first positional parameter. |
| `name` | `?string` | `null` | GraphQL name. Default: short class name. |

- Fields come from `#[GQL\Field]` on the members of the class. Types that extend an abstract interface class inherit them.
- Without `resolveType`, the bundle uses `@=service('overblog_graphql.interface_type_resolver').resolveType('<Name>', value)`. It returns the attribute type whose class the value is an instance of, and fails when no class matches.
- `#[GQL\Access]` and `#[GQL\IsPublic]` on the class are ignored.

## Union

Defines a union type. See [Unions](types/union.md).

Targets: class.

| Parameter | Type | Default | Meaning |
|---|---|---|---|
| `name` | `?string` | `null` | GraphQL name. Default: short class name. |
| `types` | `string[]` | `[]` | Member type names. Empty: every `#[GQL\Type]` class that extends the class or, for a PHP interface, implements it. |
| `resolveType` | `?string` | `null` | Expression that returns the object type or its name. `@=` is added. |

Without `resolveType`, the class needs a public static method `resolveType()`. The bundle calls it with the type resolver service and the value: `@=call('<class>::resolveType', [service('overblog_graphql.type_resolver'), value], true)`. Without either, the build stops.

```php
#[GQL\Union(name: 'SearchResult', resolveType: 'value.getGraphQLTypeName()')]
interface Searchable
{
    public function getGraphQLTypeName(): string;
}
```

With `Post`, `Author` and `Tag` implementing `Searchable`, this defines `union SearchResult = Author | Post | Tag`.
