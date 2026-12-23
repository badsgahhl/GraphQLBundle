# Expression language

Many type options accept an expression: a string that starts with `@=`, followed by an expression in the [Symfony ExpressionLanguage](https://symfony.com/doc/current/components/expression_language.html) syntax. The bundle compiles expressions into PHP when it generates the type classes, usually during cache warmup. A syntax error or an unknown variable therefore fails the build, not the request.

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

## Syntax

The text after `@=` is Symfony ExpressionLanguage. The parts you use most:

| Expression | Compiles to | Use it for |
|---|---|---|
| `args['id']` | `$args['id']` | Array keys and `ArrayAccess` objects |
| `value.getTitle()` | `$value->getTitle()` | Method calls |
| `value.title` | `$value->title` | Public properties only |
| `{title: 'Hello'}` | `['title' => 'Hello']` | Hashes |
| `['a', 'b']` | `['a', 'b']` | Arrays |
| `a ? b : c` | `a ? b : c` | Conditions |
| `'Hello ' ~ value.getTitle()` | string concatenation | Joining strings |

`value.title` does not call `getTitle()`. For entities with private properties and getters, call the getter.

### Quotes and backslashes in YAML

Always quote an expression in YAML: a plain scalar cannot start with `@`.

String literals inside an expression treat the backslash as an escape character, so a class name needs two backslashes per separator inside the expression. YAML double quotes remove one level of backslashes as well. Two rules follow:

- In a single-quoted YAML string, write two backslashes.
- In a double-quoted YAML string, write four backslashes.

```yaml
resolve: '@=query("App\\GraphQL\\Resolver\\PostResolver::findById", args["id"])'
resolve: "@=query('App\\\\GraphQL\\\\Resolver\\\\PostResolver::findById', args['id'])"
```

Both lines call the same method. PHP string literals also remove one level, so an expression written in a PHP attribute needs four backslashes in either quote style. Aliases avoid the problem; see [Resolvers](index.md).

## Where expressions are allowed

Each option compiles into its own PHP function, with its own variables:

| Option | Defined on | Variables |
|---|---|---|
| `resolve` | field | `value`, `args`, `context`, `info`; `validator` and `errors` when the field or its arguments have `validation` |
| `resolveField` | object type | `value`, `args`, `context`, `info` |
| `access`, `fieldsDefaultAccess` | field, object type | `value`, `args`, `context`, `info`, `object` |
| `complexity` | field | `childrenComplexity`, `args` |
| `public`, `fieldsDefaultPublic` | field, object type | `fieldName`, `typeName` |
| `resolveType` | interface, union | `value`, `context`, `info` |
| `isTypeOf` | object type | `value`, `context`, `info` |
| `idFetcher`, `mutateAndGetPayload`, `resolveSingleInput` | `builderConfig` of the Relay field builders | `value` (the callback input), `args`, `context`, `info` |
| any other option whose value starts with `@=`, for example `scalarType` of a custom scalar | | none |

The global variables listed below are available in all of them.

The `Expression` constraint of the validation is different: it is evaluated at runtime, is written without `@=`, and has the variables `value`, `parentValue`, `this`, `args`, `info` and `context`. See [Validation](../validation.md).

The compiler accepts the names `value`, `args`, `context`, `info`, `object`, `validator`, `errors`, `childrenComplexity`, `typeName` and `fieldName` in every option. A name used in an option that does not provide it compiles, but is undefined at runtime. The exception is `validator` in a `resolve` without `validation`, which fails the build. Any other name that is not a global variable fails the build with `Variable "..." is not valid`.

> [!WARNING]
> A `public` expression that uses both `fieldName` and `typeName` generates a PHP function with the parameter `$fieldName` twice. PHP rejects such code, so the generated type class cannot be loaded. Use only one of the two variables per `public` expression.

## Variables

| Variable | Type | Description |
|---|---|---|
| `value` | mixed | The parent value: what the parent field returned. `null` on root fields. |
| `args` | `Overblog\GraphQLBundle\Definition\Argument` | The field arguments. Read them with `args['id']` or `args.id`; `args.getArrayCopy()` returns an array. See [Resolvers](index.md). |
| `context` | `ArrayObject` | One per operation. Holds the current HTTP request under `context['request']`. Listeners of the `graphql.executor.context` event can add entries; see [Events](../events.md). |
| `info` | `GraphQL\Type\Definition\ResolveInfo` | Field name, parent type, return type, path and more. |
| `object` | mixed | In `access` only: the resolved value, checked once per item of a nullable list or per connection node. Using `object` makes the resolver run before the check. `null` when the check runs first. See [Access control](../security/access-control.md). |
| `validator` | `Overblog\GraphQLBundle\Validator\InputValidator` | In `resolve` with `validation` only. See [Validation](../validation.md). |
| `errors` | `Overblog\GraphQLBundle\Error\ResolveErrors` | In `resolve` with `validation` only. See [Validation](../validation.md). |
| `childrenComplexity` | int | In `complexity` only: the complexity of the selected subfields. See [Query limits](../security/query-limits.md). |
| `fieldName` | string | In `public` only: the field name. |
| `typeName` | string | In `public` only: the type name. |

Global variables, available in every expression:

| Variable | Service |
|---|---|
| `typeResolver` | `Overblog\GraphQLBundle\Resolver\TypeResolver` |
| `queryResolver` | `Overblog\GraphQLBundle\Resolver\QueryResolver` |
| `mutationResolver` | `Overblog\GraphQLBundle\Resolver\MutationResolver` |
| `argumentFactory` | `Overblog\GraphQLBundle\Definition\ArgumentFactory` |
| your alias | every service tagged `overblog_graphql.service`, unless the tag has `public: false`; see [Services in expressions](#services-in-expressions) |

## Functions

| Function | Alias | Description |
|---|---|---|
| `query(string name, ...args)` | `q` | Calls a query resolver method; extra arguments are passed by position. See [Resolvers](index.md). |
| `mutation(string name, ...args)` | `m` | Calls a mutation resolver method. See [Mutations](mutations.md). |
| `service(string id)` | `serv` | Returns a public service from the container. |
| `parameter(string name)` | `param` | Returns a container parameter. |
| `arguments(hash mapping, data)` | | Turns arguments into instances of the PHP classes mapped to input types and validates them. Returns a list in the order of `mapping`, for `call()`. Used by the attribute mapping; see [Attributes](../schema/attributes.md). |
| `call(callable target, array args = [])` | | Calls `target` with `args` spread as arguments. `target` can be a function name, a `"Class::method"` string or `object.method`. |
| `newObject(string className, array args = [])` | | Creates an instance of `className` with `args` as constructor arguments. |
| `isTypeOf(string className)` | | `true` if `value` is an instance of `className`. |
| `globalId(id, ?string typeName = null)` | | Builds a Relay global ID. Without `typeName`, uses the name of the parent type. See [Relay nodes](../relay/node.md). |
| `fromGlobalId(string globalId)` | | Decodes a Relay global ID into `{type, id}`, for example `fromGlobalId(args['id'])['id']`. |
| `isGranted(attributes, subject = null)` | | Symfony's `isGranted()`: roles, voter attributes. |
| `hasRole(string role)` | | `isGranted(role)`. |
| `hasAnyRole(array roles)` | | `true` if `isGranted()` is true for one of the roles. Takes an array: `hasAnyRole(['ROLE_USER', 'ROLE_EDITOR'])`. |
| `hasPermission(subject, attribute)` | | `isGranted(attribute, subject)`. Note the order: subject first. |
| `hasAnyPermission(object subject, array attributes)` | | `true` if `isGranted()` is true for one of the attributes on `subject`. |
| `isAuthenticated()` | | `true` for users logged in fully or through remember-me. |
| `isFullyAuthenticated()` | | `isGranted('IS_AUTHENTICATED_FULLY')`. |
| `isRememberMe()` | | `isGranted('IS_AUTHENTICATED_REMEMBERED')`. See the warning below. |
| `isAnonymous()` | | `isGranted('PUBLIC_ACCESS')`. See the warning below. |
| `getUser()` | | The current user, or `null`. |
| `idFetcherCallback`, `mutateAndGetPayloadCallback`, `resolveSingleInputCallback` | | Internal, used by the Relay field builders. |

The bundle's expression language extends Symfony's, so Symfony's own functions work too: `constant()` always; depending on your Symfony version also `enum()` (present in 6.4) and `min()` and `max()` (present in 7.4).

`query`, `mutation` and the three callback functions can only be compiled. In the validation `Expression` constraint, which is evaluated at runtime, they throw `Overblog\GraphQLBundle\ExpressionLanguage\Exception\EvaluatorIsNotAllowedException`.

### Security functions

The security functions use Symfony's `security.helper` service, which `symfony/security-bundle` provides. Without it, they throw a `LogicException` when they run.

```yaml
# config/graphql/types/Post.types.yaml
Post:
    type: object
    config:
        fields:
            body:
                type: String
                access: "@=isGranted('POST_VIEW', value)"
```

> [!WARNING]
> `isAnonymous()` returns `true` for every user, logged in or not. It checks `PUBLIC_ACCESS`, which Symfony always grants. To test that no user is logged in, use `not isAuthenticated()`.

> [!WARNING]
> `isRememberMe()` also returns `true` for fully authenticated users, so it behaves like `isAuthenticated()`. To test for a remember-me login only, use `isGranted('IS_REMEMBERED')` or `isRememberMe() and not isFullyAuthenticated()`.

## Services in expressions

There are two ways to reach a service from an expression.

`service('id')` fetches the service from the container. This works only for public services.

A service tagged `overblog_graphql.service` becomes a global variable named after the tag's `alias`. The service can be private. The alias must be a valid variable name: letters, digits and underscores, not starting with a digit.

```yaml
# config/services.yaml
services:
    App\Repository\PostRepository:
        tags:
            - { name: overblog_graphql.service, alias: posts }
```

```yaml
resolve: "@=posts.find(args['id'])"
```

With the tag attribute `public: false`, the service is added to the bundle's internal service locator but is not a variable. Custom functions can still reach it; see below.

## Custom functions

A custom function is a tagged service. There are two ways to write one.

### From a PHP function

Symfony's `ExpressionFunction::fromPhp()` turns a PHP function into an expression function:

```yaml
# config/services.yaml
services:
    app.expression_function.json_encode:
        class: Symfony\Component\ExpressionLanguage\ExpressionFunction
        factory: [Symfony\Component\ExpressionLanguage\ExpressionFunction, fromPhp]
        arguments: ['json_encode']
        tags:
            - { name: overblog_graphql.expression_function }
```

Now `"@=json_encode(args.getArrayCopy())"` works.

### With a compiler

Extend `Overblog\GraphQLBundle\ExpressionLanguage\ExpressionFunction` and pass a name and a compiler. The compiler receives the PHP code of each argument and returns PHP code:

```php
namespace App\GraphQL\ExpressionFunction;

use App\Entity\PostStatus;
use Overblog\GraphQLBundle\ExpressionLanguage\ExpressionFunction;

final class IsDraft extends ExpressionFunction
{
    public function __construct()
    {
        parent::__construct(
            'isDraft',
            fn (string $post): string => sprintf(
                '(null !== %1$s && %1$s->getStatus() === \\%2$s::DRAFT)',
                $post,
                PostStatus::class
            )
        );
    }
}
```

```yaml
# config/services.yaml
services:
    App\GraphQL\ExpressionFunction\IsDraft:
        tags:
            - { name: overblog_graphql.expression_function }
```

```yaml
# config/graphql/types/Query.types.yaml
post:
    type: Post
    args:
        id: ID!
    resolve: "@=query('post_by_id', args['id'])"
    access: "@=not isDraft(object) or hasRole('ROLE_EDITOR')"
```

`object` is the post the resolver returned, or `null` if there is none. Only editors see drafts.

Notes:

- Expression functions are not autoconfigured. Tag them with `overblog_graphql.expression_function`.
- The compiled code runs inside the generated type class, in the namespace set by `definitions.class_namespace`. Write class names fully qualified, with a leading backslash.
- Inside the compiler, `$this->gqlServices` holds the PHP variable of the bundle's service locator. `sprintf("%s->get('posts')", $this->gqlServices)` returns the service with the alias `posts`, also when it is tagged `public: false`.
- Without a third constructor argument, the function has no evaluator. It works in compiled options, but throws `EvaluatorIsNotAllowedException` in the validation `Expression` constraint. Pass an evaluator callable as the third argument to support both.

## Parser cache

The expression language caches parsed expressions in a PSR-6 cache pool. By default it uses an in-memory pool that lives as long as the process. To use another pool, set its service id:

```yaml
# config/packages/graphql.yaml
overblog_graphql:
    services:
        cache_expression_language_parser: cache.app
```

Most expressions are parsed once, when the type classes are generated. At runtime only the validation `Expression` constraint parses expressions.

## Related

- [Resolvers](index.md)
- [Access control](../security/access-control.md)
- [Validation](../validation.md)
- [Service tags](../reference/service-tags.md)
