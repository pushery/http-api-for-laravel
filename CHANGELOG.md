# Changelog

All notable changes to `pushery/http-api-for-laravel` are documented here. The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/), and the project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

A release carries only the sections that have an entry, in this order: `### ⚠️ Breaking`, `### ✨ Added`, `### 🔧 Changed`, `### ⚡ Performance`, `### 🐛 Fixed`, `### 🔒 Security`, `### 🧹 Deprecated`, `### 🗑️ Removed` and `### 📚 Documentation`.

## [0.9.0] - 2026-12-30

### 🐛 Fixed

- **The write after a Precognition request acts.** A request of live validation with the `Idempotency-Key` of the form took the key, and its `204` was kept as the answer. The write that followed got that `204` back as a repeat, with `Idempotent-Replayed: true`, and never reached the controller. A Precognition request takes no key now and needs none.

  **Upgrade:** a route with both middleware lists `HandlePrecognitiveRequests` before `Idempotent`. In the other order the write acts as well, but a Precognition request without a key gets `400`.
- **An `ETag` names the version the answer shows.** Where the row changed between the moment the route read it and the moment the answer was tagged, the answer showed the old version with the tag of the new one, so a `PATCH` with that tag overwrote a change its client had never seen. Such an answer carries no `ETag` now, on a read, on a `POST`, and on a change that shows another model than the one it was held against or that was sent with `If-Match: *`. The tags themselves stay the same.

  **Upgrade:** a decimal or boolean column without a cast can come back from the database in another notation than the request wrote it in. The answer to the `POST` that wrote it then carries no `ETag`, and the next `GET` does. The cast `decimal:2` or `boolean` on the column keeps the tag on both. The cast `string` or a cast class that writes a number does not. The same happens to a date column under a cast with a format, such as `date:Y-m-d`, where the `POST` gives it a time of day. A day without a time keeps the tag.
- **A cursor whose value does not fit its column is refused with `400`** `malformed_request`, and the error names `page[cursor]`. On PostgreSQL such a cursor ended in a reported `500`, on SQLite in a page that did not belong to it. `created_at` and `updated_at` are held to a date as well, and an empty text or a word such as `tomorrow` is no date. For any other column without a cast the database decides: an error it raises over such a value is the same `400`, and SQLite still answers with a page.
- **A validation given the status `429` is answered.** `ValidationException::withMessages([…])->status(429)` made the package throw while it wrote the error. The answer names each field under `rate_limited` and carries `Retry-After: 60`.

## [0.8.3] - 2026-12-18

### 📚 Documentation

- **The picture on the start page keeps `JSON:API` in its text.** The documentation site read `:API` as markup and dropped it from the text of the picture, so a screen reader announced a JSON error.

## [0.8.2] - 2026-12-15

### 🐛 Fixed

- **`HTTP_API_ENABLED=false` lets every request through `NegotiateJsonApi` as well**, as it does through `Idempotent` and `Conditional`. The middleware kept refusing a body in another media type with `415` and an `Accept` header without a JSON:API answer with `406`, which Laravel then answered, while the start page said the switch takes the whole package out of the way.

### 📚 Documentation

- **The start page and the errors page say what each switch leaves running.** With `HTTP_API_ENABLED=false`, `CursorPages` still pages and Laravel answers its `400`. With `HTTP_API_ERRORS=false`, `Conditional` answers its refusals as JSON:API errors like `Idempotent`, and Laravel answers the `415`, `406` and `400` of `NegotiateJsonApi` and `CursorPages`.
- **The table of codes names the refusals of `Conditional`** under `412` and `428`, and `abort(409)` under `409`.
- **The API host is described as the package derives it**: a leading `www.` of `app.url` is left out, and a host that starts with `api.` is the API host itself. The errors page says that the name of a detail starts with a letter and that a placeholder takes no digit.
- **The Boost skill names `meta.detail` and `meta.values`, `FieldDetail::named()`, and the seams `RecognizesApiRequests` and `WritesErrorResponses`.** It told a client to branch on the code alone.

