# File uploads

The bundle accepts file uploads that follow the [GraphQL multipart request specification](https://github.com/jaydenseric/graphql-multipart-request-spec). Upload clients that implement this specification work with it. A resolver receives each file as a Symfony `UploadedFile`.

## Declare the Upload scalar

Declare a custom scalar backed by the bundle's `GraphQLUploadType`:

```yaml
# config/graphql/types/Upload.types.yaml
Upload:
    type: custom-scalar
    config:
        scalarType: '@=newObject("Overblog\\GraphQLBundle\\Upload\\Type\\GraphQLUploadType")'
```

The name is up to you; `Upload` is what most clients expect. In GraphQL schema language, declare `scalar Upload` and set `scalarType` to a `GraphQLUploadType` instance in a resolver map; see [GraphQL schema language](../schema/schema-language.md).

Use the scalar for input only: arguments and input object fields. It cannot be an output type.

## Use it in a mutation

```yaml
# config/graphql/types/Mutation.types.yaml
Mutation:
    type: object
    config:
        fields:
            uploadCover:
                type: Post!
                args:
                    postId: ID!
                    file: Upload!
                resolve: "@=mutation('upload_cover', args['postId'], args['file'])"
```

The argument value is a `Symfony\Component\HttpFoundation\File\UploadedFile`. Add the method to `PostMutation` (see [Mutations](mutations.md)), import `UploadedFile`, and register the alias:

```php
public function uploadCover(string $postId, UploadedFile $file): Post
{
    $post = $this->posts->find($postId) ?? throw new UserError(sprintf('Post "%s" not found.', $postId));

    // Check the file and store it, for example with $file->move($directory, $fileName).

    return $post;
}

public static function getAliases(): array
{
    return [
        'createPost' => 'create_post',
        'publishPost' => 'publish_post',
        'uploadCover' => 'upload_cover',
    ];
}
```

A nullable argument such as `file: Upload` is `null` when the request contains no file for it.

## Send an upload

An upload request is a `multipart/form-data` POST request with these parts:

| Part | Content |
|---|---|
| `operations` | The usual JSON request (`query`, `variables`), with `null` where a file goes |
| `map` | A JSON object: for each file part, the paths in `operations` where the file goes |
| one part per file | The file, named as in `map` |

```bash
curl http://localhost:8000/ \
  -F operations='{"query": "mutation ($postId: ID!, $file: Upload!) { uploadCover(postId: $postId, file: $file) { id } }", "variables": {"postId": "1", "file": null}}' \
  -F map='{"0": ["variables.file"]}' \
  -F 0=@cover.jpg
```

The bundle replaces `variables.file` with the uploaded file before it runs the operation.

The `operations` part must come before `map`, as the specification requires. If `map` comes first, the bundle does not treat the request as an upload, and the request fails.

### Several files

For a list argument such as `files: [Upload!]!`, map each file to its position in the list. Only the `map` part and the file parts differ:

```bash
  -F map='{"0": ["variables.files.0"], "1": ["variables.files.1"]}' \
  -F 0=@cover.jpg \
  -F 1=@thumbnail.jpg
```

## Uploads in a batch

The [batch endpoint](batching.md) accepts uploads too. `operations` is then a JSON array of operations, and each path in `map` starts with the index of its operation:

```bash
curl http://localhost:8000/batch \
  -F operations='[{"id": "cover", "query": "mutation ($postId: ID!, $file: Upload!) { uploadCover(postId: $postId, file: $file) { id } }", "variables": {"postId": "1", "file": null}}, {"id": "cover2", "query": "mutation ($postId: ID!, $file: Upload!) { uploadCover(postId: $postId, file: $file) { id } }", "variables": {"postId": "2", "file": null}}]' \
  -F map='{"0": ["0.variables.file"], "1": ["1.variables.file"]}' \
  -F 0=@cover.jpg \
  -F 1=@cover2.jpg
```

## Errors

| Problem | Result |
|---|---|
| `map` names a file part that is not in the request | `400 Bad Request`, for example `File 0 is missing in the request.` |
| A path in `map` does not exist in `operations` | `400 Bad Request`, for example `Map entry "variables.file" could not be localized in operations.` |
| The file is written into the query as a literal instead of a variable | The request fails; the client sees `Internal server Error` (the original message, ending in `scalar literal unsupported.`, is masked) |
| `Upload` is used as the type of a returned field | Serializing the value throws `GraphQL\Error\InvariantViolation` |

## Related

- [Mutations](mutations.md)
- [Batching](batching.md)
- [Scalar types](../schema/types/scalars.md)
