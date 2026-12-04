Performance
===========

With PHP-FPM every request starts from scratch: the container is booted, the schema is
rebuilt and the query is parsed and validated again. The bundle keeps this per request
work as small as possible:

- types, queries and mutations are declared to the resolvers as constant maps and are
  only instantiated when a query uses them;
- the autoloader of the generated types is registered without instantiating the type generator;
- field definitions of a type are only built for the fields a query actually uses;
- accessors of the default field resolver are resolved once per class.

Nothing has to be configured for the above. The following is optional.

Document cache
--------------

Parsing and validating a query costs more than executing it for most small and medium
queries, and clients usually send the same few documents over and over. The document
cache stores the parsed document between requests and skips the validation rules that only
depend on the schema for documents that already passed them:

```yaml
framework:
    cache:
        pools:
            graphql.document_cache:
                adapter: cache.adapter.apcu
                default_lifetime: 3600

overblog_graphql:
    document_cache:
        pool: graphql.document_cache
        # validation: ~               # true / false, see below
        # lifetime: ~                 # in seconds, null to use the default of the pool
        # max_document_length: 16384  # longer documents are never cached
```

`document_cache: graphql.document_cache` is the short form, `document_cache: false` (the default)
switches it off. It is a feature of the executor of the bundle: it cannot be combined with a
custom `services.executor`.

What is stored, and when:

- A document is stored **the second time it comes** (within 10 minutes). Documents sent once,
  typically with values written in the document instead of variables, only leave a small marker.
- Only documents made of operations and fragments, without syntax or validation errors.
- A stored document takes about 30 times its length (a 16 KB document: around 0.6 MB serialized).
  `max_document_length` bounds a single entry, the pool has to bound their number.
- Entries belong to one build of the container (`container.build_id`): after a deployment,
  nothing validated against the previous schemas, classes or libraries is reused. The cache
  therefore starts empty after each deployment.

Things to know before enabling it:

- **Give it a pool of its own, with a bounded size.** Whoever can send documents decides what
  is stored: a filesystem pool can be filled up, and an APCu segment shared with the other caches
  of the application (the system cache of Symfony uses APCu too) evicts their entries when full.
- A pool that cannot be created or reached (APCu on the command line without
  `apc.enable_cli`, ...) does not prevent from executing documents: they are just not cached, and
  a warning is logged.
- Values written in a document are stored with it, in clear text, in the pool.
- Rules whose result depends on the request still run on every request: `QueryComplexity`
  (it depends on the variables) and every rule added with `DocumentValidator::addRule()`.
  `QueryDepth` and `DisableIntrospection` only depend on the document, their settings are
  part of the cache key.
- The nodes of a document served from the cache have no source and no tokens
  (`$node->loc->source`, `startToken`, `endToken`): positions (`start`, `end`) and error
  locations are the same.

### Fields hidden from some users

What validation says about a document is only reusable when the schema is the same for everybody.
With the `public` option (see [Fields public control](../security/fields-public-control.md)) a
field exists for some users only, so by default (`validation: ~`) the bundle looks at the types:

- no type hides a field with a `public` expression: the result of the validation is cached;
- otherwise only parsing is cached, every document is validated on every request.

`validation: false` forces the second behaviour: use it if the schema differs between requests
in another way (a config processor or a `graphql.type_loaded` listener of yours adding or
removing fields depending on the user). `validation: true` forces the first one: a field hidden
from the current user and requested through a cached document is then left out of the response
instead of being reported as unknown (its resolver is not called, no data is exposed).

Large schemas: compiling the container
--------------------------------------

Building the container (`cache:warmup`, the first request in `dev` after a change) parses every
type definition, processes the configuration of all types and generates one class per type.
With thousands of attribute classes or YAML types this is what takes time and memory. The bundle
keeps both proportional to the size of the schema:

- attribute classes are parsed once, lookups between types, classes and providers are indexed;
- types are generated once per process, and a generated file is only written when its content
  changed: after editing one class in `dev`, one file is rewritten (and OPcache keeps the others);
- generated types are not services: the type resolver gets a single map and creates a type when a
  query needs it. This also keeps the dumped container small, which every `bin/console` call and
  every request without OPcache benefits from;
- the processed configuration of all types is handed to the type generator in a packed form
  instead of being a container parameter.

The last two points changed what application code can see. Both can be switched back:

```yaml
overblog_graphql:
    definitions:
        generated_types_as_services: true
        expose_types_config_parameter: true
```

- **Generated types are no longer services.** They used to be private services tagged
  `overblog_graphql.type`, with their class as id. A service referring to one of them, or a
  compiler pass listing the tag to find them, needs `generated_types_as_services: true`.
  Without it, tag your own type services as before, and use the type resolver (`getSolutions()`,
  `getSolutionOptions()`) or `bin/console graphql:debug` to list the generated ones. The services
  are also registered when the type resolver is not the one of the bundle (see below).
- **The `overblog_graphql_types.config` parameter does not exist any more**, neither for compiler
  passes nor at runtime. If something of yours reads it,
  `expose_types_config_parameter: true` makes it a parameter again for the whole compilation and in
  the dumped container, with the memory that costs on a big schema (it is copied several times
  while parameters are resolved). The parameter is also kept automatically when something refers to
  it as `%overblog_graphql_types.config%` (an argument, a property, a method call, a binding, an
  autoconfiguration rule or another parameter), and when the configuration depends on an
  environment variable. Code calling `$container->getParameter()` cannot be detected: it needs the
  option.

Two more things are visible to code extending the bundle:

- **Resolvers get everything known at compile time in one call** (`setSolutionsLocator()`,
  `setGeneratedTypes()`) instead of one `addSolution()` call per tagged service and generated type.
  Nothing changes for a resolver that is decorated, replaced by a class that does not extend the one
  of the bundle, or extended by a class overriding `addSolution()`: it still gets one `addSolution()`
  call per solution, and the generated types as tagged services.
- **Field definitions are deferred.** Once a type is loaded (after the `graphql.type_loaded`
  listeners ran), calling `$type->config['fields']()` gives one closure per field instead of one
  array per field. Config processors and `graphql.type_loaded` listeners are not concerned: they
  still get plain arrays. Code reading the fields later uses
  `Overblog\GraphQLBundle\Definition\LazyFields::unwrap($type->config['fields']())`, or better
  `$type->getFields()`.

Measured on a schema of 4000 attribute classes (3000 types): cold `cache:warmup` 12.5 s to 2.8 s,
peak memory 174 MiB to 90 MiB, dumped container 12.8 MiB to 1.7 MiB.

Runtime configuration
---------------------

These settings matter at least as much as the code:

- OPcache with `opcache.validate_timestamps=0` in production;
- `composer dump-autoload --classmap-authoritative`;
- [OPcache preloading](https://symfony.com/doc/current/performance.html#use-the-opcache-class-preloading)
  of the Symfony container: class loading is a large share of a short GraphQL request;
- disable the introspection, the profiler and `show_debug_info` in production.