## [0.8.1] - 2026-12-06

### 🐛 Fixed

- **A signed address Laravel refuses is answered as one, no longer with a sentence about a key.** Laravel's `signed` middleware refuses an address whose signature does not hold or whose time has run out with `InvalidSignatureException`, a `403`, and the renderer answered it with the default detail of `forbidden`, "This key may not perform this request.", while a route behind a signed address takes no key. It now answers `forbidden` with the detail `signed_address`, "The signature of this address does not hold, or its time has run out. Ask for a new address.", which the package adds beside the details of the catalog and names in `meta.detail`. An application that declares a detail of that name in `http-api.errors.details` replaces the text, where a name of the catalog stops the boot as before.

## [0.8.0] - 2026-12-05

### ✨ Added

- **An error of a detail the application declares names that detail in `meta`, with the values of its placeholders.** A client told two causes of one code apart only by the text of `detail`. `meta.detail` now holds the name, `account_exists` for instance, and `meta.values` the value of each placeholder of the detail, `{"jurisdiction": "DE", "point": "storage outside the EU"}` for `floor_violation`. A value that fills only a header of the code stays out, and a detail without placeholders has no `values`. A detail of the catalog keeps `meta` as the gateway writes it, with the request id alone, so the application and the gateway still answer the same error the same.

### 📚 Documentation

- **The start page says what a switch does with a value it does not know.** It said that any value other than `false`, `0`, `no` and `off` keeps a switch on. A switch is on for `true`, `1`, `yes` and `on`, a missing or an empty line in the `.env` keeps its default, and any other value stops the boot with an error that names the variable, `HTTP_API_ENABLED` or `HTTP_API_ERRORS`.

## [0.7.0] - 2026-12-01

### 🔧 Changed

- **A 451 answers `unavailable_for_legal_reasons`, and a 501 `not_implemented`.** The gateway's error catalog names both codes now, and the package carries that catalog byte for byte. An `abort(451)` answered 400 `malformed_request` before, which told the client its request was built wrong, and an `abort(501)` answered 500 `internal_error`, which invites the client to send it again. Both new answers say that retrying does not help. The other six statuses symfony/http-kernel 8.2 brings, 402, 408, 416, 417, 424 and 425, keep their answer.
- **A switch whose variable says neither on nor off stops the boot.** `HTTP_API_ENABLED` and `HTTP_API_ERRORS` set to a spelling such as `ture` kept the value the package ships. The boot and `config:cache` now stop with an `InvalidArgumentException` that names the variable, the value as written and every spelling for on and off. A missing or empty line and `empty`, `(empty)`, `null` and `(null)` keep the shipped value, as before.

  **Upgrade:** a host whose `.env` gives one of the two variables another spelling corrects it, or deletes the line to keep the default.

### 📚 Documentation

- **The requirements name the versions the package is tested on.** PHP 8.4.27, 8.5.x and 8.6.x, PostgreSQL 18.7 and MySQL 8.4.13, in the README and on the start page of the documentation.
- **The detail of an invalid field names which placeholders Laravel fills from the request.** `FieldDetail::named()` refuses `:input`, and the page and its docblock now say that `:value` of `gt`, `gte`, `lt`, `lte` and of the `*_if` rules carries the value of another field of the request, which a detail leaves out.

## [0.6.0] - 2026-11-24

### ✨ Added

- **An API whose contract fixes another error format writes it from the package's errors.** Every error response goes through `WritesErrorResponses`, which the package binds to `JsonApiErrorResponses`, the JSON:API document of before. An application binds a writer of its own, for an RFC 9457 problem document on the routes of an API it published before, and writes it from the same errors: each error's code, title and detail, the name of its detail in the new `detailName`, and the headers of the response from `ErrorDocument::responseHeaders()`.
- **An invalid field can answer with a detail the application declares.** A rule whose message is made with `FieldDetail::named()` names a detail declared under `validation_failed` in `http-api.errors.details`, with the values of its placeholders, and the field answers with that detail instead of `default`, so a client learns, for example, that two of an item are left. A value can be a placeholder of Laravel's own message, `:max` for instance, which Laravel fills with a parameter of the rule. `:input` is refused, because no value of the request becomes part of a detail. A detail the code does not have and a value against the rules of the catalog's texts answer with `default`.

