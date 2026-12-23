# Defining the schema

A schema is a set of types plus root types that serve as entry points. The bundle reads type definitions from the directories you configure, compiles each type into a PHP class, and builds each schema from the root types named in `definitions.schema` (see [Schema configuration](configuration.md)).

## Three formats

You can write types in YAML, in the GraphQL schema definition language (SDL), or as PHP attributes on your classes. Here is the same `Post` type in each format.

YAML:

```yaml
# config/graphql/types/Post.types.yaml
Post:
    type: object
    config:
        fields:
            id: ID!
            title: String!
            body: String
            author: Author!
```

SDL:

```graphql
# config/graphql/types/Post.types.graphql
type Post {
  id: ID!
  title: String!
  body: String
  author: Author!
}
```

PHP attributes:

```php
// src/Entity/Post.php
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

    #[GQL\Field]
    private Author $author;

    // getters omitted
}
```

The formats differ in what they can express:

| | YAML | GraphQL SDL | PHP attributes |
| --- | --- | --- | --- |
| Mapping `type` | `yaml` | `graphql` | `attribute` |
| Resolvers | `resolve` expressions on fields | A resolver map service | Generated from methods and providers |
| Access control, `public`, complexity | Yes | No | Yes |
| Validation rules | Yes | No | Symfony constraints on input classes |
| Builders, Relay helpers | Yes | No | Yes |
| Inheritance | `inherits`, `heirs`, `decorator` | No | Fields of parent classes |
| Field types | Written out | Written out | Guessed from PHP types where possible |

Choose by how you work:

- YAML supports every option of the bundle. The reference pages and most examples in this documentation use it.
- SDL fits a schema-first workflow with standard GraphQL syntax. The bundle reads types, fields, arguments, default values, descriptions and `@deprecated` from it; resolvers come from a resolver map. See [GraphQL schema language](schema-language.md).
- Attributes keep the schema next to the PHP classes it describes. See [Attributes](attributes.md).

## Mappings

`definitions.mappings.types` lists the directories that hold type definitions. Each entry accepts these keys:

| Key | Default | Description |
| --- | --- | --- |
| `type` | none | One format: `yaml` (or `yml`), `graphql`, `annotation` or `attribute`. |
| `types` | none | A list of formats, for example `[yaml, graphql]`. Use `type` or `types`, not both. `yml` is only accepted in `type`. |
| `dir` | none | The directory to read. Subdirectories are read too. |
| `suffix` | `.types` | The part of the file name between the base name and the extension. `~` means no suffix. |

A typical configuration reads YAML files and attribute classes:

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
                  dir: '%kernel.project_dir%/src/GraphQL'
                  suffix: ~
