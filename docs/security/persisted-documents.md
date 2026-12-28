Persisted documents
===================

By default, whoever can reach the endpoint can have any document parsed, validated and executed. The
operations of an application are known when it is built, though. They can be registered on the
server, and clients then send the ID of a document instead of the document. Once all the clients do,
the server can refuse everything else ("trusted documents"):

- documents of strangers are neither parsed nor validated;
- errors of validation do not describe the schema to them.

This is not the *automatic persisted queries* of Apollo: a client can never register a document.

**Registered does not mean trustworthy.** Documents are still validated against the schema, and
[the depth](limiting-query-depth.md), [the complexity](query-complexity-analysis.md) and
[the access](fields-access-control.md) to the fields are checked on every request: whoever has an ID
chooses the variables.

Configuration
-------------

```yaml
overblog_graphql:
    definitions:
        schema:
            default:
                query: Query
                persisted_documents:
                    mode: '%env(GRAPHQL_PERSISTED_MODE)%'
                    manifests:
                        - '%kernel.project_dir%/config/graphql/web.json'
                        - '%kernel.project_dir%/config/graphql/ios-4.2.json'
                    # loader: app.persisted_document_loader  # a service instead of manifests
                    # accept_apollo_format: true
                    # accept_document_id: true
                    # bypass: ~
                    # rejection:
                    #     message: 'The request is not valid.'
                    #     code: BAD_REQUEST
                    #     status_code: 400
```

Each schema has its own configuration: a schema without `persisted_documents` accepts any document,
also when the other ones do not.

| Mode       | ID of a registered document | Any other document                             |
|------------|-----------------------------|------------------------------------------------|
| `disabled` | ignored                     | executed (nothing changes, this is the default) |
| `allow`    | executed                    | executed                                       |
| `log`      | executed                    | executed and reported                          |
| `enforce`  | executed                    | refused                                        |

The mode can be an environment variable. An unknown value is an error, when the container is built or
for each request if it comes from the environment. It never falls back to another mode.

To introduce it: register the documents, use `allow` while clients change, then `log` until only the
documents you know about are reported, then `enforce`.

Requests
--------

The format of Apollo, or `documentId`:

```json
{"extensions": {"persistedQuery": {"version": 1, "sha256Hash": "<hash>"}}, "variables": {}, "operationName": "Hello"}
```

```json
{"documentId": "<hash or ID>", "variables": {}, "operationName": "Hello"}
```

They work everywhere a document does: in a JSON body, a form, an upload (in `operations`), a batch, or
in the URL (`extensions` is then written in JSON). As usual only queries are executed over GET: this
depends on the registered document. `documentId` is not settled in the *GraphQL over HTTP*
specification, it may change.

An ID is either the SHA-256 of the document, with or without `sha256:` in front of it, or any other
name of 1 to 255 printable ASCII characters without spaces (only with `documentId`).

If a document comes with the ID, the ID must be its hash. Nothing can be said about a document that
comes with another kind of ID: it is refused.

When the document is unknown and the mode is `allow` or `log`, the answer is the one clients of Apollo
expect to send the request again with the document (`PersistedQueryNotFound`, code
`PERSISTED_QUERY_NOT_FOUND`). Those clients send the document again for this code and for
`PERSISTED_QUERY_NOT_SUPPORTED`, not for another one.

### When the mode is "enforce"