### 🐛 Fixed

- **A `401` names the scheme its route authenticates with.** Since 0.4.0 every `401` answered `WWW-Authenticate: Bearer` and asked for a bearer token, also on a route that checks a signature, and the challenge an `abort(401)` gave was replaced. The copy of the gateway's catalog is now the one that writes the header as `{scheme}`: the package fills it with `Bearer`, or with the scheme of the challenge an `abort(401)` gives, and an error of the application's own names it as `JsonApiError::of('unauthenticated', 'signature_invalid', ['scheme' => 'Signature'])`, with a detail it declares under `unauthenticated`. A value that fills a header is letters, digits and hyphens, so `retry_after` takes whole seconds, as the detail of `rate_limited` reads them.
- **A refusal keeps the headers the application gives it.** Since 0.4.0 an HTTP exception answered with only the limit headers of a `429` and the `Retry-After` of a `503`, so a header a middleware sets on its refusal, as `abort_unless($allowed, 403, headers: ['X-Access-Refused' => '1'])` does, was gone from the response. The response now keeps every header of the exception except `Allow`, since a `405` answers as a `404`, `Refresh`, `Retry-After`, which the response writes itself where its status names a wait, and the headers of a body. The catalog's headers and the request id still take precedence.

### 🔒 Security

- **The keys of an idempotent request are kept apart per host.** The default scope named the signed-in user alone, so in an application that tells its tenants apart by their host, a user of each tenant with the same id who sent the same `Idempotency-Key`, path and body got the stored answer of the other tenant back, and the request never ran. `AuthenticatedUserScope` now names the host beside the user. A key stored before the update no longer matches, so a request retried across the update within `http-api.idempotency.ttl` runs once more.

## [0.5.0] - 2026-11-23

### ✨ Added

- **An application declares details of its own under a code of the catalog, in `http-api.errors.details`.** Since 0.4.0 every detail came from the gateway's catalog, so a cause that belongs to one product, an order that has shipped for instance, had no text of its own. `JsonApiError::of('conflict', 'already_shipped')` now answers with a detail the application declares under `conflict`, with the title and headers of the code. A name the catalog has under the code already, and a text against the rules of the catalog's texts, stop the application as it boots, and a value of a placeholder in such a detail follows the same rules. Several causes of one refusal are several errors of one `ErrorDocument`, with or without a field.
- **The catalog carries `locked` and `dependency_unavailable`.** `abort(423)` answers `423` `locked` instead of `500` `internal_error`, and a `503` of a service the application depends on is `JsonApiError::of('dependency_unavailable')`. The copy of the gateway's catalog is the one of the commit that brings both.

### 🔧 Changed

- **A refused page parameter names its case in the detail.** A `page[size]` outside its range is answered with the range and the largest size, and a `page[cursor]` that is not one of the list's with the advice to start again from the first page, where both read the default detail of `malformed_request` before.

### 🐛 Fixed

- **A client error the catalog has no code for answers `400` `malformed_request` instead of `500` `internal_error`.** A client sends a request again after a `5xx`, so `abort(410)` had a client repeat a request the application had refused. Of Symfony's HTTP exceptions, `GoneHttpException` and `LengthRequiredHttpException` have no code of their own in the catalog.

### 📚 Documentation

- **The documentation says what Scramble needs to describe a to-many relationship of a JSON:API resource as a list.** Scramble reads whether a relationship is one or many from the model of the resource, so a resource outside Laravel's naming convention names its model with a `@mixin` tag. Where Scramble cannot place the model, it describes every relationship that `$relationships` names by its resource as a single identifier.

