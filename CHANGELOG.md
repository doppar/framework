# Release Notes

## v4.13.1 - 2026-12-31

* Fix hasTable() aborting PostgreSQL transactions when a table is missing by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/448
* Fix multipleChoice() crashing with a default answer by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/449

## v4.13.0 - 2026-12-25

* Share one base class between the query builder and the entity builder by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/438
* Fix query builder, entity builder, ORM and temporal query bugs by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/439
* (feat) Add having() and havingRaw() to the query and entity builders by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/440
* Add join shortcuts, multi-condition joins, firstOrAbort() and findOrAbort() by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/441
* Add embedSum(), embedAvg(), embedMin() and embedMax() by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/442
* Add browse() for pagination without a total count by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/443
* Add subqueries to whereIn(), whereExists() and whereColumn() by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/444
* Add orWhereRaw(), orHaving() and orHavingRaw() by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/445
* Accept several columns in groupBy() by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/446
* Add union() and unionAll() by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/447

## v4.12.0 - 2026-12-23

* (feat) Remove make:auth in favor of doppar/foyer by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/436
* Discover package launchers automatically by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/437

## v4.11.3 - 2026-12-23

* fix: resolve aliases registered by ghost-loaded launchers by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/435

## v4.11.2 - 2026-12-16

* Quote reserved words in migrations and queries, fix PostgreSQL upsert by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/433
* Prevent mass-assigned primary keys from overwriting other rows by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/434

## v4.11.1 - 2026-12-15

* Rebuild the route cache from the route files in route:cache by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/430
* Fix cached closure routes and two-factor calls without a pending login by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/431
* Fix validation bypass through uploads, file rules and cookie encoding by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/432

## v4.11.0 - 2026-12-15

* Move error handling into the doppar/faultline package by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/428
* Allow stateful sessions on stateless API paths by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/429

## v4.10.0 - 2026-12-05

* Fix raw ORDER BY / GROUP BY values being bound before WHERE values by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/416
* Fix SQL injection through the operator in nested whereLinked() by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/417
* Fix relation existence subqueries joining on the wrong keys and self-referencing tables by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/418
* Fix selectRaw() double-quoting string values and corrupting special characters by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/419
* Fix ifNotExists() dropping its callback, and accept a callback in absent() and orAbsent() by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/420
* Fix embedCount() matching counts by primary key instead of the relation's local key by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/421
* Fix paginate() and cursorPaginate() trusting raw page, cursor and per-page input by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/422
* Fix distinct() with raw ORDER BY and keep joins, limit and offset by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/423
* Store explicitly null attributes on insert instead of falling back to column defaults by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/424
* Add hold() and freeze() row locks to the entity builders by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/425
* Make getConnection() and view() use the connection chosen with DB::connection() by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/426
* Always return a list of rows from DB::query() by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/427
* Add Inertia support to frontend:install, accept X-XSRF-TOKEN, and fix built chunk URLs by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/415

## v4.9.4 - 2026-11-25

* Fix template, view, error page, config and cast bugs by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/414

## v4.9.3 - 2026-11-24