Every operation that is not executed gets the same answer, to the byte: a document without ID, an
unknown ID, a document that is not the one of the ID, a format that is not accepted. Neither
`message` nor `code` tells which mechanism refuses it, use the [events](#events) to find out. In a
batch, only the operations concerned get this error, in a response with the status 200.

What graphql-php says about invalid variables describes the input types (`Field "internalNot" is not
defined by type "OrderInput". Did you mean "internalNote"?`). Those messages, and the ones about a
registered document the schema does not accept anymore, become "The variables are not valid." and
"The document is not valid.". The `graphql.error_formatting` listeners and the logger are still given
the original error. These messages do not change:

- errors of your resolvers;
- the maximum depth and complexity, the name of the operation;
- the message of a custom scalar that refuses a value with a `GraphQL\Error\UserError` (or another
  exception for clients). With a `GraphQL\Error\Error` it is replaced, graphql-php uses this class too.

This makes the schema harder to discover, it does not make it secret:

- whether variables are accepted still tells if a name was guessed;
- an argument that gets `null` from a variable with a default value is reported by the field, with
  the name of its type;
- the documents of a web application are public.

Manifests
---------

A manifest is a JSON object with a document by ID:

```json
{
    "sha256:4b5c...": "query Hello { hello }",
    "ios/4.2/Hello": "query Hello { hello }"
}
```

Keep the manifests of all the versions of a client that are still in use. The same document may be in
several manifests, the same ID for different documents is an error.

Manifests are dumped as PHP files in the cache directory by `cache:warmup` and `cache:clear`, or by
the first request, so that they stay in the memory of OPcache. **A manifest changed after that is only
read once the cache is cleared** (not in debug mode). A manifest with a mistake (a hash that is not the
one of the document for instance) makes the command fail.

Check that the documents match the schema before a deployment, for instance in the continuous
integration. The command fails if one does not:

```bash
bin/console graphql:persisted-documents:validate
bin/console graphql:persisted-documents:validate --schema=default
```

It does not know the user nor the variables: a field hidden by a [`public`](fields-public-control.md)
expression is reported, the complexity is not checked.

### Other storages

`loader` is the ID of a service:

```php
use Overblog\GraphQLBundle\PersistedDocument\Loader\PersistedDocumentLoaderInterface;

final class DatabaseLoader implements PersistedDocumentLoaderInterface
{
    public function load(string $schemaName, string $id): ?string
    {
        // $id comes from the client: "sha256:<hash>" in lower case, or another ID. It may contain "/" and ".."
    }
}
```

What it returns for a hash is checked: a document with another hash is ignored, and reported in the
log. `ChainLoader` asks several loaders, `JsonManifestLoader` reads a manifest. Implement
`PersistedDocumentManifestInterface` if all the documents are known when the application is built:
they are then dumped and validated like manifests.

Document cache
--------------

Registered documents are parsed and validated for each request, unless there is a
[document cache](../performance/index.md): they are then stored the first time they are used, whatever
their length. When the mode is `enforce`, clients cannot fill the pool.

Trusted callers
---------------

`bypass` tells who may send any document although the mode is `enforce`, for instance GraphiQL or
tests. It is an [expression](../definitions/expression-language.md) with `request` and `schemaName`:

```yaml
bypass: "@=hasRole('ROLE_API_TOOLS')"
```

or the ID of a service: an implementation of
`Overblog\GraphQLBundle\PersistedDocument\Bypass\PersistedDocumentBypassInterface`, or a callable with
the same arguments. Only `true` is a yes. Such a caller gets the behaviour of `allow`, with the
original messages of errors. Do not decide from something anybody can send, like the name of the client.

Events
------

| Event                                 | When                                                                            |
|---------------------------------------|---------------------------------------------------------------------------------|
| `graphql.persisted_document.resolved`  | the ID leads to a document                                                      |
| `graphql.persisted_document.not_found` | it does not: unknown, not valid, not the one of the document                    |
| `graphql.persisted_document.ad_hoc`    | a document that is not registered is executed (`log`, trusted callers) or refused (`enforce`) |

Listeners are given a `Overblog\GraphQLBundle\Event\PersistedDocumentEvent`: the request, the schema, the
mode, the ID (the hash of a document sent without ID), the operation name, the name and version of
the client (headers `apollographql-client-name` and `-version`, or `graphql-client-name` and
`-version`), whether the operation is refused and why.

When the mode is `log`, the bundle writes documents that are not registered to the log with the level
"notice": hash, operation name and client, but neither the document nor the variables, which may
contain personal data. Everything but the schema and the hash is chosen by the client: check it before
you write it somewhere.

What is not covered
-------------------

Only the endpoints of the bundle (`GraphController`) check the documents. PHP code calling
`Overblog\GraphQLBundle\Request\Executor::execute()` is trusted, and so is a `graphql.pre_executor`
listener that replaces the document.

Clients
-------

### graphql-codegen and Apollo Client

The [client preset](https://the-guild.dev/graphql/codegen/plugins/presets/preset-client#persisted-documents)
writes the manifest `persisted-documents.json`, and the hash of each document in the generated code:

```ts
// codegen.ts
import { addTypenameSelectionDocumentTransform } from '@graphql-codegen/client-preset';

export default {
    schema: 'schema.graphql',
    documents: 'src/**/*.graphql',
    generates: {
        './src/gql/': {
            preset: 'client',
            // Apollo Client needs __typename, which has to be in the registered documents
            documentTransforms: [addTypenameSelectionDocumentTransform],
            presetConfig: {
                // the only algorithm the format of Apollo accepts
                persistedDocuments: { hashAlgorithm: 'sha256' },
            },
        },
    },
};
```

```ts
import { ApolloClient, HttpLink, InMemoryCache } from '@apollo/client';
import { createPersistedQueryLink } from '@apollo/client/link/persisted-queries';

const persistedQueries = createPersistedQueryLink({
    generateHash: (document) => document.__meta__.hash,
});

export const client = new ApolloClient({
    link: persistedQueries.concat(new HttpLink({ uri: '/graphql/' })),
    cache: new InMemoryCache(),
});
```

**Do not compute the hash from the printed document** (`sha256: (text) => ...`) with this manifest.
graphql-codegen normalizes documents before it hashes them (white spaces, order of the fragments,
`__typename` at the root), Apollo Client does not: the hashes never match.

For the same reason, a client that uses the hash of graphql-codegen cannot fall back to the document in
the modes `allow` and `log`: the hash it sends is not the one of the text it sends with it, so the
second request is refused. Deploy the manifest before the client.

### Hash of the printed document

If you write the manifest yourself, from the documents as the client prints them, compute the hash:

```ts
import { createHash } from 'node:crypto'; // in a browser: crypto-hash

createPersistedQueryLink({ sha256: (text) => createHash('sha256').update(text).digest('hex') });
```

The text is the one of `print()` of `graphql`, once Apollo Client added `__typename` to every
selection but the root. The document in the manifest must be the same to the byte.