## [0.4.0] - 2026-11-22

### ⚠️ Breaking

- **Every failure of an API request is a JSON:API error from the error catalog the gateway shares, not a problem document.** The response is `{"errors": [...]}` in `application/vnd.api+json`, each error with `status`, `code`, `title`, `detail`, a `source` where an input caused it and the request id in `meta.request_id`. Titles and details come from the gateway's `errors/codes.json`, a copy of which the package carries, never from the message of an exception: `abort(403, '…')` and a refused authorization answer with the catalog's detail, and a validation names each invalid field in `source`, a member of the body by its JSON pointer and a field of the query by its parameter, without Laravel's message. A known path asked with another method answers `404` without `Allow`, a status the catalog has no code for answers `500` `internal_error`, and a response carries no header beside the catalog's, the request id, the limit headers of a throttled request and the `Retry-After` of the maintenance mode. **Upgrade:** a client branches on `code` instead of `type`.
- **`ProvidesErrorDocument` replaces `ProvidesProblem`, and `Problem`, `ProblemRenderer`, `NamesProblems` and `CatalogLanguage` are gone.** The catalog decides every code, title and detail, so an application no longer names documents of its own. `RecognizesApiRequests` and `ConfiguredApiRequests` moved from `Pushery\HttpApi\Problems` to `Pushery\HttpApi\Errors`. **Upgrade:** an exception of the application returns an `ErrorDocument` of errors made with `JsonApiError::of()` from a code of the catalog, and an import of the two moved classes names the new namespace.
- **The configuration section `problems` is `errors`, and `when_json_is_expected` ships `false`.** `type_base` and `www_authenticate` are gone, `HTTP_API_PROBLEMS` is `HTTP_API_ERRORS`, and `HTTP_API_PROBLEM_TYPE_BASE` is gone. A request that expects JSON outside the API keeps Laravel's own answer unless the setting is `true`. **Upgrade:** a published `config/http-api.php` is published again or edited by hand, and a `.env` that sets `HTTP_API_PROBLEMS` sets `HTTP_API_ERRORS`.
- **The package ships no translations.** The titles and details of the catalog are English, as the gateway's are, so the catalogs in seven languages, the tag `http-api-lang` and the `Content-Language` header are gone. **Upgrade:** a published copy under `lang/vendor/http-api` can go.
- **The refusals of the idempotency middleware answer with the codes and details of the catalog and name the key's header in `source.header`.** A missing or malformed key is `400` `malformed_request` with the detail `idempotency_key_missing` or `idempotency_key_malformed`, a running request is `409` `request_in_flight` with `Retry-After`, the seconds until the first request's hold on the key runs out, an answer that could not be kept is `409` `conflict` with `idempotency_answer_not_kept`, the same key with another request is `422` `validation_failed` with `idempotency_key_reused`, and a key the store does not take is `500` `internal_error` instead of `503` with `Retry-After`. A client tells the two `409` apart by their code. **Upgrade:** `IdempotencyRefusal::$problem` is `$reason`, with the same names, `$status` is gone, and `IdempotencyRefusal::inFlight()` takes the seconds to wait.
- **A request belongs to the API by its host, and no path prefix is shipped.** The package recognized an API request by the prefix `api`, and by a host only where `http-api.problems.hosts` named it. It now recognizes every request to the API host, `api.` before the host of `app.url` without a leading `www.`, or the host `HTTP_API_HOST` names, and `http-api.errors.route_prefixes` ships empty. **Upgrade:** an API that still answers under `/api` moves to its host, or names `api` in `http-api.errors.route_prefixes` of the published configuration; until then a failure there gets Laravel's own answer.

### ✨ Added

