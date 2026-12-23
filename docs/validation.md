# Validation

You can attach [Symfony Validator](https://symfony.com/doc/current/validation.html) constraints to arguments and input fields in your YAML type files. The bundle validates the arguments before your resolver runs. If a constraint fails, the resolver is not called, and the response lists the violations.

## Requirements

- `symfony/validator`, with the `validator` service enabled (`framework.validation`). Without it, every validated field fails when it resolves, with a `ServiceNotFoundException`.
- `symfony/translation` is optional. It translates the violation messages.

```bash
composer require symfony/validator
```

The `validation` option exists in YAML type files only. Types written in the GraphQL schema language have no such option. Types built from PHP attributes validate their arguments differently, see [Attributes](schema/attributes.md).

## A first example

The blog's `createPost` mutation validates its input:

```yaml
# config/graphql/types/Mutation.types.yaml
Mutation:
    type: object
    config:
        fields:
            createPost:
                type: Post!
                resolve: "@=mutation('create_post', args['input'])"
                args:
                    input:
                        type: CreatePostInput!
                        validation: cascade
```

```yaml
# config/graphql/types/CreatePostInput.types.yaml
CreatePostInput:
    type: input-object
    config:
        fields:
            title:
                type: String!
                validation:
                    - NotBlank: ~
                    - Length: { max: 120 }
            body:
                type: String
            tags:
                type: '[String!]'
                validation:
                    - Count: { max: 5 }
                    - All:
                        - Length: { max: 30 }
```

`cascade` on the `input` argument tells the bundle to validate the fields of `CreatePostInput` with the rules of that type. This request breaks two rules:

```graphql
mutation {
  createPost(input: {title: "", tags: ["graphql", "a-tag-that-is-far-too-long-for-us"]}) {
    id
  }
}
```

```json
{
  "errors": [
    {
      "message": "validation",
      "locations": [{"line": 2, "column": 3}],
      "path": ["createPost"],
      "extensions": {
        "validation": {
          "input.title": [
            {"message": "This value should not be blank.", "code": "c1051bb4-d103-4f74-8988-acbcafc7fdc3"}
          ],
          "input.tags[1]": [
            {"message": "This value is too long. It should have 30 characters or less.", "code": "d94b19cc-114f-4f44-9cc4-4138e80a87b9"}
          ]
        }
      }
    }
  ]
}
```

The response has no `data` key because `createPost` is non-null (`Post!`). For a nullable field, only the field is `null`.

## Where the rules go

| Place | Key | Validates |
|---|---|---|
| Argument of an object field | `args.<arg>.validation` | the argument value |
| Field of an input object | `fields.<field>.validation` | the field value, when an argument or field cascades into the input object |
| Object field | `fields.<field>.validation` | all arguments of the field together (class level) |
| Object type | `config.validation` | all arguments of each field of the type (class level) |
| Input object type | `config.validation` | the input object as a whole (class level), when cascaded into |

The object type rules and the field rules are combined. The type's constraints come first. A `link` on the field replaces a `link` on the type.

> [!WARNING]
> The bundle generates validation code only for a field that has `validation` itself or on one of its arguments. Rules in `config.validation` of an object type never run for a field without such rules.

The `validation` value can be written in short forms:

| Written as | Means |
|---|---|
| a list | `constraints: <the list>` |
| `cascade` | `cascade: ~` |
| any other string | `link: <the string>` |
| a map with `constraints`, `link` and `cascade` | the full form |

## Constraints

Each entry of a constraint list is `<Name>: <options>`.

- A name without a backslash is a Symfony constraint: `NotBlank` is `Symfony\Component\Validator\Constraints\NotBlank`.
- A name with a backslash is the class name of any constraint, for example your own `App\Validator\NotSpam`.

| Options | Example | Becomes |
|---|---|---|
| `~` | `NotBlank: ~` | `new NotBlank()` |
| a map | `Length: { max: 120 }` | the named options `max: 120` |
| a scalar | `Regex: '/^[a-z0-9-]+$/'` | the first constructor argument |
| a list of scalars | `Choice: [graphql, symfony, php]` | one array argument (for `Choice`, the choices) |
| a list of constraints | `All: [{Length: {max: 30}}]` | nested constraint objects |

Write `groups` as a list: `groups: ['spam']`.

The bundle checks the constraints when it generates the type classes, so mistakes fail at cache warmup:

- an unknown class fails with `Constraint class '...' doesn't exist.`;
- on Symfony 7.4 and later, a map without a required option, such as `Regex: {message: '...'}`, fails with `Constraint '...' requires argument '...'.`

A constraint written without options (`Regex: ~`) passes the warmup even when it needs one. It then fails on every request with an internal error.

> [!NOTE]
> On Symfony 7.4 and later, the bundle passes the options as constructor arguments by name. Option names that are not constructor parameters are dropped, and the nested form `X: { constraints: [...], otherOption: ... }` is not converted to objects. Use the list form for nested constraints.

## Reuse class constraints with `link`

`link` copies the constraints of a PHP class that the `validator` service knows, from attributes or from YAML or XML mapping files:

```php
namespace App\Entity;

use Symfony\Component\Validator\Constraints as Assert;

class Post
{
    #[Assert\NotBlank]
    #[Assert\Length(max: 120)]
    private string $title;

    // ...
}
```

```yaml
# CreatePostInput, field "title"
title:
    type: String!
    validation:
        link: App\Entity\Post::$title
```

| Form | Allowed on | Copies |
|---|---|---|
| `App\Entity\Post::$title` | argument, input field | constraints on the property `$title` |
| `App\Entity\Post::title()` | argument, input field | constraints on the getter (`getTitle()`, `isTitle()` or `hasTitle()`) |
| `App\Entity\Post::title` | argument, input field | both |
| `App\Entity\Post` | object field, object type, input type (class level) | the class constraints, such as `#[Assert\Callback]` on the class |

Next to `link`, a `constraints` list adds more constraints. The config check rejects class names with `_` in `link`, and property names shorter than two characters in the `::$name` and `::name` forms.

## Cascade into input objects

`cascade` validates an input object with the rules of its own type. Use it on an argument or an input field whose type is an input object or a list of input objects.

- For a list, each item is validated. The violation paths contain the index, for example `posts[0].title`.
- The bundle skips the cascade when the value is `null` or missing. Make the type non-null if the value is required.
- Nested input objects need their own `cascade` on the field that holds them.
- `cascade` on an argument of a built-in scalar type (`String`, `Int`, `Float`, `Boolean`, `ID`) fails at cache warmup with `Cascade validation cannot be applied to built-in types.`

With groups, the nested object is validated in those groups only, and only when they are requested (see [Groups](#groups)):

```yaml
validation:
    cascade:
        groups: ['spam']
```

> [!WARNING]
> `cascade` replaces the other rules in the same `validation` block. Without `groups`, `link` and `constraints` next to `cascade` are dropped. With `groups`, they apply only when the value is `null` or missing.

## Groups

A constraint without `groups` belongs to the group `Default` and to a group named after the GraphQL type that holds it. For an argument this is the object type, such as `Mutation`. For an input field it is the input type, such as `AddCommentInput`. Constraints copied with `link` keep their groups and also get the GraphQL type's group if they are in `Default`.

Automatic validation uses `Default`. To validate other groups, list them in `validationGroups` on the field:

```yaml
# Mutation, field "addComment"
addComment:
    type: Comment!
    resolve: "@=mutation('add_comment', args['input'])"
    validationGroups: ['Default', 'spam']
    args:
        input:
            type: AddCommentInput!
            validation: cascade
```

```yaml
# config/graphql/types/AddCommentInput.types.yaml
AddCommentInput:
    type: input-object
    config:
        fields:
            postId:
                type: ID!
            body:
                type: String!
                validation:
                    - NotBlank: ~
                    - Length: { max: 2000 }
                    - App\Validator\NotSpam:
                        groups: ['spam']
```

A `GroupSequence` in the class-level rules of a type validates groups one after the other and stops at the first group with violations:

```yaml
AddCommentInput:
    type: input-object
    config:
        validation:
            - GroupSequence: ['AddCommentInput', 'spam']
        # fields as above
```

Symfony requires the type's own group in the sequence, here `AddCommentInput`. `Default` must not be in it. Otherwise validation fails with a `GroupDefinitionException`. The sequence replaces `Default` when that group is validated.

## Validate in the resolver

Add the `validator` variable to the resolve expression to validate yourself. Automatic validation is then off, `validationGroups` is ignored, and the resolver receives an `Overblog\GraphQLBundle\Validator\InputValidator`. Pass it as an extra argument of `mutation()`:

```yaml
addComment:
    type: Comment!
    resolve: "@=mutation('add_comment', args['input'], validator)"
    args:
        input:
            type: AddCommentInput!
            validation: cascade
```

Here editors skip the spam check. The method belongs to `App\GraphQL\Mutation\PostMutation` (alias `add_comment`), which also gets Symfony's `AuthorizationCheckerInterface` injected as `$authorizationChecker`:

```php
public function addComment(array $input, InputValidator $validator): Comment
{
    $groups = $this->authorizationChecker->isGranted('ROLE_EDITOR') ? ['Default'] : ['Default', 'spam'];
    $validator->validate($groups);

    // create, store and return the comment
}
```

`validate(string|array|null $groups = null, bool $throw = true): ?ConstraintViolationListInterface` validates all arguments of the field. With `$throw = true` it throws an `ArgumentsValidationException`, which produces the [error response](#the-error-response). With `$throw = false` it returns the violation list. Calling the validator object, `$validator($groups)`, does the same.

The `validator` variable needs validation rules on the field or its arguments. Without them, cache warmup fails with `Unable to inject an instance of the InputValidator. No validation constraints provided.`

## Collect violations instead of failing

Add the `errors` variable to run the automatic validation (with `validationGroups`) without throwing. The resolver is always called and receives an `Overblog\GraphQLBundle\Error\ResolveErrors`:

```yaml
resolve: "@=mutation('add_comment', args['input'], errors)"
```

```php
public function addComment(array $input, ResolveErrors $errors): Comment
{
    foreach ($errors->getValidationErrors() ?? [] as $violation) {
        // $violation->getPropertyPath(), $violation->getMessage()
    }

    // ...
}
```

`errors` also needs validation rules. Without them, the generated code passes an undefined variable. You can use `validator` and `errors` in the same expression.

## The error response

A failed validation produces one error with the message `validation`. Its `extensions.validation` maps Symfony property paths to lists of violations, each with `message` and `code` (`code` can be `null`):

| Key | Violation on |
|---|---|
| `input` | the argument `input`, or a class-level constraint of the input type it cascades into |
| `input.title` | the field `title` of a cascaded input object |
| `input.tags[1]` | the second item of a list, for example from `All` |
| `""` (empty string) | a class-level constraint of the field or its object type |

The field resolves to `null`. For a non-null field, `null` moves up to the parent as usual in GraphQL.

The bundle's error handler adds `extensions.validation`. With `errors_handler.enabled: false`, the client only gets `"message": "validation"`. With `errors_handler.rethrow_internal_exceptions: true`, the `ArgumentsValidationException` is rethrown instead, because it is not a user error. The error logger does not log validation failures. See [Errors](errors.md).

## Translations

If a `translator.default` service exists, the bundle translates messages in the `validators` domain. Use a translation key as the message and the constraint's placeholders in the translation:

```yaml
# CreatePostInput, field "title"
validation:
    - Length:
        max: 120
        maxMessage: post.title.too_long
```

```yaml
# translations/validators.en.yaml
post.title.too_long: 'The title can have at most {{ limit }} characters.'
```

`{{ value }}` is inserted with quotes for strings. A message `'The tag "{{ value }}" is too long.'` prints the value in two pairs of quotes.

## The `Expression` constraint

Symfony's own validator for the `Expression` constraint knows `value`, `this` and a few variables of its own, but nothing from GraphQL. To give it the variables of the resolver and your GraphQL services, replace Symfony's `validator.expression` service with the bundle's validator:

```yaml
# config/services.yaml
services:
    validator.expression:
        class: Overblog\GraphQLBundle\Validator\Constraints\ExpressionValidator
        arguments:
            - '@Overblog\GraphQLBundle\ExpressionLanguage\ExpressionLanguage'
            - '@Overblog\GraphQLBundle\Definition\GraphQLServices'
        tags:
            - { name: validator.constraint_validator, alias: validator.expression }

    App\Repository\PostRepository:
        tags:
            - { name: overblog_graphql.service, alias: posts }
```

```yaml
# AddCommentInput, field "postId"
postId:
    type: ID!
    validation:
        - Expression:
            expression: "posts.find(value) !== null"
            message: 'This post does not exist.'
```

Write the expression without the `@=` prefix. The bundle's validator reports a violation when the expression is false; it ignores the constraint's `negate` option.

| Variable | Contains |
|---|---|
| `value` | the validated value |
| `this` | the `ValidationNode` that holds the value |
| `parentValue` | `value` of the resolver, the parent object |
| `args`, `context`, `info` | the resolver's arguments, context and resolve info |
| the alias of each service tagged `overblog_graphql.service` | that service, unless the tag has `public: false` |

## ValidationNode

During validation, each object type and each cascaded input object is represented by an `Overblog\GraphQLBundle\Validator\ValidationNode`. The input values are public properties of the node, for example `this.title` in an expression. Class-level `Callback` and `Expression` constraints receive the node:

```yaml
CreatePostInput:
    type: input-object
    config:
        validation:
            - Callback: [App\Validator\PostInputValidator, validate]
        # fields as above
```

```php
namespace App\Validator;

use Overblog\GraphQLBundle\Validator\ValidationNode;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final class PostInputValidator
{
    public static function validate(ValidationNode $input, ExecutionContextInterface $context): void
    {
        if (null !== $input->body && $input->body === $input->title) {
            $context->buildViolation('The body must differ from the title.')
                ->atPath('body')
                ->addViolation();
        }
    }
}
```

| Method | Returns |
|---|---|
| `getType()` | the GraphQL type of the node |
| `getName()` | the name of that type |
| `getFieldName()` | the field name on the root node, `null` on nested nodes |
| `getParent()` | the parent node, or `null` |
| `findParent(string $name)` | the nearest parent node whose type has that name, or `null` |
| `getResolverArg(string $name)` | `value`, `args`, `context` or `info` of the resolver; `null` for other names |

## Limitations

- Validation runs only for object fields whose `resolve` is an expression (`"@=..."`). A field without `resolve`, with a callable as `resolve`, or whose resolver comes from a resolver map is not validated, and its `validation` keys are ignored.
- Types defined with PHP attributes use the arguments transformer instead. Its violations appear under `state` in the error, not under `extensions.validation`. See [Attributes](schema/attributes.md).
