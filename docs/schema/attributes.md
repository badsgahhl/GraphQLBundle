# Attributes

You can define GraphQL types with PHP attributes on your classes instead of YAML. The bundle reads the attributes when it builds the container and turns them into the same type configuration that a YAML file produces. This page explains how the attributes work together, using a blog schema. The [attributes reference](attributes-reference.md) lists every attribute with its parameters.

All examples import the attributes like this:

```php
use Overblog\GraphQLBundle\Annotation as GQL;
```

## Setup

Add an `attribute` mapping for each directory that holds attribute classes:

```yaml
# config/packages/graphql.yaml
overblog_graphql:
    definitions:
        schema:
            query: Query
            mutation: Mutation
        mappings:
            types:
                - type: attribute
                  dir: '%kernel.project_dir%/src/Entity'
                  suffix: ~
                - type: attribute
                  dir: '%kernel.project_dir%/src/GraphQL'
                  suffix: ~
```

- The bundle reads every file named `*<suffix>.php` in `dir` and its subdirectories. Set `suffix: ~`. With the default suffix `.types`, it reads only files such as `Post.types.php`, looks for a class named `Post.types`, and skips the file without an error.
- Each file must hold one class named like the file, in the namespace of its `namespace` line. Other files are skipped.
- Every class found is loaded through reflection, so point `dir` only at directories with GraphQL classes.

Attribute mappings mix with `yaml` and `graphql` mappings. All types end up in one set, so an attribute class can refer to a YAML type by name, and the reverse.

### Root types

