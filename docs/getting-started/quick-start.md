# Quick start

This guide builds a small blog API with two types, `Post` and `Author`, and one query field, `post`. It starts from an application with the bundle installed through Flex (see [Installation](installation.md)) and ends with a first request sent with curl. The last section builds the same schema with PHP attributes.

The examples assume two classes with getters, `App\Entity\Post` (`getId()`, `getTitle()`, `getBody()`, `getAuthor()`) and `App\Entity\Author` (`getId()`, `getName()`), and an `App\Repository\PostRepository` with a `find(string $id): ?Post` method. Doctrine entities and a Doctrine repository fit.

## Check the configuration

The Flex recipe created `config/packages/graphql.yaml`:

```yaml
overblog_graphql:
    definitions:
        schema:
            query: Query
        mappings:
            types:
                -
                    type: yaml
                    dir: "%kernel.project_dir%/config/graphql/types"
                    suffix: null
```

The root query type of the schema is `Query`. The bundle reads every `.yaml` and `.yml` file in `config/graphql/types`. The files in this guide end in `.types.yaml`, so they also match if you later switch to the default `suffix: .types`.

## Define the types

Create one file per type:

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

```yaml
# config/graphql/types/Author.types.yaml
Author:
    type: object
    config:
        fields:
            id: ID!
            name: String!
```

The key at the top of each file (`Post`, `Author`) is the type name. Each entry under `fields` maps a field name to its type; `title: String!` is the short form of `title: { type: String! }`.

These fields have no `resolve` key. The bundle then reads the value from the parent object: for `title`, it calls `getTitle()` on the `Post` (or `isTitle()`, `hasTitle()` or `title()`), then tries a public property `title`. For arrays, it reads the key `title`.

The `Query` type is the entry point. Its `post` field takes an `id` argument and calls a resolver:

```yaml
# config/graphql/types/Query.types.yaml
Query:
    type: object
    config:
        fields:
            post:
                type: Post
                args:
                    id: ID!
                resolve: "@=query('post_by_id', args['id'])"
```

The `@=` prefix marks an [expression](../resolvers/expression-language.md). `args` holds the arguments of the field.

## Write the resolver

```php
// src/GraphQL/Resolver/PostResolver.php
namespace App\GraphQL\Resolver;

use App\Entity\Post;
use App\Repository\PostRepository;
use Overblog\GraphQLBundle\Definition\Resolver\AliasedInterface;
use Overblog\GraphQLBundle\Definition\Resolver\QueryInterface;

final class PostResolver implements QueryInterface, AliasedInterface
{
    public function __construct(private PostRepository $posts)
    {
    }

    public function findById(string $id): ?Post
    {
        return $this->posts->find($id);
    }

    public static function getAliases(): array
    {
        return ['findById' => 'post_by_id'];
    }
}
```

The default `config/services.yaml` of a Symfony application registers every class in `src/` with autowiring and autoconfiguration. No further service configuration is needed:

- Autoconfiguration tags every service that implements `QueryInterface` as a query resolver.
- `getAliases()` maps the method `findById` to the alias `post_by_id`.
- In the expression `query('post_by_id', args['id'])`, `query()` looks up the alias and calls `findById()` with the remaining arguments, in order.

[Resolvers](../resolvers/index.md) covers other ways to register resolvers.

## Send a query

Start the application, for example with the PHP built-in web server:

```bash
php -S 127.0.0.1:8000 -t public
```

The recipe serves the endpoint at `/`. Send the query as JSON in a `POST` request:

```bash
curl http://127.0.0.1:8000/ \
    -H 'Content-Type: application/json' \
    -d '{"query": "query ($id: ID!) { post(id: $id) { title author { name } } }", "variables": {"id": "1"}}'
```

The response contains the requested fields under `data` (formatted here; curl prints one line):

```json
{
    "data": {
        "post": {
            "title": "Hello GraphQL",
            "author": {
                "name": "Ada"
            }
        }
    }
}
```

If no post has the ID, `findById()` returns `null` and so does `post`.

## Same schema with attributes

You can define the same schema with PHP attributes on your classes instead of YAML files. Point the mappings to the directories that hold the classes:

```yaml
# config/packages/graphql.yaml
overblog_graphql:
    definitions:
        schema:
            query: Query
        mappings:
            types:
                - type: attribute
                  dir: '%kernel.project_dir%/src/Entity'
                  suffix: ~
                - type: attribute
                  dir: '%kernel.project_dir%/src/GraphQL'
                  suffix: ~
```

`suffix: ~` is needed. With the default suffix `.types`, the bundle looks only for files named `*.types.php` and skips your classes. This configuration no longer reads `config/graphql/types`. If you keep both, define each type only once: a type name defined twice stops the container build.

Mark the entities as types and their properties as fields:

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

    // getters and Doctrine mapping omitted
}
```

```php
// src/Entity/Author.php
namespace App\Entity;

use Overblog\GraphQLBundle\Annotation as GQL;

#[GQL\Type]
class Author
{
    #[GQL\Field(type: 'ID!')]
    private string $id;

    #[GQL\Field]
    private string $name;

    // getters and Doctrine mapping omitted
}
```

`#[GQL\Type]` turns the class into an object type named after the class. The bundle guesses the GraphQL type of each field from the PHP type: `string` gives `String!`, `?string` gives `String`, and `Author` gives `Author!` because `Author` is a `#[GQL\Type]` class too. PHP has no type for `ID`, so the `id` fields set their type. The values are read through the getters, as with YAML.

The root query type is an empty class. Its fields come from providers:

```php
// src/GraphQL/RootQuery.php
namespace App\GraphQL;

use Overblog\GraphQLBundle\Annotation as GQL;

#[GQL\Type(name: 'Query')]
final class RootQuery
{
}
```

```php
// src/GraphQL/Provider/PostProvider.php
namespace App\GraphQL\Provider;

use App\Entity\Post;
use App\Repository\PostRepository;
use Overblog\GraphQLBundle\Annotation as GQL;

#[GQL\Provider]
final class PostProvider
{
    public function __construct(private PostRepository $posts)
    {
    }

    #[GQL\Query(name: 'post')]
    #[GQL\Arg(name: 'id', type: 'ID!')]
    public function findById(string $id): ?Post
    {
        return $this->posts->find($id);
    }
}
```

`#[GQL\Query]` adds the method as a field of the root query type of the default schema. The field is called `post`; without `name`, it would take the method name as is. Its type comes from the return type: `?Post` gives `Post`. `#[GQL\Arg]` sets the type of the `id` argument; its `name` must match a parameter of the method.

The generated resolver fetches the provider from the container with `service()`, which only reaches public services. Make the provider public:

```yaml
# config/services.yaml
services:
    # ...
    App\GraphQL\Provider\PostProvider:
        public: true
```

The curl request from the previous section returns the same response.

## Next steps

- [Defining the schema](../schema/index.md): type formats, mappings and file layout.
- [Object types](../schema/types/object.md): fields, arguments, lists and non-null types.
- [Resolvers](../resolvers/index.md) and [Expression language](../resolvers/expression-language.md): how fields get their values.
- [Mutations](../resolvers/mutations.md): write operations such as `createPost`.
- [Attributes](../schema/attributes.md): the attribute mapping in detail.
- [Debugging and profiler](../operations/debugging-and-profiler.md): tools to inspect requests during development.