```

Each format matches these files, where `<suffix>` is the configured suffix:

| Format | Files |
| --- | --- |
| `yaml` | `*<suffix>.yaml`, `*<suffix>.yml` |
| `graphql` | `*<suffix>.graphql`, `*<suffix>.graphqls` |
| `annotation`, `attribute` | `*<suffix>.php` |

> [!WARNING]
> Attribute and annotation mappings need `suffix: ~`. The bundle derives the class name from the file name. With the default suffix it reads only files such as `Post.types.php`, looks for a class named `Post.types`, finds none, and skips the file without an error.

A `dir` that does not exist is skipped without an error. A file matched by two entries is read once.

### Format detection

If an entry has neither `type` nor `types`, the bundle tries `yaml`, `graphql`, `annotation` and `attribute`, in this order. It uses the first format that matches at least one file and ignores the files of the other formats in that directory. Because `annotation` comes before `attribute`, a directory of PHP classes is read as Doctrine annotations, which needs `doctrine/annotations`. Set `type: attribute` for attribute classes.

## Auto-discovery

`definitions.mappings.auto_discover` adds directories without a `types` entry:

| Key | Reads |
| --- | --- |
| `bundles` | `Resources/config/graphql` in every registered bundle other than this one. Any file name, format detected as above. |
| `root_dir` | `config/graphql` below the `kernel.root_dir` parameter. |
| `built_in` | The types shipped with this bundle: the `PageInfo` type that Relay connections use. |

The defaults depend on the rest of your configuration:

| Configuration | `bundles` | `root_dir` | `built_in` |
| --- | --- | --- | --- |
| No `mappings` key | on | on | on |
| `mappings` without `auto_discover` | off | off | on |
| `auto_discover: true` or `auto_discover: ~` | on | on | on |
| `auto_discover: false` | off | off | on |
| Map form, for example `auto_discover: { bundles: true }` | as set, else off | as set, else off | as set, else on |

`auto_discover: false` keeps the built-in types. To remove them, set `auto_discover: { built_in: false }`.

> [!WARNING]
> `root_dir` has no effect on the supported Symfony versions. It reads the `kernel.root_dir` parameter, which Symfony 5.0 removed. Add a `types` entry with `%kernel.project_dir%` instead. A path that contains `%kernel.root_dir%` stops the container build, because the parameter does not exist.

## Mixing formats

All entries feed one set of types. A YAML type can use a type defined with attributes or SDL by its name, and one schema can contain types from every format.

Each type name must be unique across all files and formats. A second definition of `Post` stops the container build:

```text
Types ("Post") cannot be overwritten. See inheritance doc section for more details.
```

Two attribute classes with the same type name fail earlier: the error `Failed to parse GraphQL metadata from file "..."` wraps `The GraphQL type "Post" has already been registered in class "..."`. To build a type from another one, use [inheritance](inheritance.md).

## Type names and generated classes

The key of a type entry, such as `Post`, is the name the bundle knows the type by. Fields, `definitions.schema` and `inherits` refer to the type with this key. The GraphQL name is the same unless `config.name` sets another one. Names may contain ASCII letters, digits and underscores and must not start with a digit; any other name fails with `Invalid type name`.

`config.name` lets two types in different schemas share a GraphQL name. For example, the keys `PublicAuthor` and `AdminAuthor` can both use the GraphQL name `Author`, each in its own schema. References in the configuration still use the keys.

The bundle compiles each type into a PHP class named `<Key>Type`, for example `PostType`, in the namespace set by `definitions.class_namespace` (default `Overblog\GraphQLBundle\__DEFINITIONS__`). The top-level key `class_name`, next to `type`, changes the class name. The bundle registers each generated type under its class name without the `Type` suffix, so `class_name` also changes the name other types and the schema use to refer to the type. Leave it at the default. [Compilation and cache](../operations/compilation-and-cache.md) explains where the classes are written.

## Types written in PHP

A class that extends `GraphQL\Type\Definition\Type` and is registered as a service also becomes a type. With autoconfiguration, such a service gets the `overblog_graphql.type` tag. The bundle finds the type by its service ID; implement `AliasedInterface` to add the GraphQL name as an alias, so that other types can refer to it:

```php
// src/GraphQL/Type/TagType.php
namespace App\GraphQL\Type;

use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use Overblog\GraphQLBundle\Definition\Resolver\AliasedInterface;

final class TagType extends ObjectType implements AliasedInterface
{
    public function __construct()
    {
        parent::__construct([
            'name' => 'Tag',
            'fields' => [
                'name' => Type::nonNull(Type::string()),
            ],
        ]);
    }

    public static function getAliases(): array
    {
        return ['Tag'];
    }
}
```

Without autoconfiguration, tag the service yourself: `{ name: overblog_graphql.type, alias: Tag }`.

## Type reference

- [Object types](types/object.md)
- [Interfaces](types/interface.md)
- [Unions](types/union.md)
- [Enums](types/enum.md)
- [Input objects](types/input-object.md)
- [Scalars](types/scalars.md)
- [Inheritance](inheritance.md)
- [GraphQL schema language](schema-language.md)
- [Attributes](attributes.md) and the [attributes reference](attributes-reference.md)
- [Type configuration reference](../reference/type-configuration.md)
