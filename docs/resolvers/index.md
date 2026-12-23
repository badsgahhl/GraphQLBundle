# Resolvers

A resolver produces the value of a field. This page explains how the bundle picks the value of each field, how you write resolver services and how the schema calls them.

## How a field gets its value

For each field, the executor uses the first of these that is set:

| Order | Source | Configured with |
|---|---|---|
| 1 | The field's own resolver | `resolve` on the field |
| 2 | A resolver for all fields of the type | `resolveField` on the object type |
| 3 | The default field resolver | `definitions.default_field_resolver` |

Most fields need no `resolve`. You need one where the value does not come from the parent value, for example on the root fields of `Query` and `Mutation`.

## The default field resolver

The parent value is what the parent field returned. In expressions it is called `value`. The bundle's default field resolver, `Overblog\GraphQLBundle\Resolver\FieldResolver`, looks up a field named `publishedAt` in this order:

1. If the parent value is an array with the key `publishedAt`, it returns that entry.
2. If the parent value is an object, it calls the first public method that exists among `getPublishedAt()`, `isPublishedAt()`, `hasPublishedAt()` and `publishedAt()`. For this step, underscores are removed from the field name, so a field `published_at` also finds `getPublishedAt()`.
3. Otherwise it returns the public property `publishedAt`.
4. If nothing matches, the value is `null`.

PHP method names are case-insensitive, so the field `title` finds `getTitle()`. If the value found is a `Closure`, the resolver calls it with the parent value, the arguments, the context and the `ResolveInfo`, and uses its return value.

With the blog entities, `Post.title`, `Post.body` and `Post.author` need no `resolve`: `getTitle()`, `getBody()` and `getAuthor()` provide the values.