- **`NegotiateJsonApi` holds a route to the content negotiation of JSON:API 1.1.** A body in another media type, with a media type parameter other than `profile` or asking for an extension through `ext` is refused with `415`, and an `Accept` header that admits no JSON:API answer with `406`, both as errors of the catalog.
- **Every error names the id of its request, in `Request-Id` and in `meta.request_id`.** Behind the gateway it is the id the gateway sent as `Frontline-Request-Id`, so the client, the gateway's log and the application's error name the same request; without the gateway, each request gets a new UUID of version 7.
- **`Conditional` holds every change of a resource to the version the client read, with the conditional requests of RFC 9110.** An answer of `200` or `201` that shows a model carries the model's entity tag in `ETag`, made from its row as the database holds it and signed with the application key, so one tag holds for every representation of the resource and every change that reaches the database changes it. A `GET` whose `If-None-Match` names the tag is answered with `304`, a `PATCH`, `PUT` or `DELETE` whose `If-Match` names an older version with `412` `precondition_failed`, and one without `If-Match` with `428` `precondition_required`, both naming the header in `source.header`. The comparison and the change run in one transaction that locks the resource's row, so of two changes made against the same version the second is refused instead of undoing the first. A model whose version is one column implements `HasEntityVersion`, and behind `Idempotent` a retried change gets the first answer and its tag back. The middleware is given to a route, so nothing changes where it is not.
- **`CursorPages` pages a JSON:API list with `page[cursor]` and `page[size]`, with `links.next` and `links.prev` instead of page numbers.** A request without `page[size]` gets `http-api.pagination.size` items, 20 by default, and a size above `http-api.pagination.max_size`, 100 by default, is refused, as are a size that is no whole number from one up and a cursor that is not one of the list's: each with `400` `malformed_request` and the parameter in `source.parameter`, never with a first page. The model's key is ordered by last unless the query orders by it already, so rows with the same sort values are neither skipped nor repeated between pages, and the links keep every other parameter of the request. `HTTP_API_PAGE_SIZE` and `HTTP_API_MAX_PAGE_SIZE` set the two numbers. The pages come from Laravel's cursor paginator, which `composer.json` now suggests as `illuminate/pagination`.
- **A refusal of `spatie/laravel-query-builder` is answered as JSON:API errors that name the parameter.** A filter, a sort, an include, a field or an append the route does not declare answers `400` `malformed_request` with one error per parameter the refusal names in `source.parameter`, `filter[color]`, `sort`, `include`, `fields[orders]` or `append`, instead of a bare `400`, and the query builder's message, which lists what the route allows, stays out of the answer. The package does not require the query builder: `composer.json` suggests it, and where it is not installed nothing changes.

### 🔧 Changed

- **A key whose first request never answers stays refused to another request.** The record of a running request lived for `in_flight_ttl`, and once its process had died midway the key went to whichever request came next, another body under it included. The record now lives for `ttl` like an answer: another request under the key is refused with `422`, and the same request takes the key over once `in_flight_ttl` has passed. A record written before this release still runs out after its `in_flight_ttl`.

## [0.3.0] - 2026-11-20

### ✨ Added

- **A document the package writes itself is titled in the locale of the application and names its language.** The title of its status comes from the package's catalogs in English, German, Spanish, French, Italian, Dutch and Portuguese, and `Content-Language` names the language the title and the detail are written in. A regional locale reads the catalog of its language, and a locale without a catalog is answered in English. Neither Laravel nor the package sets the locale from `Accept-Language`: the page of the problem documents shows the middleware an application adds to answer each client in its language.
- **The application names the documents the package writes itself.** `NamesProblems`, where an application binds it, receives each document the package writes for a validation, a missing authentication, an HTTP exception or an exception nobody anticipated, together with the failure, and returns the answer with the application's own `type`, `title` and members such as a stable `code`. A problem an exception provides through `ProvidesProblem` does not pass through it, and without a binding every document stays as it was.
- **`PruneExpiredIdempotencyKeys` deletes the expired keys from a database or a file store.** Both stores delete an expired key only when that key is read again, and a client sends every new request under a new key, so the rows or files of past keys stayed for good, each with the answer it kept. Scheduled once a day with `Schedule::call(PruneExpiredIdempotencyKeys::class)->daily()`, it deletes the row of every expired key from the table of the store the keys are kept in, a thousand rows to a statement, or every expired file under the directory of a file store, and does nothing on any other store. A file store names a file by the hash of its key, so there the expired file of any key goes, which the store already treats as missing.