* fix(entity): validate operators, JSON paths and identifiers interpolated into queries by [@abdulmajidcse](https://github.com/abdulmajidcse) in https://github.com/doppar/framework/pull/409
* perf(entity): build lazily fetched models directly instead of through the container by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/410
* fix(console): hide unused speculative preconnection notices in server start command by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/412
* fix(entity): stop exists() from applying LIMIT 1 to the caller's query by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/413
* ci: test on PHP 8.6 and require nesbot/carbon ^3.14 by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/411

## v4.9.2 - 2026-11-16

* fix(entity): validate write column names and pivot keys in the entity builders by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/407
* fix(entity): make insertMany() validate all rows up front and run its chunks in one transaction by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/408

## v4.9.1 - 2026-11-13

* perf: optimize request routing and dependency resolution by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/403
* fix: align Carbon timezone and datetime precision handling by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/404
* fix: complete datetime boundary and microsecond consistency by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/405
* fix(session): follow-ups to the database session driver by [@abdulmajidcse](https://github.com/abdulmajidcse) in https://github.com/doppar/framework/pull/406

## v4.9.0 - 2026-11-11

* feat:  Rewrite sessions as a lazy, store-based layer by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/398
* fix(http): make request/response handling consistent end to end by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/399
* fix(security): harden redirects, error views and debug output by [@abdulmajidcse](https://github.com/abdulmajidcse) in https://github.com/doppar/framework/pull/401
* fix: correct old input, validation rules, route lookups and error responses by [@abdulmajidcse](https://github.com/abdulmajidcse) in https://github.com/doppar/framework/pull/402
* feat(session): add a database session driver and logout from other devices by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/400

## v4.8.4 - 2026-10-31

* Fix vendor:publish dumping all assets for unknown tags by [@xentixar](https://github.com/xentixar) in https://github.com/doppar/framework/pull/396

## v4.8.3 - 2026-10-31

* Session Interface Contract instead of concrete Session class by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/381
* Add a Contract for Password Hashing Services by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/382
* Add a Contract for Encryption Services by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/383
* Add a Contract for Request Abortion Services by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/384
* Add a Contract for Mail Services by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/385
* Add a Contract for Storage Services by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/386
* Add a Contract for URL Generation Services by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/387
* Address review: accept mixed in isValid, resolve url() via contract, reset builder state by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/388
* Introduce a string service contract by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/389
* Introduce a signal bus contract by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/390
* Fix save() leaving the model dirty after a quiet save by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/391
* Fix save() leaving the model dirty after an insert by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/392
* Fix StringService edge cases: mask, isPalindrome, random, truncate and more by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/393
* Fix validator regex alternation, array input 500s and duplicated errors by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/394
* Fix whereIn/orWhereIn with empty lists, qualify OR columns, add whereNotIn to the query builder by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/395

## v4.8.2 - 2026-10-26

* Honor overridden query() on instance calls to the model by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/380

## v4.8.1 - 2026-10-19

* Fix SQL injection via unvalidated table, view and column identifiers by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/379

## v4.8.0 - 2026-10-18

* Optional relationship keys and typed relation classes by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/377
* (feat) Create and save records through relationships by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/378

## v4.7.1 - 2026-10-17

* Fix temporal lookups that bring back deleted records by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/372
* Fix: Temporal diff() incorrectly compares cast values as strings by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/373
* Fix: Temporal orWhere() filtering accepts every model by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/374
* Fix: Suspended child contexts survive after their parent ends by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/375
* Fix: Context-ending listener failures can mask the original application failure by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/376
* (feat) Branchable temporal records with explainable history by [@abdulmajidcse](https://github.com/abdulmajidcse) in https://github.com/doppar/framework/pull/367

## v4.7.0 - 2026-10-17

* Fix withoutHook() and add withHooks() for bulk queries by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/369
* Freeze #\[Immutable\] services registered with a closure or instance() by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/370
* Clearer errors for frozen services by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/371

## v4.6.0 - 2026-10-16

* (feat) Application: Go-style defer() for guaranteed cleanup by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/365
* (feat) deliver domain notifications only after a transaction commits by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/366
* (feat) Request-scoped lifecycle and context propagation by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/368

## v4.5.2 - 2026-10-12

* Fix: Encryption ignores APP_KEY from env.toml and silently uses a public test key by [@abdulmajidcse](https://github.com/abdulmajidcse) in https://github.com/doppar/framework/pull/364

## v4.5.1 - 2026-10-11

* Drop pre-8.5 PDO MySQL constant fallbacks and tidy migrate:temporal output by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/356

## v4.5.0 - 2026-10-09

* Fix: query builder treats column names like date/time as callbacks by [@abdulmajidcse](https://github.com/abdulmajidcse) in https://github.com/doppar/framework/pull/353
* (feat) ORM: soft deletes via #\[SoftDeletes\] by [@abdulmajidcse](https://github.com/abdulmajidcse) in https://github.com/doppar/framework/pull/354
* Fix callback conditions in present() ifExists() being dropped or rewritten and add whereNotIn() to the Entity builder by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/355

## v4.4.0 - 2026-10-03

* server:start: Doppar banner and per-request log with execution time by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/346
* (feat) Container: using() for temporary, self-restoring overrides by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/348
* Migrations: rollback, reset, refresh, status, db:wipe, pretend, locking and transactional runs by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/347
* Collection: bug fixes, dot notation, multi-key sorting, 21 new methods, higher-order proxies by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/352
* Cache: rate limiting fixes, Redis/prefix safety, Cache::store(), Cache::tags() by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/351
* Pool console: full signature syntax, original exceptions, and resilient command discovery by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/350
* (feat) Routing: route parameter constraints by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/349

## v4.3.0 - 2026-10-02

* Refactor big-data processing trait, add chunkById(), remove Fiber variants by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/343
* (feat) Add blank, filled, with, rescue, retry and benchmark helpers by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/344
* Migration builder: table-level indexes, column modifiers, drop/rename/change, and fixes by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/345

## v4.2.0 - 2026-09-28

* Make PresenterBundle directly returnable as a JSON API resource by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/342
* (feat) Router: compile controller actions into cached "action plans" instead of using Reflection on every request by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/341

## v4.1.1 - 2026-09-26

* Pull request template file change and use latest version in action file by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/336
* Add Router::pushGlobalMiddleware() so launchers can register global middleware by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/337
* remove ErrorHistoryRecorder class from skeleton by adding it in framework by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/338
* Fix Paginator prev/next links leaking merged request input into URLs by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/339
* Fix cron:run and the scheduler: non-blocking background tasks by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/340

## v4.1.0 - 2026-09-25

* Fix: Request State Isolation in Persistent Workers by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/330
* fix: correct facade [@method](https://github.com/method) docblocks so PHPStan passes by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/334
* Extract auth into Authable base class by [@sanzgrapher](https://github.com/sanzgrapher) in https://github.com/doppar/framework/pull/333

## v4.0.1 - 2026-09-20

* fix: error page paths on Windows by [@rrr63](https://github.com/rrr63) in https://github.com/doppar/framework/pull/329

## v4.0.0 - 2026-09-19

* merged with master by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/290
* merged with master (#290) by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/291
* Introduce Doppar 4.x Application Skeleton by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/289
* Rename ServiceProvider to ServiceLauncher by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/292
* Redesign Error Page for 4.x Version by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/293
* Remove CastToDate for 4.x by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/294
* Relocate Framework Attributes for 4.x by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/295
* Prompt for launcher selection in vendor:publish by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/297
* Migrate Mailer from PHPMailer to Symfony Mailer (Doppar 4.x) by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/298
* session regenerate after successfull login: by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/299
* fix: mass-assignment on update: by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/300
* fix: SQL identifier injection by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/302
* fix: Route response()->view() through the Odo rendering engine by [@rrr63](https://github.com/rrr63) in https://github.com/doppar/framework/pull/301
* fix : cross-platform absolute path handling in base_path() by [@rrr63](https://github.com/rrr63) in https://github.com/doppar/framework/pull/303
* feat: add attribute-based DTO validation by [@rrr63](https://github.com/rrr63) in https://github.com/doppar/framework/pull/304
* fix: base_path() ambiguity crashes Router::getControllerClasses() on getPrefixesPsr4() by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/305
* Fix #4 done: path traversal in Storage by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/306
* Fix #5 encryption — APP_KEY decode bug + move to AEAD by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/307
* Fix #9 after_created hook ordering by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/308
* Fix Model::__get() swallowing \\Throwable by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/309
* resolve terminating callback dependencies via container by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/310
* fix: enforce enum column values on Postgres and SQLite by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/311
* fix: Schema::table() generated CREATE TABLE instead of ALTER TABLE on every driver by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/312
* Fix: DI resolution-order bug by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/313
* base path is now injected via the constructor, no global BASE_PATH constant by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/315
* refactor: Router depends on GatewayInterface instead of extending Kernel by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/314
* Environment configuration switches from .env to env.toml by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/316
* Fix 2FA QR code generation for chillerlan/php-qrcode v6 by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/317
* Redesign the 4.x welcome page across all frontend install stubs by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/318
* welcome page related change unit test issue fix: by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/319
* finalize the doppar 4.x version welcome page by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/320
* readme.md updated for 4.x version: by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/321
* Separate Request::capture() from superglobal reads by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/322
* fix: Harden Support\\File against path traversal and spoofed MIME types by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/323
* Detect real file content for the mimes validation rule by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/324
* Bump dev master 3.x to 4.x by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/325
* readme.md updated by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/326
* README.md updated by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/328

## v3.26.6 - 2026-07-24

* Add model helpers for clearing and reloading cached relationships by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/288

## v3.26.5 - 2026-06-16

* fix collection first() and null-key existence handling by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/287

## v3.26.4 - 2026-06-04

* Fix many-to-many embedCount() when multiple relations are eager loaded by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/286

## v3.26.3 - 2026-05-21

* Fix lazy bindToMany relation caching to match eager-loaded collections by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/285

## v3.26.2 - 2026-05-16

* Add real MySQL and PostgreSQL coverage for ORM query and relationship test suites by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/284

## v3.26.1 - 2026-05-09

* Fix: Normalize console generator paths across cross platform by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/283

## v3.26.0 - 2026-05-08

* Add ghostable providers for lazy-loading framework services by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/282

## v3.25.3 - 2026-05-06

* Fix: per-request singleton state leakage in worker mode by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/275
* Fix: Normalize the error paths onto real Response objects by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/276
* Fix: Stop using the shared singleton response object as the mutable envelope for route results by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/277
* Fix: Make JsonResponse use a single response body source by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/278
* Fix: Make Response body contract explicitly nullable by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/279
* Harden response lifecycle consistency and add lifecycle regression coverage by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/280
* Deleted InteractsWithInsightErrorTracking after changing error lifecyle by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/281

## v3.25.2 - 2026-05-04

* Track Insight 404/HttpException errors from abort flow by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/273

## v3.25.1 - 2026-05-02

* Fix: storage:link cross-platform support by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/272

## v3.25.0 - 2026-05-01

* fix: resolve background command argument parsing, config cache race condition, pid capture, and add per-job log control by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/270
* Add broad console command test coverage by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/271

## v3.24.0 - 2026-04-30

* Add explicit request termination lifecycle and terminable dispatch result by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/268
* Fix logger context output for helper and facade logging by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/269

## v3.23.0 - 2026-04-29

* remove cache user version from authenticate class: by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/264
* adding proper error message if user use reserved keywords of model: by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/265
* Improve cron:list output with schedule timing and runtime constraints by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/266
* Add throttle enforcement for second-based cron schedules by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/267

## v3.22.0 - 2026-04-28

* adding htmx support by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/262
* Improve CacheStore correctness, add cache() helper by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/263

## v3.21.2 - 2026-04-28

* split the bootstrap scaffold into language-specific stubs by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/261

## v3.21.1 - 2026-04-27

* Always scaffold frontend welcome pages through layouts/app.odo.php by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/259

## v3.21.0 - 2026-04-26

* Add first-class Vite frontend scaffolding for React, Vue, Svelte, and Tailwind by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/258

## v3.20.2 - 2026-04-25

* Improve thin-coverage test areas by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/253
* Fix multi-connection ORM state handling and prevent non-column attribute leaks by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/254
* fix: relation loading forces related models onto the parent/builder connection by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/255
* Fix eager-loaded relations across multiple database connections by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/256
* Fix temporal migrations for models on non-default database connections by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/257

## v3.20.1 - 2026-04-24

* fix: remove all deprecations and php notices and warnings from unit test by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/247
* Entity model namespace remove and \\ added for some classes: by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/248
* Readme.md updated by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/249
* Add comprehensive Temporal ORM test coverage by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/250
* remove User model dependencey from framework core code by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/251
* change config() method return type to mixed: by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/252

## v3.20.0 - 2026-04-16

* Adding some missing unit test by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/242
* adding missing unit test for or* query by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/243
* Deprecate CastToDate in favor of attribute cast system by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/244
* feat: Add #\[Computed\] attribute for virtual model properties by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/245
* Fix redundant instantiations and uncached reflection in model internals by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/246

## v3.19.0 - 2026-04-14

* (feat) Attribute-driven model casting by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/240
* feat: Observable Model Properties (#\[Watches\] attribute system) by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/241

## v3.18.1 - 2026-04-07

* fix: resolve Builder::create() crash when chaining after withoutHook() by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/239

## v3.18.0 - 2026-04-05

* (feat) Temporal  Time Travel ORM using #\[Temporal\] Attribute by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/238

## v3.17.0 - 2026-04-04

* adding some new validation rules by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/236
* feat(validation): introduce custom Bind rule system by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/237

## v3.16.3 - 2026-04-01

* fix: error message not showing in browser issue for some cases: by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/235

## v3.16.2 - 2026-03-25

* performance bottlenecks by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/233
* delete pull-request.md by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/234

## v3.16.1 - 2026-03-15

* Error Message Exception Improvement for json response by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/232

## v3.16.0 - 2026-03-15

* reduce glob and disk reads for config initialization by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/230
* feat: add #blank, #solo, #inject, and #slot directives to Odo templat… by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/231

## v3.15.0 - 2026-03-14

* feat: actor-based multi-session authentication by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/228
* fix: load .env before config cache to prevent null env values on startup by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/229

## v3.14.0 - 2026-03-13

* Add Comprehensive Relationship Test Suite by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/226
* UUID Primary Key Support for Entity ORM Model by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/227

## v3.13.0 - 2026-03-12

* feat: add cursor pagination with direction support by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/224
* test: add regression tests for ORM bug fixes by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/225

## v3.12.1 - 2026-03-11

* feat: saveMany() now injects timestamps by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/217
* Add proper error message if creatable attribute not defined in model by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/218
* Refactored entity builder class by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/219
* Improved get dirty attr value get method: by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/220
* remove gc_collect_cycles() from get() in both builders by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/221
* fix: loadManyToManyRelation() runs constraint callback only once by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/222
* remove implicit empty string to null conversion in sanitize() by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/223

## v3.12.0 - 2026-03-11

* feat: custom Odo template directives via Odo::stamp() by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/212
* fix: preventing hook suppression from leaking into subsequent calls by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/213
* fix: orWhere() null handling delegates to whereNull() with correct boolean by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/214
* fix: distinct() uses buildWhereClause() instead of legacy condition loop by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/215
* fix: updateColumn() / increment() / decrement() use buildWhereClause() by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/216

## v3.11.2 - 2026-03-09

* fix: cross-platform path handling, cache reliability, and error handler robustness by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/211

## v3.11.1 - 2026-03-08

* Remove cache from can() method by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/210

## v3.11.0 - 2026-03-07

* fix: make:controller --c commande by [@rrr63](https://github.com/rrr63) in https://github.com/doppar/framework/pull/208
* fix: duplicate multiple path on windows for error page by [@rrr63](https://github.com/rrr63) in https://github.com/doppar/framework/pull/207
* feat(orm): #\[Hook\] attribute system for declarative model lifecycle hooks by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/209

## v3.9.2 - 2026-03-04

* Controller Registration Improvement by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/205

## v3.9.1 - 2026-03-03

* Fix: copy as mark down and url in error page by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/204

## v3.9.0 - 2026-03-02

* Unit test new month count issue: by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/202
* Boot-time Frozen Services via #\[Immutable\] by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/203

## v3.8.4 - 2026-02-28

* InputBag doc comment updated by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/199
* Domain Restriction Route Test by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/200
* Enhanced UrlGenerator with Multi-tenancy Support by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/201

## v3.8.3 - 2026-02-25

* fix: mergeIfMissing function: by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/198

## v3.8.2 - 2026-02-25

* route parameter issue resolved for tenant based routing: by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/197

## v3.8.1 - 2026-02-22

* Improved CLI Error Output by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/196

## v3.8.0 - 2026-02-21

* Some comments updated by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/192
* Paginator class doc updated by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/193
* Domain-Restricted Route Matching by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/194
* Error Page Improved by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/195

## v3.7.0 - 2026-02-15

* Add Support for #\[Bind\] Attribute in Console Command Handle Methods by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/191

## v3.6.0 - 2026-02-14

* Adding noContent() and redirect() method in ResponseFactory by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/190

## v3.5.4 - 2026-02-12

* Add PHP 8.5 to CI Test Matrix and Fix PHP 8.5 null as an array offset is deprecated issue by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/189

## v3.5.3 - 2026-02-11

* web error handler supports method updated by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/186
* load only CLiErrorHandler for cli request: by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/187
* Fix: PHP 8.5 Compatibility – Null Array Offset Deprecation by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/188

## v3.5.2 - 2026-02-11

* Prevent fatal errors in app() helper on PHP 8.5 by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/185

## v3.5.1 - 2026-02-11

* Unit test count isssue resolved for Last month by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/183
* Fix: PHP 8.5 PDO MySQL Constant Deprecations (Backward Compatible) by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/184

## v3.5.0 - 2026-01-30

* console command handle() method dependency injection by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/182

## v3.4.2 - 2026-01-29

* Entity Model: some comments updated: by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/180
* github action tests.yml updated by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/181

## v3.4.1 - 2026-01-26

* Handle dynamic method calls into the model by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/179

## v3.4.0 - 2026-01-22

* New sortBy() collection method added by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/173
* Added new chunk() collection method by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/174
* New partition() collection method by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/175
* tap() intersect() and diff() collection method by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/176
* Some collection method added by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/177
* cron daemon second based issue resolved by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/178

## v3.3.0 - 2026-01-20

* remove array return and add collection return for groupByCallback by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/170
* New pipeline() entity orm method by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/171
* Add 5 new Entity ORM methods for improved query ergonomics by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/172

## v3.2.1 - 2026-01-19

* Application installer file updated, remove system requirements check by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/169

## v3.2.0 - 2026-01-19

### What's Changed

* Unit test issue resolve for new year date: by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/163
* Update Doc Comments to Maintain Doppar Comment Convention by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/164
* update doc for maintaining doppar convention by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/165
* New Entity ORM repair() method by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/166
* New Entity ORM Method groupByCallback by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/167
* New Entity ORM partition method by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/168

**Full Changelog**: https://github.com/doppar/framework/compare/v3.1.1...v3.2.0

## v3.1.1 - 2025-12-19

* Fix file path in CLI output by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/162

## v3.1.0 - 2025-12-14

* database connection reset and reconnect method added by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/159
* new database class function added in DB facades by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/160
* \[unit:test\] command added with details and fliter options by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/161

## v3.0.4 - 2025-12-07

* Improve container resolution error message for unbound interfaces by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/158

## v3.0.3 - 2025-12-06

* refactored query builder query binding for condition by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/157

## v3.0.2 - 2025-12-05

* login and register page design improved and showing error message by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/156

## v3.0.1 - 2025-12-04

* updated ErrorHandler class triggerBeforeException method: by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/155

## v3.0.0-beta.24 - 2025-11-27

### What's Changed

* config update position change to top from bottom in vendor publish co… by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/148
* remove config code from vendor publish command by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/149
* Fix Symfony Console deprecation: Replace add() with addCommand() by [@xentixar](https://github.com/xentixar) in https://github.com/doppar/framework/pull/150
* bump symfony 7.4 by [@rrr63](https://github.com/rrr63) in https://github.com/doppar/framework/pull/151

### New Contributors

* [@xentixar](https://github.com/xentixar) made their first contribution in https://github.com/doppar/framework/pull/150

**Full Changelog**: https://github.com/doppar/framework/compare/v3.0.0-beta.23...v3.0.0-beta.24

## v3.0.0-beta.23 - 2025-11-26

* \[Error\] Handle errors by [@rrr63](https://github.com/rrr63) in https://github.com/doppar/framework/pull/146
* error page path calling way change to directory separator by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/147

## v3.0.0-beta.22 - 2025-11-23

* refactored controller and view class code by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/144
* Introducing cron:daemon command to handle pure daemon by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/145

## v3.0.0-beta.21 - 2025-11-22

* remove # from cdn from skeleton app layout by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/142
* searchViewInPath method remove from controller and adding search inline by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/143

## v3.0.0-beta.20 - 2025-11-22

* update the redesign dashboard starter by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/140
* fix: redesign starter template by [@AR-Shahin](https://github.com/AR-Shahin) in https://github.com/doppar/framework/pull/138
* Introducing \[odo\] template engine for doppar by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/141

## v3.0.0-beta.19 - 2025-11-22

* Updated Secure Two-Factor Authentication (2FA) Flow by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/139

## v3.0.0-beta.18 - 2025-11-21

* verify 2fa token page to increase security by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/137

## v3.0.0-beta.17 - 2025-11-20

* New global \[throttle()\] helper method to ratelimit request by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/136

## v3.0.0-beta.16 - 2025-11-18

* Default dashboard skeleton design improvement by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/134
* default admin dashboard layout skeleton design improvement by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/135

## v3.0.0-beta.15 - 2025-11-17

* cron:finish command remove executing with timing block by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/132
* dark mode supported for default skeleton app layout by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/133

## v3.0.0-beta.14 - 2025-11-16

* daemon mode for second based schedule by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/131

## v3.0.0-beta.13 - 2025-11-16

* \[Unit Test\] Request class and its all trait method by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/129
* vendor:publish command updated with cache config by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/130

## v3.0.0-beta.12 - 2025-11-15

* make:job deleted and move to doppar queue by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/128

## v3.0.0-beta.11 - 2025-11-15

* Merged with master by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/125
* Merged with master (#125) by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/126
* make:job command to handle job as queue or as sync by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/127

## v3.0.0-beta.10 - 2025-11-13

* \[Unite Test\] All possible test case unit test for DI container by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/122
* json null error message issue resolve for 404 by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/123
* api user() call optimized by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/124

## v3.0.0-beta.9 - 2025-11-12

* remove var_Extract from prepare method and uncomment header option for error-exception by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/121

## v3.0.0-beta.8 - 2025-11-12

* Request parser trait unit test by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/118
* global helper function wrapped by function_exists by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/119
* var_export append issue resolved for [@include](https://github.com/include) by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/120

## v3.0.0-beta.7 - 2025-11-11

* Improved auth user() method to handle auth-api by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/117

## v3.0.0-beta.6 - 2025-11-11

* presenter and presenter bundle relationship unit test by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/111
* Update some namespace for unit test class by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/112
* EntityModelQueryTest for all the entity builder model query by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/113
* Improve route model binding override model key code by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/114
* Improve exception page by [@CharrafiMed](https://github.com/CharrafiMed) in https://github.com/doppar/framework/pull/102
* Added proper PHP doc for error page related class by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/115
* Remove background from code block in exception page by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/116

## v3.0.0-beta.5 - 2025-11-06

* Nested relationship deep unit test by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/108
* Unit test for abort() method by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/109
* #\[Transaction\] New transanction attribute to reduces boilerplate by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/110

## v3.0.0-beta.4 - 2025-11-03

* auth stub updated by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/106
* default true to false set for BindPayload attr by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/107

## v3.0.0-beta.3 - 2025-11-02

* Support for Dynamic Route Model Binding Column Override by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/105

## v3.0.0-beta.2 - 2025-11-02

* URI Prefix and Class Middleware Support for Attribute-Based Routing by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/103
* New #\[Model\] Attribute for Route Model Binding by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/104

## v3.0.0-beta.1 - 2025-11-01

* \[Router Class\] Unit test by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/96
* \[Sanitizer Class\] Unit test by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/97
* Blade condition unit test by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/98
* collection take() and takeLast() method by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/99
* ValidationRule trait exists query replace with entity builder query by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/100
* Feature: added exists_in input validation rule by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/101

## v3.0.0-beta.0 - 2025-10-30

* translation comment doc update and application version unit test issue resolved by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/95

## v2.9.6-beta.19 - 2025-10-30

* \[New Command\] Get model creatable properties for quick setup by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/88
* \[Unit Test\] Config and Translator Unit Test by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/89
* syntax error, unexpected token -> PHP8.3 by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/90
* unit test file namespace update for builder by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/91
* Application class unit test initialized by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/92
* \[Tests\] Harmonize the url for windows tests by [@rrr63](https://github.com/rrr63) in https://github.com/doppar/framework/pull/93
* \[Entity Builder\] relationship specific column selection enhancement by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/94

## v2.9.6-beta.18 - 2025-10-28

* \[fix\] Multilevel relationship search for entity builder by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/86
* \[Entity ORM\] Relationship Unit Test with SQLite by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/87

## v2.9.6-beta.17 - 2025-10-28

* \[Entity Builder\] nested relationship support for relationship exists method by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/85

## v2.9.6-beta.16 - 2025-10-28

* Entity builder count quote method updated by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/82
* \[Entity Builder\] Nested relation count support by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/83
* \[Entity Builder\] comment updated by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/84

## v2.9.6-beta.15 - 2025-10-28

* whereLinked() driver based support by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/80
* remove case-sensitive search support from whereLike by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/81

## v2.9.6-beta.14 - 2025-10-27

* \[Readme\] Remove badges by [@rrr63](https://github.com/rrr63) in https://github.com/doppar/framework/pull/76
* README.md updated by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/77
* Fix: N+1 query issues for nested relation by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/78
* \[Entity ORM\] new method embedCount() to count relational model: by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/79

## v2.9.6-beta.13 - 2025-10-26

* \[Entity Builder\] aggregate trait namespace update by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/74
* \[CacheStore\] Fix model serialize by [@rrr63](https://github.com/rrr63) in https://github.com/doppar/framework/pull/75

## v2.9.6-beta.12 - 2025-10-26

* \[Entity Builder\] aggregate function query support by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/73

## v2.9.6-beta.11 - 2025-10-25

* \[Tests\] Add some builder tests by [@rrr63](https://github.com/rrr63) in https://github.com/doppar/framework/pull/68
* Optimized pagination query by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/69
* Introduce Entity Builder (Fluent Query Builder Interface) by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/70
* Copied all the necessary function from ORM builder to Query Builder by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/71
* \[Entity Builder\] Uni test: by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/72

## v2.9.6-beta.10 - 2025-10-23

* Prevent Double Eager Loading During Count & Pagination by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/67

## v2.9.6-beta.9 - 2025-10-23

* many to many relationship non primary key table handling by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/66

## v2.9.6-beta.8 - 2025-10-23

* \[Console\] Refactor AddColumnMigrationCommand by [@rrr63](https://github.com/rrr63) in https://github.com/doppar/framework/pull/59
* Enhance Blueprint with additional commonly used column types by [@tareqsifat](https://github.com/tareqsifat) in https://github.com/doppar/framework/pull/56
* \[Console\] Add "uri:" to --complete make:controller by [@rrr63](https://github.com/rrr63) in https://github.com/doppar/framework/pull/60
* \[Database\] Driver-Agnostic WHERE LIKE Implementation for Like operation by [@Sajid-al-islam](https://github.com/Sajid-al-islam) in https://github.com/doppar/framework/pull/61
* \[Builder\] orPresent() and orAbsent() query builder methods for relationship existence conditions by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/62
* Add Support for Passing where() and orWhere() Callbacks as Parameters by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/63
* Builder with search() Method and Fix whereLike / orWhereLike Issues by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/64
* Refactor ORM Namespace: Replace “Eloquent” with “Entity” for Doppar’s Official ORM Layer by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/65

## v2.9.6-beta.7 - 2025-10-21

* Fix: Resolved issues with previous request session input and peek message clearance. by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/58

## v2.9.6-beta.6 - 2025-10-21

* Refactored code of query grammar class by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/54
* Remove duplicate object creation to maintain singleton object by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/55
* remove messagebag clear code after validation passed: by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/57

## v2.9.6-beta.5 - 2025-10-20

* \[enhancement\] old form input remove way improved by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/49
* \[Routing\] rate limit option to attribute based routing: by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/51
* \[Support\] Added before, after, between function in Str Service by [@Sajid-al-islam](https://github.com/Sajid-al-islam) in https://github.com/doppar/framework/pull/50
* \[Support\] Added isJson function in Str Service by [@Sajid-al-islam](https://github.com/Sajid-al-islam) in https://github.com/doppar/framework/pull/53
* \[Database\] Implemented PostgreSQL support  by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/52

## v2.9.6-beta.4 - 2025-10-19

* \[enhancement\] Set proper exception message to response body by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/47
* route:list command to display registerd route by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/48

## v2.9.6-beta.3 - 2025-10-18

* \[SQLite\] fix unique constraint + tests by [@rrr63](https://github.com/rrr63) in https://github.com/doppar/framework/pull/43
* Unit testing a nested DTO object with BindPayload and Router attributes, and making the class final by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/44
* \[feat\] Exclude sensitive input fields from being stored in the session by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/45
* \[feat\] before-exception hook for improved exception logging by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/46

## v2.9.6-beta.2 - 2025-10-16

* \[feat\] update BindPayload code and add new Bind() attr:  by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/42

## v2.9.6-beta.1 - 2025-10-16

* composer.json "minimum-stability": "stable", to "minimum-stability": "dev" by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/41

## 2.9.6-beta - 2025-10-16

### What's Changed

* doppar installer class system requirements by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/40

**Full Changelog**: https://github.com/doppar/framework/compare/2.9.5-beta...2.9.6-beta

## 2.9.5-beta - 2025-10-16

### What's Changed

* New command to install a package dynamically by user prompts by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/36
* \[fix\] whereDateTimeBetween() function and console progress and table generation by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/37
* \[BindPayload\] Introduce to bind payload attribute by [@rrr63](https://github.com/rrr63) in https://github.com/doppar/framework/pull/38
* \[fix\] Upsert issue resolved for SQLite and pgsql driver  by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/39

**Full Changelog**: https://github.com/doppar/framework/compare/v2.9.5.6...2.9.5-beta

## v2.9.5.6 - 2025-10-15

* Heartbeat remove from atomic lock: by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/26
* \[Console\] Fix server:stop on Mac by [@rrr63](https://github.com/rrr63) in https://github.com/doppar/framework/pull/27
* error page design improved for dark mode and set error information in… by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/29
* \[Authenticate\] Fix multiple user version verification by [@rrr63](https://github.com/rrr63) in https://github.com/doppar/framework/pull/28
* version check variable non-static to static by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/30
* \[ErrorHandler\] Refactor with Factory & Strategy patterns by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/31
* \[Database\] Add SQLite support by [@rrr63](https://github.com/rrr63) in https://github.com/doppar/framework/pull/12
* \[Database\] Unit test for missing method by [@rrr63](https://github.com/rrr63) in https://github.com/doppar/framework/pull/33
* \[Database\] Fix SQLite sqrt() error : use PHP instead of SQL by [@rrr63](https://github.com/rrr63) in https://github.com/doppar/framework/pull/34
* unit test of some model method like original attr dirty attr savemany etc by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/35

## v2.9.5.5 - 2025-10-13

* \[Atomic Lock\] Concurrent-Safe Atomic Locks by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/24
* \[name:hello:foo\] Normalize cache key format to include colon separator  by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/25

## v2.9.5.4 - 2025-10-11

* console command make:schedule to make:command by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/23

## v2.9.5.3 - 2025-10-10

* database migration fresh and migrate command improved: by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/22

## v2.9.5.2 - 2025-10-10

* \[Console\] Improve server:stop command by [@rrr63](https://github.com/rrr63) in https://github.com/doppar/framework/pull/20
* attr route params path to uri and comment improved in string class: by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/21

## v2.9.5.1 - 2025-10-10

* date timezone issue resolve for error page by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/19
* \[Console\] Add a --complete parameter to create a working controller by [@rrr63](https://github.com/rrr63) in https://github.com/doppar/framework/pull/17

## v2.9.5.0 - 2025-10-09

* \[Console\] Add suffix Controller to each controllers by [@rrr63](https://github.com/rrr63) in https://github.com/doppar/framework/pull/15
* \[Package\] package update by [@rrr63](https://github.com/rrr63) in https://github.com/doppar/framework/pull/16
* Improve error page UI and functionality by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/18

## v2.9.4.9 - 2025-10-08

* fix: routing issue resolve for same origin endpoint without attr base… by [@techmahedy](https://github.com/techmahedy) in https://github.com/doppar/framework/pull/14

## v2.9.4.7 - 2025-10-07

**Full Changelog**: https://github.com/doppar/framework/compare/v2.9.4.6...v2.9.4.7

## v2.9.4.3 - 2025-10-05

**Full Changelog**: https://github.com/doppar/framework/compare/v2.9.4.2...v2.9.4.3

## v2.9.4.2 - 2025-10-05

**Full Changelog**: https://github.com/doppar/framework/compare/v2.9.4.1...v2.9.4.2

## v2.9.4.1 - 2025-10-04

**Full Changelog**: https://github.com/doppar/framework/compare/v2.9.4.0...v2.9.4.1

## v2.9.4.0 - 2025-10-03

**Full Changelog**: https://github.com/doppar/framework/compare/v2.9.3.9...v2.9.4.0

## v2.9.3.9 - 2025-10-03

**Full Changelog**: https://github.com/doppar/framework/compare/v2.9.3.8...v2.9.3.9

## v2.9.3.8 - 2025-10-03

**Full Changelog**: https://github.com/doppar/framework/compare/v2.9.3.7...v2.9.3.8

## v2.9.3.7 - 2025-10-02

**Full Changelog**: https://github.com/doppar/framework/compare/v2.9.3.6...v2.9.3.7

## v2.9.3.6 - 2025-10-02

**Full Changelog**: https://github.com/doppar/framework/compare/v2.9.3.5...v2.9.3.6

## v2.9.3.5 - 2025-10-02

**Full Changelog**: https://github.com/doppar/framework/compare/v2.9.3.4...v2.9.3.5

## v2.9.3.4 - 2025-10-01

**Full Changelog**: https://github.com/doppar/framework/compare/v2.9.3.3...v2.9.3.4

## v2.9.3.3 - 2025-09-28

**Full Changelog**: https://github.com/doppar/framework/compare/v2.9.3.2...v2.9.3.3

## v2.9.3.2 - 2025-09-26

**Full Changelog**: https://github.com/doppar/framework/compare/v2.9.3.1...v2.9.3.2

## v2.9.3.1 - 2025-09-26

**Full Changelog**: https://github.com/doppar/framework/compare/v2.9.3.0...v2.9.3.1

## v2.9.3.0 - 2025-09-24

**Full Changelog**: https://github.com/doppar/framework/compare/v2.9.2.9...v2.9.3.0

## v2.9.2.9 - 2025-09-20

**Full Changelog**: https://github.com/doppar/framework/compare/v2.9.2.8...v2.9.2.9

## v2.9.2.8 - 2025-09-19

**Full Changelog**: https://github.com/doppar/framework/compare/v2.9.2.7...v2.9.2.8

## v2.9.2.7 - 2025-09-18

**Full Changelog**: https://github.com/doppar/framework/compare/v2.9.2.6...v2.9.2.7

## v2.9.2.6 - 2025-09-18

**Full Changelog**: https://github.com/doppar/framework/compare/v2.9.2.5...v2.9.2.6

## v2.9.2.5 - 2025-09-17

**Full Changelog**: https://github.com/doppar/framework/compare/v2.9.2.4...v2.9.2.5

## v2.9.2.4 - 2025-09-15

**Full Changelog**: https://github.com/doppar/framework/compare/v2.9.2.3...v2.9.2.4

## v2.9.2.3 - 2025-09-11

**Full Changelog**: https://github.com/doppar/framework/compare/v2.9.2.2...v2.9.2.3

## v2.9.2.2 - 2025-09-10

**Full Changelog**: https://github.com/doppar/framework/compare/v2.9.2.1...v2.9.2.2

## v2.9.2.1 - 2025-09-09

**Full Changelog**: https://github.com/doppar/framework/compare/v2.9.2.0...v2.9.2.1

## v2.9.2.0 - 2025-09-09

**Full Changelog**: https://github.com/doppar/framework/compare/v2.9.1.9...v2.9.2.0

## v2.9.1.9 - 2025-09-08

**Full Changelog**: https://github.com/doppar/framework/compare/v2.9.1.8...v2.9.1.9

## v2.9.1.8 - 2025-09-08

**Full Changelog**: https://github.com/doppar/framework/compare/v2.1.9.7...v2.9.1.8

## v2.9.1.6 - 2025-09-05

**Full Changelog**: https://github.com/doppar/framework/compare/v2.9.1.5...v2.9.1.6

## v2.9.1.5 - 2025-09-05

### What's Changed

* LoginController user query updated. by [@NazmusShakib](https://github.com/NazmusShakib) in https://github.com/doppar/framework/pull/10

### New Contributors

* [@NazmusShakib](https://github.com/NazmusShakib) made their first contribution in https://github.com/doppar/framework/pull/10

**Full Changelog**: https://github.com/doppar/framework/compare/v2.9.1.4...v2.9.1.5

## v2.9.1.4 - 2025-09-04

**Full Changelog**: https://github.com/doppar/framework/compare/v2.9.1.3...v2.9.1.4

## v2.9.1.3 - 2025-09-03

**Full Changelog**: https://github.com/doppar/framework/compare/v2.9.1.2...v2.9.1.3

## v2.9.1.2 - 2025-09-02

**Full Changelog**: https://github.com/doppar/framework/compare/v2.9.1.1...v2.9.1.2

## v2.9.1.0 - 2025-09-01

**Full Changelog**: https://github.com/doppar/framework/compare/v2.9.0.0...v2.9.1.0

## v2.9.0.0 - 2025-08-31

**Full Changelog**: https://github.com/doppar/framework/compare/v2.8.9.9...v2.9.0.0

## v2.8.9.9 - 2025-08-18

**Full Changelog**: https://github.com/doppar/framework/compare/v2.8.9.8...v2.8.9.9

## v2.8.9.8 - 2025-08-16

**Full Changelog**: https://github.com/doppar/framework/compare/v2.8.9.6...v2.8.9.8

## v2.8.9.7 - 2025-08-15

**Full Changelog**: https://github.com/doppar/framework/compare/v2.8.9.6...v2.8.9.7

## v2.8.9.6 - 2025-08-15

**Full Changelog**: https://github.com/doppar/framework/compare/v2.8.9.5...v2.8.9.6

## v2.8.9.5 - 2025-08-14

**Full Changelog**: https://github.com/doppar/framework/compare/v2.8.9.4...v2.8.9.5

## v2.8.9.4 - 2025-08-14

**Full Changelog**: https://github.com/doppar/framework/compare/v2.8.9.3...v2.8.9.4

## v2.8.9.3 - 2025-08-13

**Full Changelog**: https://github.com/doppar/framework/compare/v2.8.9.2...v2.8.9.3

## v2.8.9.2 - 2025-08-13

### What's Changed

* fix: output the error message when PDOException by [@rrr63](https://github.com/rrr63) in https://github.com/doppar/framework/pull/9
* fix/feat: Refactor commands by [@rrr63](https://github.com/rrr63) in https://github.com/doppar/framework/pull/7

### New Contributors

* [@rrr63](https://github.com/rrr63) made their first contribution in https://github.com/doppar/framework/pull/9

**Full Changelog**: https://github.com/doppar/framework/compare/v2.8.9.1...v2.8.9.2

## v2.8.9.1 - 2025-08-11

**Full Changelog**: https://github.com/doppar/framework/compare/v2.8.9.0...v2.8.9.1

## v2.8.9.0 - 2025-08-10

**Full Changelog**: https://github.com/doppar/framework/compare/v2.8.8.9...v2.8.9.0

## v2.8.8.9 - 2025-08-10

**Full Changelog**: https://github.com/doppar/framework/compare/v2.8.8.8...v2.8.8.9

## v2.8.8.8 - 2025-08-10

**Full Changelog**: https://github.com/doppar/framework/compare/v2.8.8.7...v2.8.8.8

## v2.8.8.7 - 2025-08-05

**Full Changelog**: https://github.com/doppar/framework/compare/v2.8.8.6...v2.8.8.7

## v2.8.8.6 - 2025-08-05

**Full Changelog**: https://github.com/doppar/framework/compare/v2.8.8.5...v2.8.8.6

## v2.8.8.3 - 2025-08-05

**Full Changelog**: https://github.com/doppar/framework/compare/v2.8.8.2...v2.8.8.3

## v2.8.8.2 - 2025-08-05

**Full Changelog**: https://github.com/doppar/framework/compare/v2.8.8.1...v2.8.8.2

## v2.8.8.1 - 2025-08-03

**Full Changelog**: https://github.com/doppar/framework/compare/v2.8.8.0...v2.8.8.1

## v2.8.8.0 - 2025-08-03

**Full Changelog**: https://github.com/doppar/framework/compare/v2.8.7.9...v2.8.8.0

## v2.8.7.9 - 2025-08-02

**Full Changelog**: https://github.com/doppar/framework/compare/v2.8.7.8...v2.8.7.9