> [!NOTE]
> Only PHP arrays are read by key. An `ArrayAccess` object such as `ArrayObject` is handled like any other object: methods first, then public properties. To read such objects by key, use [`resolveField`](#resolve-all-fields-of-a-type) or a [custom default field resolver](#custom-default-field-resolver).

## Resolve expressions

`resolve` usually holds an expression: a string that starts with `@=`. The bundle compiles it into PHP when it generates the type classes. The expression can use the parent `value`, the field arguments `args`, the `context` and the `ResolveInfo` as `info`:

```yaml
# config/graphql/types/Post.types.yaml
Post:
    type: object
    config:
        fields:
            id: ID!
            title: String!
            publishedAt:
                type: String
                resolve: "@=value.getPublishedAt() ? value.getPublishedAt().format('Y-m-d') : null"
```

To call PHP code, an expression calls a resolver service with `query()` or `mutation()`. The next sections show how. All functions and variables are listed in [Expression language](expression-language.md). The other forms of `resolve` (a static method callable, a constant value) are described in [Object types](../schema/types/object.md).

## Resolver services

A resolver service is a class whose public methods return field values.

### Register a query service

Implement `QueryInterface`. Implement `AliasedInterface` too if you want short names for the methods:

```php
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

With the default Symfony service configuration, the class is a service and autoconfiguration tags it `overblog_graphql.query`:

```yaml
# config/services.yaml
services:
    _defaults:
        autowire: true
        autoconfigure: true

    App\:
        resource: '../src/'
```

Call the method from the schema with `query()`:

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

Mutation services work the same way with `MutationInterface` and `mutation()`. See [Mutations](mutations.md).

### Names of a resolver

`query()` takes the name under which a method is registered. For the `PostResolver` above, the bundle registers:

| Name | Calls |
|---|---|
| `post_by_id` | `findById()`, alias from `getAliases()` |
| `App\GraphQL\Resolver\PostResolver::findById` | `findById()` |
| `App\GraphQL\Resolver\PostResolver::<method>` | every other public method, including inherited and static ones |
| `App\GraphQL\Resolver\PostResolver` | `__invoke()`, for invokable classes |

`__construct()` is never registered, and neither is `getAliases()` on classes that implement `AliasedInterface`.

The full name contains backslashes, which must be escaped:

```yaml
resolve: '@=query("App\\GraphQL\\Resolver\\PostResolver::findById", args["id"])'
```

The rules for backslashes are in [Expression language](expression-language.md). Aliases avoid the problem.

> [!NOTE]
> If one class implements both `QueryInterface` and `MutationInterface`, its aliases are registered for `mutation()` only. Keep queries and mutations in separate classes.

Names are not checked when the types are compiled. A wrong name fails only when the field is resolved: the bundle throws `Overblog\GraphQLBundle\Resolver\UnresolvableException` with the message `Unknown resolver with alias "..." (verified service tag)`.

### Tag services manually

Without autoconfiguration, tag the service yourself. A tag can also register a single method under an alias:

```yaml
# config/services.yaml
services:
    App\GraphQL\Resolver\PostResolver:
        tags:
            - { name: overblog_graphql.query, method: findById, alias: post_by_id }
```

| Attribute | Effect |
|---|---|
| `method` | Registers the method as `<service id>::<method>`. Without `method`, every public method is registered that way, and `<service id>` calls `__invoke()`. |
| `alias` | Registers an extra name for the method. |

The tag `overblog_graphql.mutation` works the same way for `mutation()`. All tags are listed in [Service tags](../reference/service-tags.md).

### Calling convention

`query()` and `mutation()` pass their extra arguments to the method by position. `"@=query('post_by_id', args['id'])"` calls `findById($args['id'])`. Method parameters are not autowired: the method receives exactly what the expression passes.

You decide what to pass. Pass single arguments such as `args['id']`, all arguments as `args`, the parent `value`, the `context` or the `info` object, in any order the method expects.

The call runs with strict types. An `ID` argument arrives as a string, so a parameter declared `int $id` throws a `TypeError`. Declare `string $id` for `ID` arguments.

A method can return a value, an object, or a promise. See [Async resolvers and DataLoader](async-and-dataloader.md).

### Lazy and private services

The bundle creates a resolver service only when a field calls it for the first time. The service can stay private: the bundle does not fetch it from the container by id.

### Reaching other services

Inject the services a resolver needs in its constructor, as `PostResolver` does with `PostRepository`. Expressions can also reach services directly, with `service('id')` for public services or through a variable for services tagged `overblog_graphql.service`. See [Services in expressions](expression-language.md).

## The `args` object

In `resolve`, `resolveField`, `access` and `complexity` expressions, `args` is an `Overblog\GraphQLBundle\Definition\Argument` object, not an array:

| Expression | Result |
|---|---|
| `args['id']` | The argument `id`, or `null` if it is not set |
| `args.id` | The same |
| `args.getArrayCopy()` | All arguments as a PHP array |

Arguments that the client did not send and that have no default value are not set.

When you pass `args` to a resolver method, type the parameter as `Overblog\GraphQLBundle\Definition\ArgumentInterface`. A parameter typed `array` throws a `TypeError`; pass `args.getArrayCopy()` if the method needs an array. A single argument of an input object type, such as `args['input']`, is a plain PHP array.

To use your own class for `args`, set `definitions.argument_class`. The class must implement `ArgumentInterface` and have a constructor without required parameters. The bundle creates it with `new` and fills it with `exchangeArray()`:

```yaml
# config/packages/graphql.yaml
overblog_graphql:
    definitions:
        argument_class: App\GraphQL\BlogArguments
```

## Resolve all fields of a type

`resolveField` sets one resolver for every field of an object type that has no `resolve` of its own. It accepts the same values as `resolve`, and `info.fieldName` tells which field is resolved.

For example, if `Tag` values are `ArrayObject` instances, read them by key:

```yaml
# config/graphql/types/Tag.types.yaml
Tag:
    type: object
    config:
        resolveField: "@=value[info.fieldName]"
        fields:
            name: String!
```

## Custom default field resolver

To change the lookup for all fields without `resolve`, set `definitions.default_field_resolver` to the id of a callable service. It is called with the parent value, the arguments, the context and the `ResolveInfo`:

```php
namespace App\GraphQL;

use ArrayAccess;
use GraphQL\Type\Definition\ResolveInfo;
use Overblog\GraphQLBundle\Resolver\FieldResolver;

final class ArrayAccessFieldResolver
{
    public function __construct(private FieldResolver $fallback)
    {
    }

    public function __invoke(mixed $value, mixed $args, mixed $context, ResolveInfo $info): mixed
    {
        if ($value instanceof ArrayAccess && isset($value[$info->fieldName])) {
            return $value[$info->fieldName];
        }

        return ($this->fallback)($value, $args, $context, $info);
    }
}
```

```yaml
# config/packages/graphql.yaml
overblog_graphql:
    definitions:
        default_field_resolver: App\GraphQL\ArrayAccessFieldResolver
```

Depending on the field, `$args` is an `Argument` object or a plain array, so do not type it as either.

## Related

- [Mutations](mutations.md)
- [Expression language](expression-language.md)
- [Async resolvers and DataLoader](async-and-dataloader.md)
- [Object types](../schema/types/object.md)
- [Service tags](../reference/service-tags.md)