Root fields usually come from [providers](#root-fields-with-providers). The bundle adds provider fields only to types defined with attributes, so declare the root types as attribute classes too:

```php
// src/GraphQL/RootQuery.php
namespace App\GraphQL;

use Overblog\GraphQLBundle\Annotation as GQL;

#[GQL\Type(name: 'Query')]
final class RootQuery
{
}
```

Declare the mutation type the same way, for example a class `RootMutation` with `#[GQL\Type(name: 'Mutation')]`. A type is a root type when its GraphQL name equals `query`, `mutation` or `subscription` of a schema under `definitions.schema`.

### Public services

Resolvers generated for providers and root types fetch the class with `service('<class name>')`. This function reads the service from the container, so these classes must be public services whose ID is the fully qualified class name:

- every `#[GQL\Provider]` class;
- every root type class that declares fields without a `resolve`.

The default `config/services.yaml` registers the classes under `src/` with their class name as ID, but as private services. Make the providers public:

```yaml
# config/services.yaml
services:
    # ... default configuration

    App\GraphQL\Provider\:
        resource: '../src/GraphQL/Provider/'
        public: true
```

With a private service, the field fails at runtime because the container cannot return it. Other type classes are not services: their generated resolvers work on `value`, the object returned by the parent field.

## Object types

`#[GQL\Type]` turns a class into an object type. `#[GQL\Field]` on a property or on a public method adds a field.

```php
// src/Entity/Post.php
namespace App\Entity;

use DateTimeImmutable;
use Overblog\GraphQLBundle\Annotation as GQL;

#[GQL\Type]
#[GQL\Description('A blog post.')]
class Post
{
    #[GQL\Field(type: 'ID!')]
    private string $id;

    #[GQL\Field]
    private string $title;

    #[GQL\Field]
    private ?string $body = null;

    #[GQL\Field]
    private PostStatus $status = PostStatus::DRAFT;

    #[GQL\Field]
    private Author $author;

    /** @var Tag[] */
    #[GQL\Field]
    private array $tags = [];

    private ?DateTimeImmutable $publishedAt = null;

    #[GQL\Field(name: 'publishedAt')]
    public function getPublishedAtAsString(): ?string
    {
        return $this->publishedAt?->format(DATE_ATOM);
    }

    // constructor and getters (getId(), getTitle(), ...) omitted
}
```

`Author`, `PostStatus` and `Tag` are attribute classes as well. The bundle generates this type:

```graphql
"A blog post."
type Post {
  id: ID!
  title: String!
  body: String
  status: PostStatus!
  author: Author!
  tags: [Tag!]!
  publishedAt: String
}
```

- The type name is the short class name. `name` changes it.
- Properties can have any visibility. Fields declared in parent classes are included, private properties of parents too. Class attributes are not inherited: a subclass needs its own `#[GQL\Type]`.
- `#[GQL\Field]` on a protected or private method stops the build with an error.
- The field name is the property or method name, unchanged. Without `name`, the method above would become a field called `getPublishedAtAsString`.
- Without `type`, the bundle [guesses the type](#type-guessing).

## Generated resolvers

When a field has no `resolve`, the bundle generates one:

| Field on | In | Generated `resolve` |
|---|---|---|
| Property, field name = property name | Object type | none, the default field resolver runs |
| Property with another `name` | Object type | `@=value.<property>` |
| Property | Root type | `@=service('<class>').<property>` |
| Method | Object or interface type | `@=call(value.<method>, arguments({<arg>: "<Type>", ...}, args))` |
| Method | Root type | `@=call(service('<class>').<method>, arguments({...}, args))` |
| `#[GQL\Query]` or `#[GQL\Mutation]` method | Provider | `@=call(service('<provider class>').<method>, arguments({...}, args))` |

`<class>` is the fully qualified class name with doubled backslashes, for example `service('App\\GraphQL\\Provider\\PostProvider')`. The two property forms read the property directly, so it must be public.

For a property field such as `title`, the default field resolver calls `getTitle()`, `isTitle()`, `hasTitle()` or `title()`, then falls back to a public property `title`. Private properties with getters therefore work. The `publishedAt` method field above gets:

```text
@=call(value.getPublishedAtAsString, arguments({}, args))
```

`arguments()` turns the GraphQL arguments into the method parameters, see [Hydration](#hydration).

## Field arguments

The parameters of a field method become GraphQL arguments with the same names:

```php
// src/Entity/Author.php
namespace App\Entity;

use Overblog\GraphQLBundle\Annotation as GQL;
use Overblog\GraphQLBundle\Relay\Connection\ConnectionBuilder;
use Overblog\GraphQLBundle\Relay\Connection\ConnectionInterface;

#[GQL\Type]
class Author
{
    #[GQL\Field(type: 'ID!')]
    private string $id;

    #[GQL\Field]
    private string $name;

    /** @var Post[] */
    private array $posts = [];

    #[GQL\Field(type: 'PostConnection')]
    public function posts(?int $first = null, ?string $after = null): ConnectionInterface
    {
        return (new ConnectionBuilder())->connectionFromArray($this->posts, [
            'first' => $first,
            'after' => $after,
        ]);
    }
}
```

```graphql
type Author {
  id: ID!
  name: String!
  posts(first: Int = null, after: String = null): PostConnection
}
```

The `posts` field resolves with `@=call(value.posts, arguments({first: "Int", after: "String"}, args))`. The method receives the arguments in parameter order.

- Argument types come from parameter type hints only. `@param` tags are not read.
- A parameter with a default value becomes an optional argument with that default.
- `#[GQL\Arg]` sets the type, description or default of an argument yourself. Its `name` must match a parameter; otherwise, the build fails with "does not match any parameter name in the method". You need it for `ID` arguments and for list arguments, which type hints cannot express.

## Root fields with providers

A provider is a service whose methods become root fields: `#[GQL\Query]` adds a field to the query type, `#[GQL\Mutation]` one to the mutation type.

```php
// src/GraphQL/Provider/PostProvider.php
namespace App\GraphQL\Provider;

use App\Entity\Post;
use App\GraphQL\Input\CreatePostInput;
use App\Repository\PostRepository;
use Doctrine\ORM\EntityManagerInterface;
use Overblog\GraphQLBundle\Annotation as GQL;

#[GQL\Provider]
final class PostProvider
{
    public function __construct(
        private PostRepository $posts,
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[GQL\Query]
    #[GQL\Arg(name: 'id', type: 'ID!')]
    public function post(string $id): ?Post
    {
        return $this->posts->find($id);
    }

    #[GQL\Mutation]
    public function createPost(CreatePostInput $input): Post
    {
        $post = new Post($input->title, $input->body);
        $this->entityManager->persist($post);
        $this->entityManager->flush();

        return $post;
    }
}
```

```graphql
type Query {
  post(id: ID!): Post
}

type Mutation {
  createPost(input: CreatePostInput!): Post!
}
```

Without `#[GQL\Arg]`, the `id` argument would be `String!`. The generated resolvers:

```text
@=call(service('App\\GraphQL\\Provider\\PostProvider').post, arguments({id: "ID!"}, args))
@=call(service('App\\GraphQL\\Provider\\PostProvider').createPost, arguments({input: "CreatePostInput!"}, args))
```

Where provider fields go:

- Without a target, queries go to the query type of the default schema and mutations to its mutation type. The default schema is the one named `default`, or else the first one. The short form `schema: { query: ..., mutation: ... }` defines a schema named `default`.
- `targetQueryTypes` and `targetMutationTypes` on `#[GQL\Provider]` set other targets for all methods of the provider, for example the root types of a second schema. `targetTypes` on a method overrides them.
- `prefix` on `#[GQL\Provider]` puts a prefix in front of every field name of the provider.
- Mutations must target mutation types. Queries can target any other attribute object type, for example `#[GQL\Query(targetTypes: 'Author')]`. Such a field still resolves on the provider service: the method does not receive the `Author` object.
- A query that targets a mutation type, or a mutation that targets another type, stops the build.

## Injecting ResolveInfo

A parameter typed `GraphQL\Type\Definition\ResolveInfo` (or a subclass) is not exposed as an argument. The method receives the current `ResolveInfo` in its place:

```php
use GraphQL\Type\Definition\ResolveInfo;

#[GQL\Provider]
final class PostProvider
{
    // ...

    #[GQL\Query]
    #[GQL\Arg(name: 'id', type: 'ID!')]
    public function post(string $id, ResolveInfo $info): ?Post
    {
        // $info->getFieldSelection() tells you which fields the client asked for
        return $this->posts->find($id);
    }
}
```

The generated resolver passes it with a marker: `arguments({id: "ID!", info: "#ResolveInfo"}, args)`.

## Type guessing

When `type` is missing on a field, an input field or an argument, the bundle tries three guessers in this order. The first one that succeeds wins.

| Guesser | Reads | Used for |
|---|---|---|
| DocBlock | `@var` of properties, `@return` of methods | fields, input fields |
| Type hint | property types, return types, parameter types | fields, input fields, arguments |
| Doctrine | docblock `@ORM\...` annotations of properties | fields, input fields, see [Doctrine type guesser](#doctrine-type-guesser) |

What the guessers map:

- `int`, `float`, `string` and `bool` become `Int`, `Float`, `String` and `Boolean`. DocBlocks also accept `integer`, `double` and `boolean`.
- A class with a GraphQL attribute becomes its type name. Fields accept object, interface, union, enum and scalar types. Arguments and input fields accept input object, enum and scalar types.
- Lists come from DocBlocks (`Tag[]`, `array<Tag>` and `iterable<Tag>`) and from Doctrine associations. Type hints such as `array` never give a list.

Nullability:

- DocBlock: `?T` and `T|null` are nullable, everything else is non-null. For lists, `Tag[]` gives `[Tag!]!`, `array<Tag>|null` gives `[Tag!]` and `array<Tag|null>|null` gives `[Tag]`.
- Type hint: nullable when the type allows `null` (`?Post`). Parameters with a default value are nullable too: `int $limit = 10` gives `Int` with default `10`.

Not guessed, so set `type` or add `#[GQL\Arg]`:

- `ID`: `string $id` always gives `String!`.
- `array` and `iterable` type hints without a DocBlock list type, `mixed` and `object`.
- Union types other than `T|null`.
- Classes without a GraphQL attribute.

When no guesser succeeds, the build fails and the message lists the reason of each guesser.

## Input objects

`#[GQL\Input]` turns a class into an input object type. Its properties with `#[GQL\Field]` (or `#[GQL\InputField]`) become input fields.

```php
// src/GraphQL/Input/CreatePostInput.php
namespace App\GraphQL\Input;

use Overblog\GraphQLBundle\Annotation as GQL;
use Symfony\Component\Validator\Constraints as Assert;

#[GQL\Input]
final class CreatePostInput
{
    #[GQL\Field]
    #[Assert\NotBlank]
    #[Assert\Length(max: 200)]
    public string $title;

    #[GQL\Field]
    public ?string $body = null;

    /** @var array<string>|null */
    #[GQL\Field]
    public ?array $tags = null;
}
```

```graphql
input CreatePostInput {
  title: String!
  body: String
  tags: [String!]
}
```

The type name is the short class name, with `Input` appended unless it already ends with `Input`. Only properties are read, and the field name is always the property name. The rules for input fields and their default values are listed under `Input` and `InputField` in the [attributes reference](attributes-reference.md).

### Hydration

Every resolver generated for a method calls `arguments()`. It hands each argument to the arguments transformer service:

- An input object defined by an attribute class becomes an instance of that class. The class is created with `new`, so its constructor must not require arguments. Each field is written with the Symfony PropertyAccess component (public property or setter). Nested input objects and lists are converted the same way.
- Fields the client leaves out are set to `null`, unless they have a GraphQL default value. Make the matching properties nullable.
- A native PHP enum argument arrives as the enum case. A class-constant enum arrives as an instance of the class, created the same way, with its `value` property set.
- Other values (scalars, input objects defined in YAML) pass unchanged. YAML input objects arrive as arrays.

`createPost()` above therefore receives a `CreatePostInput` object. You can call `arguments()` in your own expressions too: it returns the values as a list in mapping order, ready for `call()`.

### Validation

When a `validator` service exists, the transformer validates each input object it created against the object's constraints. For list arguments, each element is validated. Scalars and enums are not validated. Nested input objects are validated only when the validator cascades into them, for example with `#[Assert\Valid]` on the property.

The transformer checks all arguments first, then fails the field with one error. The error entry gets a `state` key that lists the violations per argument, for example `{"input": [{"path": "title", "message": "...", "code": "..."}]}`. See [Validation](../validation.md) for the YAML-based validation of the bundle.

## Enums, interfaces and unions

`#[GQL\Enum]` on a native PHP enum defines an enum type whose values are the case names. Fields of that type return enum cases, and arguments receive enum cases. `#[GQL\Description]` and `#[GQL\Deprecated]` on a case describe that value. `#[GQL\EnumValue]` does not work as a PHP attribute. See [Enums](types/enum.md).

`#[GQL\TypeInterface]` turns an abstract class or a PHP interface into a GraphQL interface. Its fields come from `#[GQL\Field]` on its members:

```php
// src/Entity/NodeInterface.php
namespace App\Entity;

use Overblog\GraphQLBundle\Annotation as GQL;

#[GQL\TypeInterface(name: 'Node')]
interface NodeInterface
{
    #[GQL\Field(name: 'id', type: 'ID!')]
    public function getId(): string;
}
```

A `#[GQL\Type]` class without `interfaces` implements every attribute interface it extends or implements, so `class Post implements NodeInterface` gives `type Post implements Node`. Without `resolveType`, the interface resolves a value to the attribute type whose class the value is an instance of. See [Interfaces](types/interface.md).

`#[GQL\Union]` needs a `resolveType` expression or a public static `resolveType()` method on the class. Without `types`, the union contains every `#[GQL\Type]` class that extends the union class or implements it. See [Unions](types/union.md).

## Relay connections

`#[GQL\Relay\Connection]` and `#[GQL\Relay\Edge]` build connection and edge types with the Relay fields builders:

```php
// src/GraphQL/Relay/PostConnection.php
namespace App\GraphQL\Relay;

use Overblog\GraphQLBundle\Annotation as GQL;
use Overblog\GraphQLBundle\Relay\Connection\Output\Connection;

#[GQL\Relay\Connection(node: 'Post')]
final class PostConnection extends Connection
{
}
```

This defines `PostConnection` with the fields `edges: [PostConnectionEdge]`, `pageInfo: PageInfo` and `totalCount: Int`, and the edge type `PostConnectionEdge` with `node: Post` and `cursor: String!`. See [Connections](../relay/connections.md) for pagination.

## Builders

Builder attributes apply field, fields and args builders. Their first parameter is the builder name, followed by its configuration:

```php
// src/GraphQL/RootQuery.php
namespace App\GraphQL;

use Overblog\GraphQLBundle\Annotation as GQL;

#[GQL\Type(name: 'Query')]
final class RootQuery
{
    #[GQL\Field(type: 'PostConnection', resolve: "query('post_list', args)")]
    #[GQL\Arg(name: 'status', type: 'PostStatus')]
    #[GQL\ArgsBuilder('Relay::ForwardConnection')]
    public $posts;
}
```

The field gets `first` and `after` from the builder and `status` from `#[GQL\Arg]`. A method only receives the arguments that match its parameters, so use args builders on fields with a `resolve` expression. See [Builders](../resolvers/builders.md).

## Access and visibility

`#[GQL\Access]` and `#[GQL\IsPublic]` take an expression; `@=` is optional. Next to a field attribute they set `access` and `public` of that field. On a `#[GQL\Type]` class they set `fieldsDefaultAccess` and `fieldsDefaultPublic`. On a `#[GQL\Provider]` class they apply to every field of the provider that has no attribute of its own:

```php
#[GQL\Provider]
#[GQL\Access('isAuthenticated()')]
final class PostProvider
{
    #[GQL\Mutation]
    #[GQL\Access("hasRole('ROLE_EDITOR')")]
    public function createPost(CreatePostInput $input): Post
    {
        // ...
    }
}
```

The reference lists all placements. See [Access control](../security/access-control.md) for how the expressions are evaluated.

## Doctrine type guesser

The third guesser reads Doctrine ORM mapping annotations of properties:

| Docblock annotation | GraphQL type |
|---|---|
| `@ORM\Column(type="integer")`, also `smallint`, `bigint` | `Int!` |
| `@ORM\Column(type="string")`, also `text` or no `type` | `String!` |
| `@ORM\Column(type="boolean")`, also `bool` | `Boolean!` |
| `@ORM\Column(type="float")`, also `decimal` | `Float!` |
| `@ORM\Column(..., nullable=true)` | the same type without `!` |
| `@ORM\ManyToOne`, `@ORM\OneToOne` | `Target!`, or `Target` with `@ORM\JoinColumn(nullable=true)` |
| `@ORM\OneToMany`, `@ORM\ManyToMany` | `[Target]!` |

The target entity must be a `#[GQL\Type]` class. A `targetEntity` without namespace is resolved against the namespace of the class. `doctrine.types_mapping` maps further column types, or overrides the built-in ones:

```yaml
# config/packages/graphql.yaml
overblog_graphql:
    doctrine:
        types_mapping:
            text[]: '[String]'
            datetime_immutable: String
```

> [!WARNING]
> The Doctrine guesser reads docblock annotations through `doctrine/annotations`. It ignores `#[ORM\...]` attributes. It only runs when the class `Doctrine\ORM\Version` exists, and doctrine/orm 3 removed that class, so on doctrine/orm 3 it never runs. When it runs without `doctrine/annotations` installed, the build fails. If your entities use `#[ORM\...]` attributes, rely on PHP type hints or set `type`.

## Doctrine annotations (legacy)

The `annotation` mapping type reads the same metadata from Doctrine docblock annotations, for example `@GQL\Type` and `@GQL\Field(type="ID!")`. The annotation classes and parameters are the same as for attributes. Prefer attributes for new code.

```yaml
# config/packages/graphql.yaml
overblog_graphql:
    definitions:
        mappings:
            types:
                - type: annotation
                  dir: '%kernel.project_dir%/src/Entity'
                  suffix: ~
```

- The mapping needs `doctrine/annotations` and `symfony/cache`; FrameworkBundle already requires `symfony/cache`. Without `doctrine/annotations`, the build fails with "Failed to parse GraphQL metadata from file", caused by "In order to use annotations, you need to install 'doctrine/annotations' first".
- Parsed docblocks are cached in APCu when it is enabled, otherwise in PHP files in the system temporary directory. The location cannot be configured.
- `@GQL\EnumValue(name="PUBLISHED", description="...", deprecationReason="...")` on the enum class works only here. Annotations on class constants and enum cases are not read.
- Each mapping reads only its own syntax. To migrate, add attributes next to the annotations, then switch the mapping from `annotation` to `attribute`.