### 🐛 Fixed

- **The problems of the idempotency middleware name the header the API reads.** With `http-api.idempotency.header` set to another name, such as `X-Idempotency-Key`, every one of them still asked for an `Idempotency-Key` header, which the middleware did not read, so a client that followed the advice was refused again. Their details name the configured header now, in every catalog, and the German titles name the idempotency key as the other languages do, `Idempotenzschlüssel fehlt` in place of `Idempotency-Key fehlt`. The setting and `max_key_length` are documented in the configuration file and on the idempotency page. **Upgrade:** a catalog published under `lang/vendor/http-api` keeps its own lines; write `:header` where one of them names the header.
- **A `QUERY` request passes the idempotency middleware untouched, as a `GET` does.** The middleware kept its own list of safe methods, and `QUERY` was missing from it: a search sent with a key took the key, its answer was replayed, and the next search under the same key with another body was refused with `422`. It asks the request now, so every method HTTP calls safe passes: `GET`, `HEAD`, `OPTIONS`, `TRACE` and `QUERY`.
- **An answer whose body is no valid UTF-8 is replayed from a database store.** The database store writes the record into a text column, which PostgreSQL and MySQL refuse for such bytes, so an answer in Windows-1252, for one, was never kept there: the failure was reported on every such write, and every repeat was answered with `409`. The middleware keeps such a body as base64 now, a third larger, and replays it byte for byte. A body in UTF-8 is kept as it was.
- **A store that refuses to keep an answer is reported, as one that throws on the write is.** memcached refuses an item above its item size by returning false rather than throwing, and every repeat of such a request was answered with `409` while the application's error reporting heard nothing of it. A refusal is reported now as an `AnswerNotKept` that names the store and the size of the body it was to keep.
- **A store that takes no key is answered with `503` and reported, not with the `409` of a request nobody runs.** A Redis under `noeviction` that has filled up refuses every write, through phpredis without an exception, and the middleware read that as a key another request held: every write under a key was answered with `409` and asked to be sent again, and nothing was reported. Such a request is answered with `503` now, with `Retry-After: 30` and the problem type `idempotency-key-not-taken`, in every catalog, and does not act, and a `KeyNotTaken` that names the store is reported. A record found under the key is answered with `409` as before.
- **Under Laravel Octane, the problem documents follow the configuration of the request.** The renderer the package hands the exception handler read its switches and settings from the application the package was booted with, while Octane runs each request with a configuration of its own, so a value set for a request, `http-api.problems.enabled` or `http-api.problems.hosts` for one, never reached its documents. They are read from the configuration of the request now, as the idempotency middleware reads its own.
- **A refused request keeps its own answer when the store throws while its key is freed.** The middleware frees the key of an answer of `400` or more, and a store that threw on that, a Redis that could not be reached for one, replaced the route's answer, the `422` of a validation for one, with a `500`. The failure is reported now and the client gets the route's answer. The key stays taken until `in_flight_ttl` runs out, so until then a repeat is answered with `409` and the corrected request with `422`.
- **A key with a line feed at its end, inside its quotes, is refused as malformed.** The middleware trims the header before it takes the quotes off a structured-field string, so a line feed inside the quotes stayed in the key, and the check for printable ASCII let it through: its pattern ended on `$`, which also matches before a final line feed. Such a key is answered with the problem document of a malformed key now, as any other character outside printable ASCII is.

### 🗑️ Removed

- **`Support\TableLookup` and `Support\MigrationLocks` are no longer shipped.** Both are helpers for the migrations of a package, and this one ships no migration and looks up no table, so nothing in it called either. The provider no longer loads a routes file, since the package registers no route of its own. **Upgrade:** an application that calls one of the two classes copies it from the 0.2.0 release into its own namespace.

