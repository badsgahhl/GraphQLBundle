# Type inheritance

In YAML, a type can copy the configuration of other types with `inherits`. Use it to share fields between types instead of repeating them. Inheritance happens when the configuration is loaded; the generated schema only contains the merged result.

The schema language has no equivalent. With attributes, use PHP class inheritance: fields declared on a parent class belong to every `#[GQL\Type]` child class.

## `inherits` and `heirs`

```yaml
# config/graphql/types/Timestamped.types.yaml
Timestamped:
    decorator: true
    config:
        fields:
            createdAt: DateTime!
            updatedAt: DateTime
```

```yaml
# config/graphql/types/Post.types.yaml
Post:
    type: object
    inherits: [Timestamped]
    config:
        interfaces: [Node]
        fields:
            id: ID!
            title: String!

Comment:
    type: object
    inherits: [Timestamped]
    config:
        interfaces: [Node]
        fields:
            id: ID!
            body: String!
```

`Post` and `Comment` now both have `createdAt` and `updatedAt`. `DateTime` is the custom scalar from [Scalars](types/scalars.md).

`heirs` declares the same relation from the parent side. This replaces the two `inherits` lines above:

```yaml
Timestamped:
    decorator: true
    heirs: [Post, Comment]
    config:
        fields:
            createdAt: DateTime!
            updatedAt: DateTime
```

`heirs` also accepts a single name: `heirs: Post`.

## Decorators

A type with `decorator: true` exists only to be inherited. It needs no `type`, and the bundle removes it before building the schema, so no field may reference it.

## Which types can inherit

| Child | Can inherit from |
| --- | --- |
| `object` | `object`, `interface`, decorators |
| any other kind | the same kind, decorators |

Inheriting from an interface copies its fields, but does not make the type implement it. List the interface under `interfaces` as well:

```yaml
Node:
    type: interface
    config:
        resolveType: "@=query('node_type', value)"
        fields:
            id: ID!

Author:
    type: object
    inherits: [Node]
    config:
        interfaces: [Node]
        fields:
            name: String!
```

`Author` gets `id: ID!` from `Node`. The interface `resolveType` is not copied into the object.

## Merge rules

- Only `config` is inherited. `type`, `class_name` and `decorator` stay as declared on each type.
- Parents are merged in the order of `inherits`, each after its own parents; a later parent overrides an earlier one. Inheritance is transitive: if `Post` inherits `Timestamped` and `Timestamped` inherits another decorator, `Post` gets the fields of both.
- The child overrides its parents. Maps such as `fields` are merged key by key (PHP `array_replace_recursive`), so a child can override one option of an inherited field.
- `interfaces` lists are combined: the child keeps the interfaces of all its parents plus its own.
- Other lists are merged by position, not appended: a child list replaces the parent entries at the same index.

## Errors

| Cause | Message |
| --- | --- |
| A parent does not exist | `Type "Timestamped" inherited by "Post" not found.` |
| An heir does not exist | `Type "Post" child of "Timestamped" not found.` |
| A type inherits itself through its parents | `Type circular inheritance detected (Post->Timestamped->Post).` |
| The kinds do not match | `Type "Post" can't inherit "PostStatus" because its type ("enum") is not allowed type (["object","interface"]).` |

Two types with the same name in different files are not merged: loading fails with `Types ("Post") cannot be overwritten.` Use `inherits` instead.
