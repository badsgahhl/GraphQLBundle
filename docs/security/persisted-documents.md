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
                    # mode_resolver: ~        # a service instead of a mode
                    # neutral_errors: ~       # by default only when the mode is "enforce"
                    # max_ad_hoc_tokens: ~    # no limit
                    # rejection:
                    #     message: 'The request is not valid.'
                    #     code: BAD_REQUEST
                    #     status_code: 400
                    # client_headers:
                    #     name: [apollographql-client-name, graphql-client-name]
                    #     version: [apollographql-client-version, graphql-client-version]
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

To introduce it:

1. Deploy the manifest with the mode `log`. **A manifest always has to be deployed before the version of the
   client that uses it.**
2. Release the client that sends IDs.
3. Look at the [events](#events) or the log. A host or a schema is ready when there are only documents found
   by their ID (`resolved`): an unknown ID (`not_found`) means that a manifest is missing, a document without
   registered ID (`ad_hoc`) that an old client, or one you do not know, is still in use.
4. Use the mode `enforce`.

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

In a well-formed request, every operation whose document is not accepted gets the same answer, to the
byte: a document without ID, an unknown ID, a document that is not the one of the ID, a format that is not
accepted. Neither
`message` nor `code` tells which mechanism refuses it, use the [events](#events) to find out. In a
batch, only the operations concerned get this error, in a response with the status 200.

A malformed request (invalid JSON, a batch that is not a list of objects or has another content type than
JSON or multipart) fails earlier, with the usual error of the framework. It says nothing about documents
or IDs.

The status is 400 by default: the request is wrong, and proxies and monitoring see it. Use 200 if your
clients expect it for every GraphQL error. **Do not use 401 or 403**: many clients take them as a problem
of authentication and log the user out or ask for a new token.

### Neutral errors

graphql-php describes the schema when a document or its variables are not valid (`Field "internalNot" is not
defined by type "OrderInput". Did you mean "internalNote"?`). When the mode is `enforce`, or with
`neutral_errors: true`, these messages become "The document is not valid." and "The variables are not
valid.". The `graphql.error_formatting` listeners and the logger are still given the original error. These
messages do not change:

- errors of your resolvers;
- the maximum depth and complexity, the name of the operation;
- the message of a scalar or an input type that refuses a value with a `GraphQL\Error\UserError` (or another
  exception for clients). Only this message is sent, without the variable and the path around it. With a
  `GraphQL\Error\Error` it is replaced, graphql-php uses this class too.

This makes the schema harder to discover, it does not make it secret:

- whether variables are accepted still tells if a name was guessed;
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

If there is no dump and the cache directory cannot be written, the manifests are read by every request: it
works, but it is slow, and a warning is logged. If a manifest is missing or not valid at that point, no
document is available: `enforce` refuses every operation, and an error of the level "critical" is logged.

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

A mode for each request
-----------------------

If one endpoint serves clients that are not all ready, `mode_resolver` gives the mode of each request. It is
the ID of a service, used instead of `mode`:

```php
use Overblog\GraphQLBundle\PersistedDocument\PersistedDocumentMode;
use Overblog\GraphQLBundle\PersistedDocument\PersistedDocumentModeResolverInterface;
use Symfony\Component\HttpFoundation\Request;

final class HostModeResolver implements PersistedDocumentModeResolverInterface
{
    private const OPEN_HOSTS = ['apps.example.com'];

    public function resolveMode(Request $request, string $schemaName): PersistedDocumentMode
    {
        return in_array($request->getHost(), self::OPEN_HOSTS, true) ? PersistedDocumentMode::Log : PersistedDocumentMode::Enforce;
    }
}
```

It is called once for each HTTP request, also for a batch, after the user is authenticated: it can use the
security token, for instance to return `allow` for tools. Do not decide from something anybody can send,
like the name of the client, nor from a role that normal users have. Tests and tools whose documents do
not change do not need this: give them a manifest of their own, next to the ones of the other clients
(only in the environments where they run).

If the resolver throws an exception or returns anything but a mode, the mode is `enforce`: registered
documents are still executed, and an error of the level "critical" is logged.

### Rollout by host

**Prefer the environment variable** (`mode: '%env(GRAPHQL_PERSISTED_MODE)%'`) if each host has a
deployment of its own, or if the web server can set the variable for each host (`fastcgi_param`): it does
not depend on what the client sends. With a resolver:

- List the hosts that are open, exactly, and use `enforce` for every other one. Never the other way
  round, and no comparison of suffixes nor regular expression.
- `Request::getHost()` is the `Host` header, which the client chooses, or `X-Forwarded-Host` if it comes
  from a trusted proxy. Configure `framework.trusted_hosts` and `framework.trusted_proxies`, and have the
  proxy **overwrite** `X-Forwarded-Host`: if it appends to it or passes it on, the client chooses the mode.
- Someone who can reach the server with the name of an open host gets its mode. As long as there is an
  open host, the API can be attacked through it. This helps to migrate, it does not protect.

Documents of clients
--------------------

Two options protect a schema that still accepts any document. They work in every mode:

- `neutral_errors: true` replaces the messages of graphql-php that describe the schema (see
  [neutral errors](#neutral-errors)). It is on by default only in the mode `enforce`.
  `PersistedQueryNotFound` does not change, clients need it.
- `max_ad_hoc_tokens: 2000` refuses documents with more tokens before anything parses them, with the
  answer configured as `rejection`. Registered documents are not limited. A document with more `#` than
  this is refused too, also if they are in strings.

The size of the body and the number of requests are to be limited by the web server. Uploads need a larger
body than the other requests.

Events
------

| Event                                 | When                                                                            |
|---------------------------------------|---------------------------------------------------------------------------------|
| `graphql.persisted_document.resolved`  | the ID leads to a document                                                      |
| `graphql.persisted_document.not_found` | it does not: unknown, not valid, not the one of the document                    |
| `graphql.persisted_document.ad_hoc`    | a document that is not registered is executed (`log`) or refused (`enforce`, too many tokens) |

Listeners are given a `Overblog\GraphQLBundle\Event\PersistedDocumentEvent`: the request, the schema, the
mode, the ID (the hash of a document sent without ID), the operation name, the name and version of
the client (from the `client_headers`, cut to 255 bytes), whether the operation is refused and why.

When the mode is `log`, the bundle writes unknown IDs and documents that are not registered to the log with
the level "notice": ID or hash, operation name and client, but neither the document nor the variables, which may
contain personal data. This tells which client, in which version, still sends documents: make sure
that all of them send these headers before you rely on it. Everything but the schema and the hash is chosen by the client: check it before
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

### graphql-codegen without the client preset

The plugin `typed-document-node` does not write a manifest. Write it with a script from the documents it
generates, which are the ones the client sends:

```js
// scripts/persisted-documents.mjs, run after graphql-codegen
import { createHash } from 'node:crypto';
import { writeFileSync } from 'node:fs';
import { print } from 'graphql';
import * as generated from '../src/generated.ts';

const manifest = {};
for (const document of Object.values(generated)) {
    // fragments are generated as documents too, only operations are sent
    if (document?.kind === 'Document' && document.definitions.some(({ kind }) => kind === 'OperationDefinition')) {
        const text = print(document);
        manifest[`sha256:${createHash('sha256').update(text).digest('hex')}`] = text;
    }
}
writeFileSync('persisted-documents.json', JSON.stringify(manifest, null, 4));
```

Node.js can import the TypeScript file since the version 22.18, if graphql-codegen writes `import type` (option
`useTypeImports: true`) and no `enum`. Otherwise compile the file first.

Here Apollo Client hashes the document it prints:

```ts
import { createHash } from 'node:crypto'; // in a browser: crypto-hash

new PersistedQueryLink({ sha256: (text) => createHash('sha256').update(text).digest('hex') }); // Apollo Client 4
createPersistedQueryLink({ sha256: (text) => createHash('sha256').update(text).digest('hex') }); // Apollo Client 3
```

The hashes match, and the client can fall back to the document in the modes `allow` and `log`, provided that:

- the script and the client use the same version of `graphql`, another one may print documents differently;
- `__typename` is in the documents. `InMemoryCache` adds it to the documents sent with
  `ApolloClient.query()`, which changes the hash: write it in the `.graphql` files, in every selection
  but the root.