### 📚 Documentation

- **The advice on the store for the keys names the condition that decides.** It is a store every process and server of the API shares and that outlasts the request: redis, database or dynamodb, and the file store where a single server answers the API. The array store, which forgets its keys with the request, is no longer named as one, and the file store is no longer said to lack an atomic `add()`, which Laravel's keeps.
- **The advice names every way a store loses a key before `ttl`.** Beside eviction, which memcached does too unless it runs with `-M`, a key goes when `cache:clear` or `optimize:clear` flushes its store, a Redis store with the whole database of its connection, and when the store restarts without persistence. The keys belong in a store of their own, a Redis connection and database no other store uses, with `noeviction` and `appendonly yes`, or a database store with a table of its own, and memcached is no longer recommended.
- **The idempotency page warns that a kept answer lies unencrypted in the store.** An answer is kept as it was sent, body and headers, for `ttl`, so whoever can read the store, a backup of its database or a shared Redis, reads it there. A route whose answer carries a secret the client sees only once, such as a new API token or recovery codes, does not take the middleware, unless the store is guarded like the database itself.
- **The start page shows the package at work.** An order sent a second time under its `Idempotency-Key` gets the first answer back, marked `Idempotent-Replayed: true`, and an order the API refuses is answered as a problem document. Both requests and their answers stand under the picture as text too, where a reader can enlarge, search and copy them.
- **The advice warns against a store of the `failover` driver.** When one of its stores throws, a Redis that cannot be reached for one, it takes the keys in the next store, which never saw the keys taken before, so a repeat acts a second time, and once the chain reaches `array`, every repeat does. The idempotency page, the configuration file and the Boost skill name a single store for the keys.
- **The examples of a route run where they are pasted.** They wrote `/api` into the path and named no file, and in `routes/api.php`, where Laravel puts `/api` in front of every path, such a route answers `/api/api/orders`. They name the file now and write the path as it stands there. The example of the `optional` parameter authenticates the request first, as every route with the middleware has to, the resolver of a scope declares its namespace and names its file, `app/Http/ApiKeyScope.php`, and the idempotency page and the page of the problem documents say where a binding goes: the `register` method of a service provider.
- **The documentation says that a request expecting JSON gets a problem document on every route.** The installation named only requests under `/api`, while a request that expects JSON gets one on any route, a form a page sends from its own scripts to a web route among them, and so does a request that asks for `application/problem+json`, in place of Laravel's own JSON and its `message`. The start page names all three, and the page of the problem documents, the configuration file, the README and the Boost skill name `http-api.problems.when_json_is_expected`, which set to `false` keeps Laravel's answer on the routes outside the API.
- **The README names the databases Laravel Cloud runs and claims no more.** Its requirements said the package was tested on PostgreSQL and MySQL 8.4 and concluded that it would run on Laravel Cloud without further setup. A run against a database server in a test lane is no run on Laravel Cloud's serverless Postgres, so the sentence keeps the fact and drops the conclusion.
- **The PHP examples import every class they name.** An example that opens with `use` lines is the head of a file a reader copies, and a class those lines leave out resolves in the namespace of that file: `extends RuntimeException` in a file under `namespace App\Exceptions;` asks for `App\Exceptions\RuntimeException`. The exception an application declares for itself on the problems page and in the Boost skill imports `RuntimeException` now, and the binding of `NamesProblems` imports `Throwable`.

## [0.2.0] - 2026-11-11

### ✨ Added

- **An API on a host of its own gets problem documents without a path prefix.** `http-api.problems.hosts` names the hosts whose every request belongs to the API, such as `api.example.com`, so a failure there is answered as `application/problem+json` without a prefix and without the request asking for JSON. An application whose routes know their API better binds its own `RecognizesApiRequests`, which the package then asks instead of the prefixes and the hosts.

### 🔧 Changed

