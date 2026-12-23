# Attributes or YAML

Decide where each type is defined, and combine both mappings without surprises.

## Problem

A type can be described in YAML files next to the bundle config, or with PHP attributes on classes. The choice affects where you find the PHP code behind a field, what the bundle infers for you, and which features you can use.

## Pattern

Use attributes when dedicated PHP classes already describe the API: field types are guessed from PHP types, and input classes are filled and validated for you. Use YAML when you want the schema apart from the code, or when you need a YAML-only feature.

| Need | YAML | Attributes |
|---|---|---|
| Schema next to the PHP code | no | yes |
| Types guessed from PHP | no | `string` gives `String!`, `?int` gives `Int`, an attribute-mapped class gives its type |
| Input arguments as PHP objects | no, they are arrays | yes, created and validated with `#[Assert\...]` |
| `validation`, `cascade`, `validationGroups`, injected `validator` or `errors` | yes | no |
| `inherits`, `heirs`, `decorator` | yes | no, PHP class inheritance copies fields instead |
| Relay connection | `relay-connection` type | `#[GQL\Relay\Connection]`, with a different shape |
| Root fields backed by a service | `resolve: "@=query(...)"` | `#[GQL\Provider]` with `#[GQL\Query]` or `#[GQL\Mutation]` |

You can use both. Configure one mapping entry per style. Types reference each other by name across mappings. Bundle setup stays in `config/packages/graphql.yaml` either way.

## Example

```yaml
# config/packages/graphql.yaml
overblog_graphql:
    definitions:
        schema:
            query: Query
            mutation: Mutation
        mappings:
            types:
                - type: yaml
                  dir: '%kernel.project_dir%/config/graphql/types'
                  suffix: .types
                - type: attribute
                  dir: '%kernel.project_dir%/src/Entity'
                  suffix: ~
                - type: attribute
                  dir: '%kernel.project_dir%/src/GraphQL'
                  suffix: ~
```

The YAML entry reads `*.types.yaml` and `*.types.yml`. The attribute entries read every `*.php` file in `src/Entity`, `src/GraphQL` and their subdirectories, one class per file.

The same `Post` type in both styles:

### YAML

```yaml
# config/graphql/types/Post.types.yaml
Post:
    type: object
    config:
        fields:
            id: ID!
            title: String!
            body: String
            tags: '[Tag!]!'
```

### Attributes

```php
namespace App\Entity;

use Overblog\GraphQLBundle\Annotation as GQL;

#[GQL\Type]
class Post
{
    #[GQL\Field(type: 'ID!')]
    private string $id;

    #[GQL\Field]
    private string $title;

    #[GQL\Field]
    private ?string $body = null;

    #[GQL\Field(type: '[Tag!]!')]
    private array $tags = [];

    // constructor and getters omitted
}
```

The values are read through the getters, as with YAML. `title` and `body` are guessed. `id` and `tags` need an explicit type: a PHP `string` is guessed as `String`, never `ID`, and `array` says nothing about the items.

## Pitfalls

- With the default suffix `.types`, an attribute mapping reads only `*.types.php` files, and their class names cannot match the file names. The bundle skips them without an error. Set `suffix: ~` on attribute mappings.
- Each type name may be defined once. `Post` in YAML and as an attribute class stops the container build with `Types ("Post") cannot be overwritten`. Overlapping directories are fine, because each file is read once; the conflict comes from the name.
- Guessing has limits. `array` without a `@var Tag[]` docblock or an explicit `type` stops the build. A class is guessed only if it is mapped with attributes; a type defined in YAML must be named in `type`.
- `#[GQL\Provider]` adds fields only to types mapped with `#[GQL\Type]`. If the `Query` or `Mutation` root is a YAML type, provider fields never appear, and nothing reports it. Keep the root types in the same style as the providers.
- Moving a type to the other style changes behavior, not only syntax. A method field calls the method on `value`, and YAML uses the default resolver instead; an input moved to YAML arrives as an array and loses its `#[Assert\...]` checks; the connection shape changes. Compare the output of `bin/console graphql:dump-schema --format=graphql` before and after the move, and run your tests.

## Related

- [Attributes](../schema/attributes.md)
- [Attributes reference](../schema/attributes-reference.md)
- [Schema configuration](../schema/configuration.md)
- [Type configuration reference](../reference/type-configuration.md)
- [Mutations with validation](mutations-with-validation.md)
- [Pagination](pagination.md)