- **The two switches read their rule from the package, so a fix to it reaches a published config.** `config/http-api.php` spelled out how a value of the `.env` turns them on or off, and a host that published the file kept that rule as it was on the day it published it, so a later fix to the rule, such as the one for an empty `.env` line, never reached the copy. The config calls `EnvSwitch::read()` now, and the rule ships in `src/Support/EnvSwitch.php`: `false`, `0`, `no` and `off` switch off, `true`, `1`, `yes` and `on` switch on, trimmed and in any case, and anything else keeps the value the package ships. **Upgrade:** in a published copy, replace the expression of each once with its call and import the class: `enabled` with `EnvSwitch::read(env('HTTP_API_ENABLED'), true)` and `problems.enabled` with `EnvSwitch::read(env('HTTP_API_PROBLEMS'), true)`, and `use Pushery\HttpApi\Support\EnvSwitch;` at the top.

### 🐛 Fixed

- **An empty `HTTP_API_ENABLED=` or `HTTP_API_PROBLEMS=` keeps the switch on.** An empty line, as copying a template of a `.env` leaves one, switched the package or its problem documents off without a word, while a missing line kept them on. Only `false`, `0`, `no` and `off` switch them off now, in any case and with spaces around them.

## [0.1.0] - 2026-11-08

### ✨ Added

- **`Idempotent`, the `Idempotency-Key` of draft-ietf-httpapi-idempotency-key-header for Laravel.** A write under a key acts once: a repeated request gets the first answer again with `Idempotent-Replayed: true`, the same key with another request is refused with `422`, a request while the first one runs with `409`, and a missing or malformed key on `POST` and `PATCH` with `400`. The request's fingerprint covers its method, path, query, body, form fields and files. Only an answer below `400` is kept, so a corrected request goes through under the same key. A key belongs to the scope `ResolvesIdempotencyScope` names, the signed-in user by default, and is taken for `in_flight_ttl` while its first request runs and kept for `ttl` afterwards. An answer the store cannot hold, and a streamed answer or a file download, still reaches the client, and its key stays used for `ttl`: a repeat is answered with `409` instead of acting a second time.
- **Problem documents, RFC 9457.** `Problem` answers as `application/problem+json`, and `ProblemRenderer` turns the failures of an API request into one: a validation into `422` with its `errors`, an unauthenticated request into `401` with the `WWW-Authenticate` header RFC 9110 requires, an HTTP exception into its status and headers with the message it was thrown with as `detail`, an exception implementing `ProvidesProblem` into its own document, and anything else into a `500` that says nothing about itself. A response an exception carries is kept as it is. A page that is no API page is left as Laravel renders it.

[Unreleased]: https://github.com/pushery/http-api-for-laravel/compare/v0.9.0...HEAD
[0.9.0]: https://github.com/pushery/http-api-for-laravel/compare/v0.8.3...v0.9.0
[0.8.3]: https://github.com/pushery/http-api-for-laravel/compare/v0.8.2...v0.8.3
[0.8.2]: https://github.com/pushery/http-api-for-laravel/compare/v0.8.1...v0.8.2
[0.8.1]: https://github.com/pushery/http-api-for-laravel/compare/v0.8.0...v0.8.1
[0.8.0]: https://github.com/pushery/http-api-for-laravel/compare/v0.7.0...v0.8.0
[0.7.0]: https://github.com/pushery/http-api-for-laravel/compare/v0.6.0...v0.7.0
[0.6.0]: https://github.com/pushery/http-api-for-laravel/compare/v0.5.0...v0.6.0
[0.5.0]: https://github.com/pushery/http-api-for-laravel/compare/v0.4.0...v0.5.0
[0.4.0]: https://github.com/pushery/http-api-for-laravel/compare/v0.3.0...v0.4.0
[0.3.0]: https://github.com/pushery/http-api-for-laravel/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/pushery/http-api-for-laravel/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/pushery/http-api-for-laravel/releases/tag/v0.1.0
